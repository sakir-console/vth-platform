<?php

namespace App\Modules\Learning\Support;

/**
 * The shown order of an order question's items and of the right-hand
 * texts of a match question's pairs (D-191, spec §6.13), pure: sorted by
 * sha256(run_question_id|item_id), ties by position; when that is exactly
 * the correct order it is rotated left by one, so a question is never
 * shown already solved. Shown keys are 1…n in this order. An answer's
 * arrangement is a list of shown keys; it is stored as the item positions
 * those keys stand for (the correct answer is always 1,2,…,n).
 */
final class ItemOrder
{
    /**
     * @template T of array{id: string, position: int}
     *
     * @param  list<T>  $items
     * @return list<T> in shown order; the key of entry i is i + 1
     */
    public static function order(string $runQuestionId, array $items): array
    {
        $keyed = array_map(fn (array $item): array => [
            'hash' => hash('sha256', $runQuestionId.'|'.$item['id']),
            'position' => (int) $item['position'],
            'item' => $item,
        ], $items);

        usort($keyed, fn (array $a, array $b): int => [$a['hash'], $a['position']] <=> [$b['hash'], $b['position']]);

        $shown = array_map(fn (array $entry): array => $entry['item'], $keyed);
        $positions = array_map(fn (array $item): int => (int) $item['position'], $shown);
        $correct = $positions;
        sort($correct);

        if (count($shown) > 1 && $positions === $correct) {
            $shown[] = array_shift($shown);
        }

        return array_values($shown);
    }

    /**
     * Maps shown keys to item positions, or null when the keys are not
     * exactly n distinct integers 1…n.
     *
     * @param  list<array{id: string, position: int}>  $items
     * @param  array<int, mixed>  $keys
     * @return list<int>|null
     */
    public static function positionsOf(string $runQuestionId, array $items, array $keys): ?array
    {
        $count = count($items);

        if (! array_is_list($keys) || count($keys) !== $count) {
            return null;
        }

        $shown = self::order($runQuestionId, $items);
        $positions = [];
        $seen = [];

        foreach ($keys as $key) {
            $key = self::integer($key);

            if ($key === null || $key < 1 || $key > $count || isset($seen[$key])) {
                return null;
            }

            $seen[$key] = true;
            $positions[] = (int) $shown[$key - 1]['position'];
        }

        return $positions;
    }

    /**
     * The inverse of positionsOf(): the shown keys of stored positions, so
     * the child sees the arrangement as they made it.
     *
     * @param  list<array{id: string, position: int}>  $items
     * @param  list<int>  $positions
     * @return list<int>
     */
    public static function keysOf(string $runQuestionId, array $items, array $positions): array
    {
        $keyOfPosition = [];

        foreach (self::order($runQuestionId, $items) as $index => $item) {
            $keyOfPosition[(int) $item['position']] = $index + 1;
        }

        return array_map(fn (int $position): int => $keyOfPosition[$position] ?? 0, $positions);
    }

    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[0-9]{1,2}$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
