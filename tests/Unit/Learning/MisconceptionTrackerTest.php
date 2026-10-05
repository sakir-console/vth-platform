<?php

use App\Modules\Learning\Support\MisconceptionTracker;

/*
| The recurrence rule (spec §5.4, D-205), pure: the eleven pinned examples
| with the default thresholds (28 days, 2 dates, 2 lineages, 3 clean on 2
| dates), the window edges and the (at, id) order. Today is Saturday
| 2026-10-10; Sun 10-04, Mon 10-05, Tue 10-06, Wed 10-07, Thu 10-08.
*/

const P5_TRACKER_TODAY = '2026-10-10';

const P5_TRACKER_DAYS = ['Sun' => '2026-10-04', 'Mon' => '2026-10-05', 'Tue' => '2026-10-06', 'Wed' => '2026-10-07', 'Thu' => '2026-10-08', 'Sat' => '2026-10-10'];

/**
 * Observations from short specs `[outcome, day or date, lineage]`, each
 * one second after the previous one (ids in the same order).
 *
 * @param  list<array{0: string, 1: string, 2: string}>  $specs
 * @return list<array{id: string, outcome: string, local_date: string, lineage: string, at: string}>
 */
function p5Observations(array $specs): array
{
    $rows = [];

    foreach ($specs as $index => [$outcome, $day, $lineage]) {
        $date = P5_TRACKER_DAYS[$day] ?? $day;
        $rows[] = [
            'id' => sprintf('01k0000000000000000000%04d', $index + 1),
            'outcome' => $outcome,
            'local_date' => $date,
            'lineage' => $lineage,
            'at' => sprintf('%s %02d:00:%02d.000000', $date, 8 + intdiv($index, 60), $index % 60),
        ];
    }

    return $rows;
}

/**
 * @param  list<array{id: string, outcome: string, local_date: string, lineage: string, at: string}>  $rows
 */
function p5TrackerState(array $rows, string $today = P5_TRACKER_TODAY): ?string
{
    return MisconceptionTracker::state($rows, $today, 28, 2, 2, 3, 2)['state'] ?? null;
}

$recurring = [['hit', 'Sun', 'q1'], ['hit', 'Tue', 'q2']];
$fading = [...$recurring, ['clean', 'Wed', 'q1'], ['clean', 'Wed', 'q2'], ['clean', 'Thu', 'q1']];

it('folds the pinned examples', function (array $specs, ?string $state) {
    expect(p5TrackerState(p5Observations($specs)))->toBe($state);
})->with([
    '1 one hit' => [[['hit', 'Sun', 'q1']], 'seen'],
    '2 two questions on one date' => [[['hit', 'Sun', 'q1'], ['hit', 'Sun', 'q2']], 'seen'],
    '3 one question on two dates' => [[['hit', 'Sun', 'q1'], ['hit', 'Tue', 'q1']], 'seen'],
    '4 two dates and two questions' => [$recurring, 'recurring'],
    '5 three clean answers on two dates after the last hit' => [$fading, 'fading'],
    '6 three clean answers on one date' => [[...$recurring, ['clean', 'Wed', 'q1'], ['clean', 'Wed', 'q2'], ['clean', 'Wed', 'q3']], 'recurring'],
    '7 a new hit after fading' => [[...$fading, ['hit', 'Sat', 'q3']], 'recurring'],
    '9 unmatched wrong answers write nothing' => [$recurring, 'recurring'],
    '10 clean answers before the last hit never count' => [[['clean', 'Mon', 'q1'], ['clean', 'Tue', 'q1'], ['hit', 'Wed', 'q1']], 'seen'],
]);

it('keeps only the window of 28 dates ending today (example 8)', function () {
    $outside = p5Observations([['hit', '2026-09-12', 'q1'], ['hit', '2026-09-12', 'q2']]);
    $edge = p5Observations([['hit', '2026-09-13', 'q1'], ['hit', '2026-09-14', 'q2']]);
    $future = p5Observations([['hit', '2026-10-11', 'q1'], ['hit', '2026-10-12', 'q2']]);

    expect(p5TrackerState($outside))->toBeNull()
        ->and(p5TrackerState(p5Observations([['hit', '2026-09-12', 'q1'], ['hit', '2026-09-13', 'q2']])))->toBe('seen')
        ->and(p5TrackerState($edge))->toBe('recurring')
        ->and(p5TrackerState($future))->toBeNull()
        ->and(p5TrackerState([]))->toBeNull()
        ->and(p5TrackerState(p5Observations([['clean', 'Sun', 'q1'], ['clean', 'Tue', 'q2']])))->toBeNull();
});

it('reads the given local dates across the Asia/Dhaka midnight (example 11)', function () {
    $rows = [
        ['id' => '01k00000000000000000000001', 'outcome' => 'hit', 'local_date' => '2026-10-06', 'lineage' => 'q1', 'at' => '2026-10-06 17:59:59.000000'],
        ['id' => '01k00000000000000000000002', 'outcome' => 'hit', 'local_date' => '2026-10-07', 'lineage' => 'q2', 'at' => '2026-10-06 18:00:00.000000'],
    ];

    expect(p5TrackerState($rows))->toBe('recurring');
});

it('reports the counts and the first and last hit dates', function () {
    $state = MisconceptionTracker::state(p5Observations([['hit', 'Sun', 'q1'], ['clean', 'Mon', 'q1'], ['hit', 'Tue', 'q2'], ['hit', 'Tue', 'q2'], ['clean', 'Wed', 'q1']]), P5_TRACKER_TODAY, 28, 2, 2, 3, 2);

    expect($state)->toBe([
        'state' => 'recurring',
        'hits' => 3,
        'hit_dates' => 2,
        'hit_lineages' => 2,
        'first_hit_on' => '2026-10-04',
        'last_hit_on' => '2026-10-06',
        'clean_after' => 1,
    ]);
});

it('orders observations by instant, then id, whatever their input order', function () {
    // The last hit and a clean answer share an instant: the id decides.
    $rows = [
        ['id' => '01k00000000000000000000004', 'outcome' => 'clean', 'local_date' => '2026-10-07', 'lineage' => 'q1', 'at' => '2026-10-07 09:00:00.000000'],
        ['id' => '01k00000000000000000000001', 'outcome' => 'hit', 'local_date' => '2026-10-04', 'lineage' => 'q1', 'at' => '2026-10-04 09:00:00.000000'],
        ['id' => '01k00000000000000000000005', 'outcome' => 'clean', 'local_date' => '2026-10-08', 'lineage' => 'q1', 'at' => '2026-10-08 09:00:00.000000'],
        ['id' => '01k00000000000000000000003', 'outcome' => 'hit', 'local_date' => '2026-10-07', 'lineage' => 'q2', 'at' => '2026-10-07 09:00:00.000000'],
        ['id' => '01k00000000000000000000002', 'outcome' => 'clean', 'local_date' => '2026-10-07', 'lineage' => 'q2', 'at' => '2026-10-07 09:00:00.000000'],
        ['id' => '01k00000000000000000000006', 'outcome' => 'clean', 'local_date' => '2026-10-08', 'lineage' => 'q2', 'at' => '2026-10-08 09:00:01.000000'],
    ];

    // Clean after the last hit (…03): …04, …05, …06 on two dates; …02 is before it.
    expect(MisconceptionTracker::state($rows, P5_TRACKER_TODAY, 28, 2, 2, 3, 2))->toMatchArray(['state' => 'fading', 'clean_after' => 3])
        ->and(MisconceptionTracker::state(array_reverse($rows), P5_TRACKER_TODAY, 28, 2, 2, 3, 2))->toMatchArray(['state' => 'fading', 'clean_after' => 3]);
});

it('folds each misconception on its own and leaves out those without a hit', function () {
    $rows = [
        ...array_map(fn (array $row): array => ['learning_misconception_id' => 'm1', ...$row], p5Observations([['hit', 'Sun', 'q1'], ['hit', 'Tue', 'q2']])),
        ...array_map(fn (array $row): array => ['learning_misconception_id' => 'm2', ...$row], p5Observations([['hit', 'Tue', 'q1']])),
        ...array_map(fn (array $row): array => ['learning_misconception_id' => 'm3', ...$row], p5Observations([['clean', 'Tue', 'q1']])),
    ];

    $states = MisconceptionTracker::statesByMisconception($rows, P5_TRACKER_TODAY, 28, 2, 2, 3, 2);

    expect(array_keys($states))->toBe(['m1', 'm2'])
        ->and($states['m1']['state'])->toBe('recurring')
        ->and($states['m2']['state'])->toBe('seen');
});

it('takes its thresholds as arguments', function () {
    $rows = p5Observations([['hit', 'Sun', 'q1'], ['hit', 'Tue', 'q1']]);

    expect(MisconceptionTracker::state($rows, P5_TRACKER_TODAY, 28, 2, 1, 3, 2)['state'])->toBe('recurring')
        ->and(MisconceptionTracker::state($rows, P5_TRACKER_TODAY, 5, 2, 1, 3, 2)['state'])->toBe('seen');
});
