<?php

namespace App\Modules\Learning\Support;

/**
 * The foundation walk (D-164, spec §6.8), pure: a deterministic
 * depth-first search over the prerequisites of the walk's pinned
 * curriculum version. A failed probe descends, a concept whose probe
 * failed is taught (at most $learnAttempts times), and the walk climbs back
 * and finally relearns the root. Every decision is an append-only step;
 * the pointer is a pure replay of the steps.
 *
 * A step is array{outcome: string, concept: string, depth: int}; replay()
 * also accepts stored rows with learning_concept_id instead of concept.
 */
final class RemediationWalker
{
    private const SKIPS = ['skipped_mastered', 'skipped_no_material', 'skipped_depth', 'skipped_limit'];

    private const ROOT_ENDS = ['root_passed', 'root_failed', 'root_skipped'];

    /**
     * @param  array<string, list<string>>  $graph  concept => its prerequisites in V, by version position then id
     * @param  iterable<array<string, mixed>|object>  $steps  in seq order
     */
    public static function replay(array $graph, string $root, iterable $steps): WalkState
    {
        $state = WalkState::start($root, $graph);

        foreach ($steps as $step) {
            $step = (array) $step;
            $state = self::applyStep($state, (string) $step['outcome'], (string) ($step['concept'] ?? $step['learning_concept_id']));
        }

        return $state;
    }

    /**
     * Where the walk stands, or null when it has ended.
     */
    public static function pointer(WalkState $state): ?Pointer
    {
        $top = $state->top();

        if ($state->ended || $top === null) {
            return null;
        }

        $candidate = $state->candidate();

        if ($candidate !== null) {
            return new Pointer(Pointer::PROBE, $candidate, $top->depth + 1, 1);
        }

        if ($state->atRoot()) {
            return new Pointer(Pointer::RELEARN_ROOT, $state->root, 0, 1);
        }

        return new Pointer(Pointer::LEARN, $top->concept, $top->depth, $top->attempts + 1);
    }

    /**
     * Moves the walk forward until it stops at a probe, a learn or the
     * root's relearn, or ends. Returns the steps to append, whether the walk
     * ended, the resulting state and, when it ended, its resolution
     * (foundation_fixed after any learn_passed, else no_gap_found). The
     * limits are vth.learning.remediation_max_depth, _max_probes and
     * _learn_attempts.
     *
     * @return array{steps: list<array{outcome: string, concept: string, depth: int}>, ended: bool, state: WalkState, resolution: string|null}
     */
    public static function advance(WalkState $state, Oracle $oracle, int $maxDepth = 3, int $maxProbes = 8, int $learnAttempts = 2): array
    {
        $steps = [];

        while (! $state->ended && ($top = $state->top()) !== null) {
            $candidate = $state->candidate();

            if ($candidate !== null) {
                $depth = $top->depth + 1;
                $outcome = match (true) {
                    $depth > $maxDepth => 'skipped_depth',
                    $state->probesUsed >= $maxProbes => 'skipped_limit',
                    $oracle->mastered($candidate) => 'skipped_mastered',
                    ! $oracle->probeMaterial($candidate) => 'skipped_no_material',
                    default => null,
                };

                if ($outcome === null) {
                    break;
                }

                $steps[] = ['outcome' => $outcome, 'concept' => $candidate, 'depth' => $depth];
                $state = self::applyStep($state, $outcome, $candidate);

                continue;
            }

            if ($state->atRoot()) {
                if ($oracle->relearnMaterial($state->root)) {
                    break;
                }

                $steps[] = ['outcome' => 'root_skipped', 'concept' => $state->root, 'depth' => 0];
                $state = self::applyStep($state, 'root_skipped', $state->root);

                break;
            }

            if ($top->attempts < $learnAttempts && $oracle->learnMaterial($top->concept)) {
                break;
            }

            $steps[] = ['outcome' => 'moved_on', 'concept' => $top->concept, 'depth' => $top->depth];
            $state = self::applyStep($state, 'moved_on', $top->concept);
        }

        return [
            'steps' => $steps,
            'ended' => $state->ended,
            'state' => $state,
            'resolution' => $state->ended ? self::resolution($state, 'root_skipped') : null,
        ];
    }

    /**
     * The resolution of a walk ended by a root step: root_failed leaves the
     * root still hard; root_passed and root_skipped fix the foundation when
     * any learn step passed, else no gap was found.
     */
    public static function resolution(WalkState $state, string $rootOutcome): string
    {
        if ($rootOutcome === 'root_failed') {
            return 'root_still_hard';
        }

        return $state->learnPassed ? 'foundation_fixed' : 'no_gap_found';
    }

    /**
     * Applies one appended step to a replayed state (the replay table of
     * spec §6.8); the step's concept is always visited.
     */
    public static function applyStep(WalkState $state, string $outcome, string $concept): WalkState
    {
        $top = $state->top();
        $state = $state->visit($concept);

        return match (true) {
            in_array($outcome, self::SKIPS, true) => $state,
            $outcome === 'probe_passed' => $state->probed(),
            $outcome === 'probe_failed' => $state->probed()->push(new Frame($concept, ($top?->depth ?? 0) + 1)),
            $outcome === 'learn_failed' => $state->attempted(),
            $outcome === 'learn_passed' => $state->withLearnPassed()->pop(),
            $outcome === 'moved_on' => $state->pop(),
            in_array($outcome, self::ROOT_ENDS, true) => $state->end(),
            default => $state,
        };
    }
}
