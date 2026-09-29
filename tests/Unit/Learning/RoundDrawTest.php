<?php

use App\Modules\Learning\Support\RoundDraw;

/*
| The round draw (D-161, spec §6.4), pure: waiting elsewhere last, then
| already drawn in this run, then revealed, then answered today, then least
| recently answered, then position; the drawn questions come back in
| position order.
*/

/**
 * Five pool questions q1…q5 at positions 1…5 with lineages l1…l5.
 *
 * @return list<array{id: string, lineage_id: string, position: int}>
 */
function roundDrawPool(int $count = 5): array
{
    return array_map(fn (int $i): array => ['id' => "q{$i}", 'lineage_id' => "l{$i}", 'position' => $i], range(1, $count));
}

it('draws the first questions by position when nothing distinguishes them', function () {
    expect(RoundDraw::select(roundDrawPool(), [], [], [], [], [], 3))->toBe(['q1', 'q2', 'q3']);
});

it('draws the whole pool when it is smaller than the round, and nothing for an empty pool', function () {
    expect(RoundDraw::select(roundDrawPool(2), [], [], [], [], [], 3))->toBe(['q1', 'q2'])
        ->and(RoundDraw::select([], [], [], [], [], [], 3))->toBe([])
        ->and(RoundDraw::select(roundDrawPool(), [], [], [], [], [], 0))->toBe([]);
});

it('draws questions not yet drawn in this run first and wraps when too few remain', function () {
    expect(RoundDraw::select(roundDrawPool(), [], ['q1', 'q2', 'q3'], [], [], [], 3))->toBe(['q1', 'q4', 'q5'])
        ->and(RoundDraw::select(roundDrawPool(4), [], ['q1', 'q2', 'q3'], [], [], [], 3))->toBe(['q1', 'q2', 'q4'])
        ->and(RoundDraw::select(roundDrawPool(), [], ['l4'], [], [], [], 3))->toBe(['q1', 'q2', 'q3']);
});

it('ranks a revealed lineage after every unrevealed one and before an already drawn one', function () {
    expect(RoundDraw::select(roundDrawPool(), [], [], ['l1', 'l2'], [], [], 3))->toBe(['q3', 'q4', 'q5'])
        ->and(RoundDraw::select(roundDrawPool(), [], [], ['l1', 'l2', 'l3'], [], [], 3))->toBe(['q1', 'q4', 'q5'])
        ->and(RoundDraw::select(roundDrawPool(), [], ['q3', 'q4', 'q5'], ['l1'], [], [], 3))->toBe(['q1', 'q2', 'q3']);
});

it('ranks a lineage waiting in another open run after everything else', function () {
    $pool = roundDrawPool(4);

    expect(RoundDraw::select($pool, ['l2'], [], [], [], [], 3))->toBe(['q1', 'q3', 'q4'])
        ->and(RoundDraw::select($pool, ['l1', 'l2'], ['q3', 'q4'], ['l3', 'l4'], ['l3', 'l4'], [], 3))->toBe(['q1', 'q3', 'q4'])
        ->and(RoundDraw::select(roundDrawPool(3), ['l1'], [], [], [], [], 3))->toBe(['q1', 'q2', 'q3']);
});

it('prefers lineages not answered today, then the least recently answered, never answered first', function () {
    $last = ['l1' => '2026-09-27 10:00:00.000000', 'l2' => '2026-09-26 10:00:00.000000', 'l3' => '2026-09-25 10:00:00.000000'];

    expect(RoundDraw::select(roundDrawPool(), [], [], [], ['l4', 'l5'], [], 3))->toBe(['q1', 'q2', 'q3'])
        ->and(RoundDraw::select(roundDrawPool(), [], [], [], ['l1'], [], 3))->toBe(['q2', 'q3', 'q4'])
        ->and(RoundDraw::select(roundDrawPool(3), [], [], [], [], $last, 2))->toBe(['q2', 'q3'])
        ->and(RoundDraw::select(roundDrawPool(), [], [], [], [], $last, 3))->toBe(['q3', 'q4', 'q5']);
});

it('breaks full ties by id and returns the drawn questions in position order', function () {
    $pool = [
        ['id' => 'qb', 'lineage_id' => 'lb', 'position' => 2],
        ['id' => 'qa', 'lineage_id' => 'la', 'position' => 2],
        ['id' => 'qc', 'lineage_id' => 'lc', 'position' => 1],
    ];

    expect(RoundDraw::select($pool, [], [], [], [], [], 2))->toBe(['qc', 'qa'])
        ->and(RoundDraw::select($pool, [], ['qc'], [], [], [], 2))->toBe(['qa', 'qb']);
});
