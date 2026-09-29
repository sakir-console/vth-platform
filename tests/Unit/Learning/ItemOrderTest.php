<?php

require_once __DIR__.'/../../Helpers/Learning.php';

use App\Modules\Learning\Support\ItemOrder;

/*
| The shown order of order items and match right-hand texts (D-191, spec
| §6.13), pure: hash order, rotated left by one when it is exactly the
| correct order, so a question is never shown solved; keys map to item
| positions and back.
*/

/**
 * @return list<array{id: string, position: int}>
 */
function itemOrderItems(int $count, string $prefix = 'item'): array
{
    return array_map(fn (int $i): array => ['id' => learningTestUlid("{$prefix}-{$i}"), 'position' => $i], range(1, $count));
}

it('never shows the items in their correct order, and every item still reaches every key', function (int $count) {
    $items = itemOrderItems($count, "items-{$count}");
    $keysOfItem = [];

    foreach (range(1, 500) as $i) {
        $shown = ItemOrder::order(learningTestUlid("run-question-{$count}-{$i}"), $items);
        $positions = array_column($shown, 'position');

        expect($positions)->not->toBe(range(1, $count));

        $sorted = $positions;
        sort($sorted);
        expect($sorted)->toBe(range(1, $count));

        foreach ($positions as $index => $position) {
            $keysOfItem[$position][$index + 1] = true;
        }
    }

    foreach (range(1, $count) as $position) {
        $keys = array_keys($keysOfItem[$position]);
        sort($keys);

        expect($keys)->toBe(range(1, $count), "item {$position}");
    }
})->with([3, 4, 5]);

it('rotates a hash order that is exactly the correct order left by one', function () {
    $runQuestionId = learningTestUlid('rotation');
    $items = itemOrderItems(4, 'rotation');
    $hashOrder = $items;
    usort($hashOrder, fn (array $a, array $b): int => strcmp(hash('sha256', $runQuestionId.'|'.$a['id']), hash('sha256', $runQuestionId.'|'.$b['id'])));

    // Give the items the positions of their hash order, so the hash order is the correct one.
    $solved = array_map(fn (array $item, int $index): array => [...$item, 'position' => $index + 1], $hashOrder, array_keys($hashOrder));

    expect(array_column(ItemOrder::order($runQuestionId, $solved), 'position'))->toBe([2, 3, 4, 1]);
});

it('keeps the hash order when it is not the correct one', function () {
    $runQuestionId = learningTestUlid('kept');
    $items = itemOrderItems(5, 'kept');
    $hashOrder = $items;
    usort($hashOrder, fn (array $a, array $b): int => strcmp(hash('sha256', $runQuestionId.'|'.$a['id']), hash('sha256', $runQuestionId.'|'.$b['id'])));

    if (array_column($hashOrder, 'position') !== range(1, 5)) {
        expect(ItemOrder::order($runQuestionId, $items))->toBe($hashOrder);
    } else {
        expect(array_column(ItemOrder::order($runQuestionId, $items), 'position'))->toBe([2, 3, 4, 5, 1]);
    }
});

it('maps shown keys to positions and back', function (int $count) {
    $items = itemOrderItems($count, "map-{$count}");
    $runQuestionId = learningTestUlid("map-run-{$count}");
    $shown = ItemOrder::order($runQuestionId, $items);
    $correctKeys = array_map(fn (int $position): int => array_search($position, array_column($shown, 'position'), true) + 1, range(1, $count));

    expect(ItemOrder::positionsOf($runQuestionId, $items, $correctKeys))->toBe(range(1, $count))
        ->and(ItemOrder::keysOf($runQuestionId, $items, range(1, $count)))->toBe($correctKeys)
        ->and(ItemOrder::positionsOf($runQuestionId, $items, range(1, $count)))->toBe(array_column($shown, 'position'))
        ->and(ItemOrder::keysOf($runQuestionId, $items, array_column($shown, 'position')))->toBe(range(1, $count));

    $reversed = array_reverse(range(1, $count));
    expect(ItemOrder::keysOf($runQuestionId, $items, ItemOrder::positionsOf($runQuestionId, $items, $reversed)))->toBe($reversed);
})->with([3, 4, 5]);

it('refuses arrangements that are not exactly n distinct keys 1…n', function (array $keys) {
    expect(ItemOrder::positionsOf(learningTestUlid('refused'), itemOrderItems(3, 'refused'), $keys))->toBeNull();
})->with([
    'too short' => [[1, 2]],
    'too long' => [[1, 2, 3, 1]],
    'a duplicate' => [[1, 1, 2]],
    'a zero' => [[0, 1, 2]],
    'out of range' => [[1, 2, 4]],
    'a negative key' => [[-1, 2, 3]],
    'a fraction' => [[1.0, 2, 3]],
    'a word' => [['one', 2, 3]],
    'a nested list' => [[[1], 2, 3]],
    'not a list' => [[1 => 1, 2 => 2, 3 => 3]],
    'empty' => [[]],
]);

it('accepts digit strings as keys', function () {
    $items = itemOrderItems(3, 'strings');
    $runQuestionId = learningTestUlid('strings');

    expect(ItemOrder::positionsOf($runQuestionId, $items, ['1', '2', '3']))->toBe(ItemOrder::positionsOf($runQuestionId, $items, [1, 2, 3]));
});
