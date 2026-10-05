<?php

use App\Modules\Assessment\Support\RosterOrder;

/*
| Roll order (spec §5.6, D-213), pure: a missing roll number last, then
| `char_length`, then the roll number in binary order, then the enrolment
| id — the Phase 2 roster query's order.
*/

/**
 * @param  list<array{0: string|null, 1: string}>  $rows  [roll_number, enrollment_id]
 * @return list<string> enrolment ids in roll order
 */
function p5RollOrder(array $rows): array
{
    $sorted = RosterOrder::sort(array_map(fn (array $row): array => ['roll_number' => $row[0], 'enrollment_id' => $row[1]], $rows));

    return array_column($sorted, 'enrollment_id');
}

it('orders children by roll number as the roster does', function (array $rows, array $expected) {
    expect(p5RollOrder($rows))->toBe($expected)
        ->and(p5RollOrder(array_reverse($rows)))->toBe($expected);
})->with([
    'numbers by length first' => [[['10', 'e1'], ['9', 'e2'], ['2', 'e3']], ['e3', 'e2', 'e1']],
    'missing roll last' => [[[null, 'e1'], ['3', 'e2'], [null, 'e0']], ['e2', 'e0', 'e1']],
    'binary order within a length' => [[['1A', 'e1'], ['10', 'e2'], ['1a', 'e3']], ['e2', 'e1', 'e3']],
    'Bengali digits count as characters' => [[['১০', 'e1'], ['৯', 'e2'], ['11', 'e3']], ['e2', 'e3', 'e1']],
    'equal rolls by enrolment id' => [[['5', 'e9'], ['5', 'e1'], ['5', 'e5']], ['e1', 'e5', 'e9']],
    'nine before ten before 1A' => [[['1A', 'e1'], ['10', 'e2'], ['9', 'e3']], ['e3', 'e2', 'e1']],
]);

it('sorts objects and other key names', function () {
    $rows = [(object) ['roll' => '2', 'id' => 'b'], (object) ['roll' => null, 'id' => 'a'], (object) ['roll' => '1', 'id' => 'c']];

    expect(array_column(RosterOrder::sort($rows, 'roll', 'id'), 'id'))->toBe(['c', 'b', 'a']);
});
