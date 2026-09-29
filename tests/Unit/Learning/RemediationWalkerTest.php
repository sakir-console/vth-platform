<?php

use App\Modules\Learning\Support\Oracle;
use App\Modules\Learning\Support\Pointer;
use App\Modules\Learning\Support\RemediationWalker;
use App\Modules\Learning\Support\WalkState;

/*
| The foundation walker (D-164, spec §6.8), pure: chain, diamond, the depth
| and probe caps, mastered and material skips, learn attempts, the root's
| relearn, and the replay invariant (the pointer after every appended step
| equals the pointer of the replayed steps).
*/

/**
 * @param  list<string>  $mastered
 * @param  list<string>  $noProbe
 * @param  list<string>  $noLearn
 * @param  list<string>  $noRelearn
 */
function walkOracle(array $mastered = [], array $noProbe = [], array $noLearn = [], array $noRelearn = []): Oracle
{
    return new class($mastered, $noProbe, $noLearn, $noRelearn) implements Oracle
    {
        /**
         * @param  list<string>  $masteredConcepts
         * @param  list<string>  $noProbe
         * @param  list<string>  $noLearn
         * @param  list<string>  $noRelearn
         */
        public function __construct(private array $masteredConcepts, private array $noProbe, private array $noLearn, private array $noRelearn) {}

        public function mastered(string $conceptId): bool
        {
            return in_array($conceptId, $this->masteredConcepts, true);
        }

        public function probeMaterial(string $conceptId): bool
        {
            return ! in_array($conceptId, $this->noProbe, true);
        }

        public function learnMaterial(string $conceptId): bool
        {
            return ! in_array($conceptId, $this->noLearn, true);
        }

        public function relearnMaterial(string $conceptId): bool
        {
            return ! in_array($conceptId, $this->noRelearn, true);
        }
    };
}

/**
 * Drives a walk the way the Actions do: advance, then append each run's
 * outcome and advance again. After every step the pointer of the replayed
 * steps must equal the walked state's pointer.
 *
 * @param  array<string, list<string>>  $graph
 * @param  list<string>  $runOutcomes  the outcome of each run the walk stops at
 * @return array{steps: list<array{outcome: string, concept: string, depth: int}>, pointers: list<array{0: string, 1: string, 2: int, 3: int}|null>, state: WalkState, resolution: string|null}
 */
function walkThrough(array $graph, string $root, Oracle $oracle, array $runOutcomes, int $maxDepth = 3, int $maxProbes = 8, int $learnAttempts = 2): array
{
    $steps = [];
    $pointers = [];
    $advance = RemediationWalker::advance(WalkState::start($root, $graph), $oracle, $maxDepth, $maxProbes, $learnAttempts);
    $steps = [...$steps, ...$advance['steps']];
    $state = $advance['state'];
    $resolution = $advance['resolution'];

    foreach ($runOutcomes as $outcome) {
        $pointer = RemediationWalker::pointer($state);
        expect(RemediationWalker::pointer(RemediationWalker::replay($graph, $root, $steps)))->toEqual($pointer);
        $pointers[] = $pointer === null ? null : [$pointer->action, $pointer->concept, $pointer->depth, $pointer->attempt];

        if ($pointer === null) {
            break;
        }

        $step = ['outcome' => $outcome, 'concept' => $pointer->concept, 'depth' => $pointer->depth];
        $steps[] = $step;
        $state = RemediationWalker::applyStep($state, $outcome, $pointer->concept);

        if (str_starts_with($outcome, 'root_')) {
            $resolution = RemediationWalker::resolution($state, $outcome);

            break;
        }

        $advance = RemediationWalker::advance($state, $oracle, $maxDepth, $maxProbes, $learnAttempts);
        $steps = [...$steps, ...$advance['steps']];
        $state = $advance['state'];
        $resolution = $advance['resolution'];
        expect(RemediationWalker::replay($graph, $root, $steps))->toEqual($state);
    }

    $final = RemediationWalker::pointer($state);
    expect(RemediationWalker::pointer(RemediationWalker::replay($graph, $root, $steps)))->toEqual($final);
    $pointers[] = $final === null ? null : [$final->action, $final->concept, $final->depth, $final->attempt];

    return ['steps' => $steps, 'pointers' => $pointers, 'state' => $state, 'resolution' => $resolution];
}

/**
 * @param  list<array{outcome: string, concept: string, depth: int}>  $steps
 * @return list<string>
 */
function walkOutcomes(array $steps): array
{
    return array_map(fn (array $step): string => "{$step['outcome']}({$step['concept']})", $steps);
}

it('follows the worked example: probe B and A fail, learn A and B, relearn C', function () {
    $graph = ['C' => ['B'], 'B' => ['A'], 'A' => []];
    $walk = walkThrough($graph, 'C', walkOracle(), ['probe_failed', 'probe_failed', 'learn_passed', 'learn_passed', 'root_passed']);

    expect(walkOutcomes($walk['steps']))->toBe(['probe_failed(B)', 'probe_failed(A)', 'learn_passed(A)', 'learn_passed(B)', 'root_passed(C)'])
        ->and($walk['pointers'])->toBe([
            [Pointer::PROBE, 'B', 1, 1],
            [Pointer::PROBE, 'A', 2, 1],
            [Pointer::LEARN, 'A', 2, 1],
            [Pointer::LEARN, 'B', 1, 1],
            [Pointer::RELEARN_ROOT, 'C', 0, 1],
            null,
        ])
        ->and($walk['state']->ended)->toBeTrue()
        ->and($walk['state']->probesUsed)->toBe(2)
        ->and($walk['resolution'])->toBe('foundation_fixed')
        ->and(array_column($walk['steps'], 'depth'))->toBe([1, 2, 2, 1, 0]);
});

it('finds no gap when every probe passes, and leaves the root still hard when its relearn fails', function () {
    $graph = ['C' => ['B', 'A'], 'B' => [], 'A' => []];

    $passed = walkThrough($graph, 'C', walkOracle(), ['probe_passed', 'probe_passed', 'root_passed']);
    $failed = walkThrough($graph, 'C', walkOracle(), ['probe_passed', 'probe_passed', 'root_failed']);

    expect(walkOutcomes($passed['steps']))->toBe(['probe_passed(B)', 'probe_passed(A)', 'root_passed(C)'])
        ->and($passed['resolution'])->toBe('no_gap_found')
        ->and($failed['resolution'])->toBe('root_still_hard');
});

it('visits a diamond\'s shared prerequisite once', function () {
    $graph = ['R' => ['X', 'Y'], 'X' => ['Z'], 'Y' => ['Z'], 'Z' => []];
    $walk = walkThrough($graph, 'R', walkOracle(), ['probe_failed', 'probe_passed', 'learn_passed', 'probe_failed', 'learn_passed', 'root_passed']);

    expect(walkOutcomes($walk['steps']))->toBe([
        'probe_failed(X)', 'probe_passed(Z)', 'learn_passed(X)', 'probe_failed(Y)', 'learn_passed(Y)', 'root_passed(R)',
    ])->and($walk['state']->probesUsed)->toBe(3)
        ->and($walk['resolution'])->toBe('foundation_fixed');
});

it('skips prerequisites deeper than the depth cap', function () {
    $graph = ['R' => ['A'], 'A' => ['B'], 'B' => ['C'], 'C' => ['D'], 'D' => []];
    $walk = walkThrough($graph, 'R', walkOracle(), ['probe_failed', 'probe_failed', 'probe_failed', 'learn_passed', 'learn_passed', 'learn_passed', 'root_passed']);

    expect(walkOutcomes($walk['steps']))->toBe([
        'probe_failed(A)', 'probe_failed(B)', 'probe_failed(C)', 'skipped_depth(D)', 'learn_passed(C)', 'learn_passed(B)', 'learn_passed(A)', 'root_passed(R)',
    ])->and($walk['steps'][3]['depth'])->toBe(4);
});

it('skips probes beyond the probe cap', function () {
    $prerequisites = array_map(fn (int $i): string => "P{$i}", range(1, 9));
    $graph = ['R' => $prerequisites, ...array_fill_keys($prerequisites, [])];
    $walk = walkThrough($graph, 'R', walkOracle(), [...array_fill(0, 8, 'probe_passed'), 'root_passed']);

    expect(array_slice(walkOutcomes($walk['steps']), 7))->toBe(['probe_passed(P8)', 'skipped_limit(P9)', 'root_passed(R)'])
        ->and($walk['state']->probesUsed)->toBe(8)
        ->and($walk['resolution'])->toBe('no_gap_found');
});

it('skips mastered prerequisites and prerequisites without probe material', function () {
    $graph = ['R' => ['A', 'B', 'C'], 'A' => [], 'B' => [], 'C' => []];
    $walk = walkThrough($graph, 'R', walkOracle(mastered: ['A'], noProbe: ['B']), ['probe_failed', 'learn_passed', 'root_passed']);

    expect(walkOutcomes($walk['steps']))->toBe(['skipped_mastered(A)', 'skipped_no_material(B)', 'probe_failed(C)', 'learn_passed(C)', 'root_passed(R)'])
        ->and($walk['state']->probesUsed)->toBe(1);
});

it('moves on after the learn attempts or without learn material', function () {
    $graph = ['R' => ['A', 'B'], 'A' => [], 'B' => []];
    $walk = walkThrough($graph, 'R', walkOracle(noLearn: ['B']), ['probe_failed', 'learn_failed', 'learn_failed', 'probe_failed', 'root_passed']);

    expect(walkOutcomes($walk['steps']))->toBe([
        'probe_failed(A)', 'learn_failed(A)', 'learn_failed(A)', 'moved_on(A)', 'probe_failed(B)', 'moved_on(B)', 'root_passed(R)',
    ])->and($walk['pointers'][2])->toBe([Pointer::LEARN, 'A', 1, 2])
        ->and($walk['resolution'])->toBe('no_gap_found');
});

it('skips the root when it has no relearn material and ends the walk', function () {
    $graph = ['R' => ['A'], 'A' => []];
    $fixed = walkThrough($graph, 'R', walkOracle(noRelearn: ['R']), ['probe_failed', 'learn_passed']);
    $atCreation = RemediationWalker::advance(WalkState::start('R', $graph), walkOracle(mastered: ['A'], noRelearn: ['R']));

    expect(walkOutcomes($fixed['steps']))->toBe(['probe_failed(A)', 'learn_passed(A)', 'root_skipped(R)'])
        ->and($fixed['resolution'])->toBe('foundation_fixed')
        ->and(RemediationWalker::pointer($fixed['state']))->toBeNull()
        ->and(walkOutcomes($atCreation['steps']))->toBe(['skipped_mastered(A)', 'root_skipped(R)'])
        ->and($atCreation['ended'])->toBeTrue()
        ->and($atCreation['resolution'])->toBe('no_gap_found');
});

it('stops at the first probe at creation and never advances an ended walk', function () {
    $graph = ['R' => ['A'], 'A' => []];
    $start = RemediationWalker::advance(WalkState::start('R', $graph), walkOracle());
    $ended = RemediationWalker::replay($graph, 'R', [['outcome' => 'root_passed', 'learning_concept_id' => 'R']]);

    expect($start['steps'])->toBe([])
        ->and($start['ended'])->toBeFalse()
        ->and($start['resolution'])->toBeNull()
        ->and(RemediationWalker::pointer($start['state']))->toEqual(new Pointer(Pointer::PROBE, 'A', 1, 1))
        ->and(RemediationWalker::advance($ended, walkOracle())['steps'])->toBe([])
        ->and(RemediationWalker::pointer($ended))->toBeNull();
});

it('replays stored rows with learning_concept_id and objects', function () {
    $graph = ['C' => ['B'], 'B' => ['A'], 'A' => []];
    $rows = [
        (object) ['seq' => 1, 'outcome' => 'probe_failed', 'learning_concept_id' => 'B'],
        (object) ['seq' => 2, 'outcome' => 'probe_failed', 'learning_concept_id' => 'A'],
        (object) ['seq' => 3, 'outcome' => 'learn_failed', 'learning_concept_id' => 'A'],
    ];

    expect(RemediationWalker::pointer(RemediationWalker::replay($graph, 'C', $rows)))->toEqual(new Pointer(Pointer::LEARN, 'A', 2, 2));
});
