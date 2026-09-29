<?php

use App\Modules\Learning\Support\MasteryMachine;

/*
| Mastery (D-162, spec §6.6), pure: every transition row, the later-date
| rule, mastered → provisional, consecutive_failed saturation, the review
| date, and the fold equal to the step-by-step projection.
*/

/**
 * @param  array<string, mixed>  $overrides
 * @return array{state: string, consecutive_failed: int, rounds_passed: int, rounds_failed: int, provisional_on: string|null, mastered_on: string|null}
 */
function masteryRow(string $state, array $overrides = []): array
{
    return [
        'state' => $state,
        'consecutive_failed' => 0,
        'rounds_passed' => 3,
        'rounds_failed' => 2,
        'provisional_on' => $state === 'provisional' ? '2026-09-28' : null,
        'mastered_on' => $state === 'mastered' ? '2026-09-20' : null,
        ...$overrides,
    ];
}

it('applies each transition row of the mastery table', function (?array $row, bool $passed, string $date, array $expected) {
    expect(MasteryMachine::apply($row, $passed, $date))->toBe($expected);
})->with([
    'a first pass makes it provisional' => [null, true, '2026-09-28', [
        'state' => 'provisional', 'consecutive_failed' => 0, 'rounds_passed' => 1, 'rounds_failed' => 0,
        'provisional_on' => '2026-09-28', 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'a pass from learning' => [masteryRow('learning', ['consecutive_failed' => 1]), true, '2026-09-28', [
        'state' => 'provisional', 'consecutive_failed' => 0, 'rounds_passed' => 4, 'rounds_failed' => 2,
        'provisional_on' => '2026-09-28', 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'a pass from struggling' => [masteryRow('struggling', ['consecutive_failed' => 3]), true, '2026-09-30', [
        'state' => 'provisional', 'consecutive_failed' => 0, 'rounds_passed' => 4, 'rounds_failed' => 2,
        'provisional_on' => '2026-09-30', 'mastered_on' => null, 'review_due_on' => '2026-10-01',
    ]],
    'a pass on a later date masters it' => [masteryRow('provisional'), true, '2026-09-29', [
        'state' => 'mastered', 'consecutive_failed' => 0, 'rounds_passed' => 4, 'rounds_failed' => 2,
        'provisional_on' => null, 'mastered_on' => '2026-09-29', 'review_due_on' => null,
    ]],
    'a pass on the same date keeps it provisional' => [masteryRow('provisional'), true, '2026-09-28', [
        'state' => 'provisional', 'consecutive_failed' => 0, 'rounds_passed' => 4, 'rounds_failed' => 2,
        'provisional_on' => '2026-09-28', 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'a pass on an earlier date keeps it provisional' => [masteryRow('provisional'), true, '2026-09-27', [
        'state' => 'provisional', 'consecutive_failed' => 0, 'rounds_passed' => 4, 'rounds_failed' => 2,
        'provisional_on' => '2026-09-28', 'mastered_on' => null, 'review_due_on' => '2026-09-28',
    ]],
    'a pass keeps it mastered' => [masteryRow('mastered'), true, '2026-10-05', [
        'state' => 'mastered', 'consecutive_failed' => 0, 'rounds_passed' => 4, 'rounds_failed' => 2,
        'provisional_on' => null, 'mastered_on' => '2026-09-20', 'review_due_on' => null,
    ]],
    'a first fail makes it learning' => [null, false, '2026-09-28', [
        'state' => 'learning', 'consecutive_failed' => 1, 'rounds_passed' => 0, 'rounds_failed' => 1,
        'provisional_on' => null, 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'a second consecutive fail makes it struggling' => [masteryRow('learning', ['consecutive_failed' => 1]), false, '2026-09-28', [
        'state' => 'struggling', 'consecutive_failed' => 2, 'rounds_passed' => 3, 'rounds_failed' => 3,
        'provisional_on' => null, 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'a fail from provisional makes it learning' => [masteryRow('provisional'), false, '2026-09-28', [
        'state' => 'learning', 'consecutive_failed' => 1, 'rounds_passed' => 3, 'rounds_failed' => 3,
        'provisional_on' => null, 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'a fail from mastered: confirm it again tomorrow' => [masteryRow('mastered'), false, '2026-10-05', [
        'state' => 'provisional', 'consecutive_failed' => 1, 'rounds_passed' => 3, 'rounds_failed' => 3,
        'provisional_on' => '2026-10-05', 'mastered_on' => null, 'review_due_on' => '2026-10-06',
    ]],
    'a fail keeps it struggling' => [masteryRow('struggling', ['consecutive_failed' => 4]), false, '2026-09-28', [
        'state' => 'struggling', 'consecutive_failed' => 5, 'rounds_passed' => 3, 'rounds_failed' => 3,
        'provisional_on' => null, 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'consecutive_failed saturates at 99' => [masteryRow('struggling', ['consecutive_failed' => 99]), false, '2026-09-28', [
        'state' => 'struggling', 'consecutive_failed' => 99, 'rounds_passed' => 3, 'rounds_failed' => 3,
        'provisional_on' => null, 'mastered_on' => null, 'review_due_on' => '2026-09-29',
    ]],
    'the review date crosses a month end' => [null, false, '2026-09-30', [
        'state' => 'learning', 'consecutive_failed' => 1, 'rounds_passed' => 0, 'rounds_failed' => 1,
        'provisional_on' => null, 'mastered_on' => null, 'review_due_on' => '2026-10-01',
    ]],
]);

it('takes the struggle threshold and the review delay as arguments', function () {
    expect(MasteryMachine::apply(null, false, '2026-09-28', 1)['state'])->toBe('struggling')
        ->and(MasteryMachine::apply(masteryRow('learning', ['consecutive_failed' => 1]), false, '2026-09-28', 3)['state'])->toBe('learning')
        ->and(MasteryMachine::apply(masteryRow('mastered'), false, '2026-09-28', 1)['state'])->toBe('struggling')
        ->and(MasteryMachine::apply(null, true, '2026-09-28', 2, 3)['review_due_on'])->toBe('2026-10-01');
});

it('folds evidence into exactly the step-by-step projection, per concept and with the last evidence row', function () {
    $evidence = [
        ['id' => 'e1', 'learning_concept_id' => 'a', 'passed' => false, 'local_date' => '2026-09-26', 'occurred_at' => '2026-09-26 04:00:00.000000'],
        ['id' => 'e2', 'learning_concept_id' => 'b', 'passed' => true, 'local_date' => '2026-09-26', 'occurred_at' => '2026-09-26 04:00:00.000000'],
        ['id' => 'e3', 'learning_concept_id' => 'a', 'passed' => false, 'local_date' => '2026-09-27', 'occurred_at' => '2026-09-27 04:00:00.000000'],
        ['id' => 'e4', 'learning_concept_id' => 'a', 'passed' => true, 'local_date' => '2026-09-27', 'occurred_at' => '2026-09-27 05:00:00.000001'],
        ['id' => 'e5', 'learning_concept_id' => 'b', 'passed' => true, 'local_date' => '2026-09-28', 'occurred_at' => '2026-09-28 04:00:00.000000'],
        ['id' => 'e6', 'learning_concept_id' => 'a', 'passed' => true, 'local_date' => '2026-09-28', 'occurred_at' => '2026-09-28 04:00:00.000000'],
        ['id' => 'e7', 'learning_concept_id' => 'b', 'passed' => false, 'local_date' => '2026-09-29', 'occurred_at' => '2026-09-29 04:00:00.000000'],
    ];

    $expected = [];

    foreach ($evidence as $row) {
        $expected[$row['learning_concept_id']] = [
            ...MasteryMachine::apply($expected[$row['learning_concept_id']] ?? null, $row['passed'], $row['local_date']),
            'last_evidence_id' => $row['id'],
            'last_evidence_at' => $row['occurred_at'],
        ];
    }

    $shuffled = [$evidence[6], $evidence[2], $evidence[0], $evidence[5], $evidence[1], $evidence[4], $evidence[3]];
    $objects = array_map(fn (array $row): object => (object) $row, $evidence);

    expect(MasteryMachine::fold($evidence))->toBe($expected)
        ->and(MasteryMachine::fold($shuffled))->toBe($expected)
        ->and(MasteryMachine::fold($objects))->toBe($expected)
        ->and($expected['a']['state'])->toBe('mastered')
        ->and($expected['a']['last_evidence_id'])->toBe('e6')
        ->and($expected['b']['state'])->toBe('provisional')
        ->and($expected['b']['provisional_on'])->toBe('2026-09-29')
        ->and(MasteryMachine::fold([]))->toBe([]);
});

it('folds a fail from mastered and a regained mastery on later dates', function () {
    $evidence = [
        ['id' => 'e1', 'learning_concept_id' => 'a', 'passed' => true, 'local_date' => '2026-09-26', 'occurred_at' => '2026-09-26 04:00:00.000000'],
        ['id' => 'e2', 'learning_concept_id' => 'a', 'passed' => true, 'local_date' => '2026-09-27', 'occurred_at' => '2026-09-27 04:00:00.000000'],
        ['id' => 'e3', 'learning_concept_id' => 'a', 'passed' => false, 'local_date' => '2026-09-28', 'occurred_at' => '2026-09-28 04:00:00.000000'],
        ['id' => 'e4', 'learning_concept_id' => 'a', 'passed' => true, 'local_date' => '2026-09-29', 'occurred_at' => '2026-09-29 04:00:00.000000'],
    ];

    expect(MasteryMachine::fold(array_slice($evidence, 0, 2))['a']['state'])->toBe('mastered')
        ->and(MasteryMachine::fold(array_slice($evidence, 0, 3))['a'])->toMatchArray(['state' => 'provisional', 'provisional_on' => '2026-09-28', 'mastered_on' => null, 'consecutive_failed' => 1])
        ->and(MasteryMachine::fold($evidence)['a'])->toMatchArray(['state' => 'mastered', 'mastered_on' => '2026-09-29', 'rounds_passed' => 3, 'rounds_failed' => 1, 'last_evidence_id' => 'e4']);
});
