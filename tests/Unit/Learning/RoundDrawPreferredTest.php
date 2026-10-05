<?php

use App\Modules\Learning\Support\RoundDraw;

/*
| The round draw's Phase 5 preference (spec §5.5, D-232), pure: with
| `$preferred = []` every Phase 4 dataset draws exactly as before, and a
| preferred lineage ranks right after "already drawn in this run" (before
| revealed, answered today, least recently answered and position).
*/

/**
 * Pool questions q1…qN at positions 1…N with lineages l1…lN.
 *
 * @return list<array{id: string, lineage_id: string, position: int}>
 */
function p5DrawPool(int $count = 5): array
{
    return array_map(fn (int $i): array => ['id' => "q{$i}", 'lineage_id' => "l{$i}", 'position' => $i], range(1, $count));
}

$last = ['l1' => '2026-09-27 10:00:00.000000', 'l2' => '2026-09-26 10:00:00.000000', 'l3' => '2026-09-25 10:00:00.000000'];
$tied = [
    ['id' => 'qb', 'lineage_id' => 'lb', 'position' => 2],
    ['id' => 'qa', 'lineage_id' => 'la', 'position' => 2],
    ['id' => 'qc', 'lineage_id' => 'lc', 'position' => 1],
];

it('draws every Phase 4 dataset unchanged with no preferred lineage', function (array $arguments, array $expected) {
    expect(RoundDraw::select(...$arguments))->toBe($expected)
        ->and(RoundDraw::select(...[...$arguments, []]))->toBe($expected);
})->with([
    'by position' => [[p5DrawPool(), [], [], [], [], [], 3], ['q1', 'q2', 'q3']],
    'a small pool' => [[p5DrawPool(2), [], [], [], [], [], 3], ['q1', 'q2']],
    'an empty pool' => [[[], [], [], [], [], [], 3], []],
    'a round of zero' => [[p5DrawPool(), [], [], [], [], [], 0], []],
    'drawn in this run' => [[p5DrawPool(), [], ['q1', 'q2', 'q3'], [], [], [], 3], ['q1', 'q4', 'q5']],
    'drawn in this run, wrapping' => [[p5DrawPool(4), [], ['q1', 'q2', 'q3'], [], [], [], 3], ['q1', 'q2', 'q4']],
    'drawn by lineage' => [[p5DrawPool(), [], ['l4'], [], [], [], 3], ['q1', 'q2', 'q3']],
    'revealed' => [[p5DrawPool(), [], [], ['l1', 'l2'], [], [], 3], ['q3', 'q4', 'q5']],
    'revealed, three' => [[p5DrawPool(), [], [], ['l1', 'l2', 'l3'], [], [], 3], ['q1', 'q4', 'q5']],
    'revealed after drawn' => [[p5DrawPool(), [], ['q3', 'q4', 'q5'], ['l1'], [], [], 3], ['q1', 'q2', 'q3']],
    'open elsewhere' => [[p5DrawPool(4), ['l2'], [], [], [], [], 3], ['q1', 'q3', 'q4']],
    'open elsewhere, mixed' => [[p5DrawPool(4), ['l1', 'l2'], ['q3', 'q4'], ['l3', 'l4'], ['l3', 'l4'], [], 3], ['q1', 'q3', 'q4']],
    'open elsewhere, whole pool' => [[p5DrawPool(3), ['l1'], [], [], [], [], 3], ['q1', 'q2', 'q3']],
    'answered today, others' => [[p5DrawPool(), [], [], [], ['l4', 'l5'], [], 3], ['q1', 'q2', 'q3']],
    'answered today, first' => [[p5DrawPool(), [], [], [], ['l1'], [], 3], ['q2', 'q3', 'q4']],
    'least recently answered' => [[p5DrawPool(3), [], [], [], [], $last, 2], ['q2', 'q3']],
    'never answered first' => [[p5DrawPool(), [], [], [], [], $last, 3], ['q3', 'q4', 'q5']],
    'ties by id' => [[$tied, [], [], [], [], [], 2], ['qc', 'qa']],
    'ties by id after drawn' => [[$tied, [], ['qc'], [], [], [], 2], ['qa', 'qb']],
]);

it('draws preferred lineages first among questions not yet drawn in this run', function () {
    expect(RoundDraw::select(p5DrawPool(), [], [], [], [], [], 2, ['l4', 'l5']))->toBe(['q4', 'q5'])
        ->and(RoundDraw::select(p5DrawPool(), [], [], [], [], [], 3, ['l5']))->toBe(['q1', 'q2', 'q5'])
        ->and(RoundDraw::select(p5DrawPool(), [], [], [], [], [], 5, ['l5']))->toBe(['q1', 'q2', 'q3', 'q4', 'q5']);
});

it('ranks a preferred lineage before revealed, answered today and recently answered ones', function () {
    expect(RoundDraw::select(p5DrawPool(), [], [], ['l4'], [], [], 1, ['l4']))->toBe(['q4'])
        ->and(RoundDraw::select(p5DrawPool(), [], [], [], ['l4'], [], 1, ['l4']))->toBe(['q4'])
        ->and(RoundDraw::select(p5DrawPool(3), [], [], [], [], ['l3' => '2026-09-29 10:00:00.000000'], 1, ['l3']))->toBe(['q3']);
});

it('ranks a preferred lineage after one already drawn in this run and after one waiting elsewhere', function () {
    expect(RoundDraw::select(p5DrawPool(3), [], ['q3'], [], [], [], 2, ['l3']))->toBe(['q1', 'q2'])
        ->and(RoundDraw::select(p5DrawPool(3), ['l3'], [], [], [], [], 2, ['l3']))->toBe(['q1', 'q2'])
        ->and(RoundDraw::select(p5DrawPool(3), [], ['q1', 'q2', 'q3'], [], [], [], 1, ['l3']))->toBe(['q3']);
});

it('ignores preferred lineages that are not in the pool', function () {
    expect(RoundDraw::select(p5DrawPool(), [], [], [], [], [], 3, ['l9']))->toBe(['q1', 'q2', 'q3']);
});
