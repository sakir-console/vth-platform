<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\ConceptMaterial;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerTime;
use App\Modules\Learning\Support\Pointer;
use App\Modules\Learning\Support\RemediationWalker;
use App\Modules\Learning\Support\RunTransitions;
use App\Modules\Learning\Support\VersionConcepts;
use App\Modules\Learning\Support\WalkOracle;
use App\Modules\Learning\Support\WalkState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves a foundation walk forward (D-164, spec §6.8), always under the
 * walk's pinned curriculum version and inside a learner transaction that
 * holds the profile lock and the walk's row lock:
 *
 * - replay(): the walk's state, a pure replay of its append-only steps;
 * - advance(): RemediationWalker::advance() with the walk's oracle; the
 *   skips it decides are appended, then the walk's pointer and probe count
 *   are stored (the stored pointer always equals pointer(replay(steps))),
 *   or the walk is resolved when it ended;
 * - afterRun(): called by ApplyRoundOutcome when a walk run completes, in
 *   the answer transaction. It appends the run's step (probe_passed /
 *   probe_failed, learn_passed / learn_failed, root_passed / root_failed)
 *   with the run id, then advances. A root step ends the walk resolved:
 *   foundation_fixed when any learn step passed, no_gap_found otherwise,
 *   root_still_hard when the relearn failed. Resolution changes no mastery
 *   state (C28); the rewards of the answer transaction read the walk back.
 */
final class AdvanceRemediation
{
    public function __construct(private readonly ConceptMaterial $material) {}

    /**
     * L9 (through ApplyRoundOutcome): the step of a completed walk run, then
     * advance(). A run that is not the walk's current step (a walk no longer
     * active, or a run for another concept or action) appends nothing.
     */
    public function afterRun(LearningRun $run): void
    {
        if ($run->learning_remediation_id === null || $run->status->value !== 'completed' || $run->ended_at === null) {
            return;
        }

        $walk = LearningRemediation::query()->find($run->learning_remediation_id);

        if ($walk === null || $walk->status->value !== 'active' || $walk->current_learning_concept_id !== $run->focus_learning_concept_id) {
            return;
        }

        $action = $walk->current_action?->value;
        $passed = $run->outcome?->value === 'passed';
        $outcome = match (true) {
            $run->kind->value === 'probe' && $action === Pointer::PROBE => $passed ? 'probe_passed' : 'probe_failed',
            $run->kind->value === 'lesson' && $action === Pointer::LEARN => $passed ? 'learn_passed' : 'learn_failed',
            $run->kind->value === 'lesson' && $action === Pointer::RELEARN_ROOT => $passed ? 'root_passed' : 'root_failed',
            default => null,
        };

        if ($outcome === null || ! in_array($run->outcome?->value, ['passed', 'not_yet'], true)) {
            return;
        }

        // The run completed in this transaction, so its ended_at is the transaction's instant.
        $now = LearnerTime::instant(DB::table('learning_runs')->where('id', $run->id)->value('ended_at')) ?? LearnerClock::now();
        [$state, $count] = $this->replay($walk);

        $this->append($walk, $count, [['outcome' => $outcome, 'concept' => (string) $walk->current_learning_concept_id, 'depth' => (int) $walk->current_depth]], $now, $run->id);
        $state = RemediationWalker::applyStep($state, $outcome, (string) $walk->current_learning_concept_id);

        if ($state->ended) {
            $this->store($walk, $state, $now, RemediationWalker::resolution($state, $outcome));

            return;
        }

        $this->advance($walk, $state, $count + 1, $this->oracle($walk), $now);
    }

    /**
     * The walk's oracle over its pinned version, with a fresh snapshot of
     * the student's mastery states.
     */
    public function oracle(LearningRemediation $walk): WalkOracle
    {
        return new WalkOracle($this->material, $walk->student_user_id, $walk->curriculum_id, $walk->curriculum_version_id, $walk->origin_content_id);
    }

    /**
     * The prerequisite graph of a pinned curriculum version.
     *
     * @return array<string, list<string>>
     */
    public static function graph(string $versionId): array
    {
        return VersionConcepts::load($versionId)->graph();
    }

    /**
     * The walk's replayed state and its number of steps.
     *
     * @return array{0: WalkState, 1: int}
     */
    public function replay(LearningRemediation $walk): array
    {
        $steps = DB::table('learning_remediation_steps')->where('learning_remediation_id', $walk->id)->orderBy('seq')
            ->get(['outcome', 'learning_concept_id'])
            ->all();

        return [RemediationWalker::replay(self::graph($walk->curriculum_version_id), $walk->root_learning_concept_id, $steps), count($steps)];
    }

    /**
     * Runs advance() from a replayed state, appends its steps and stores
     * the walk (pointer and probe count, or its resolution). Returns the
     * resolution when the walk ended, else null.
     */
    public function advance(LearningRemediation $walk, WalkState $state, int $count, WalkOracle $oracle, CarbonImmutable $now): ?string
    {
        $advanced = RemediationWalker::advance(
            $state,
            $oracle,
            (int) config('vth.learning.remediation_max_depth'),
            (int) config('vth.learning.remediation_max_probes'),
            (int) config('vth.learning.remediation_learn_attempts'),
        );

        $this->append($walk, $count, $advanced['steps'], $now);
        $this->store($walk, $advanced['state'], $now, $advanced['resolution']);

        return $advanced['resolution'];
    }

    /**
     * Appends steps after the walk's $count existing ones.
     *
     * @param  list<array{outcome: string, concept: string, depth: int}>  $steps
     */
    public function append(LearningRemediation $walk, int $count, array $steps, CarbonImmutable $now, ?string $runId = null): void
    {
        $stamp = LearnerClock::stamp($now);

        foreach ($steps as $step) {
            DB::table('learning_remediation_steps')->insert([
                'id' => strtolower((string) Str::ulid()),
                'learning_remediation_id' => $walk->id,
                'student_user_id' => $walk->student_user_id,
                'subject_id' => $walk->subject_id,
                'curriculum_version_id' => $walk->curriculum_version_id,
                'seq' => ++$count,
                'learning_concept_id' => $step['concept'],
                'depth' => $step['depth'],
                'outcome' => $step['outcome'],
                'learning_run_id' => $runId,
                'occurred_at' => $stamp,
            ]);
        }
    }

    /**
     * Stores the walk after its steps: resolved with $resolution when the
     * state ended, otherwise the pointer of the replayed state.
     */
    private function store(LearningRemediation $walk, WalkState $state, CarbonImmutable $now, ?string $resolution): void
    {
        if ($state->ended) {
            RunTransitions::endWalk($walk->id, 'resolved', (string) $resolution, $now);
            DB::table('learning_remediations')->where('id', $walk->id)->update(['probes_used' => $state->probesUsed]);

            return;
        }

        $pointer = RemediationWalker::pointer($state);
        $stamp = LearnerClock::stamp($now);

        DB::table('learning_remediations')->where('id', $walk->id)->update([
            'current_learning_concept_id' => $pointer?->concept,
            'current_action' => $pointer?->action,
            'current_depth' => $pointer?->depth,
            'current_attempt' => $pointer?->attempt,
            'probes_used' => $state->probesUsed,
            'updated_at' => $stamp,
        ]);
    }
}
