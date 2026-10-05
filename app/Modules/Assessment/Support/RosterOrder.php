<?php

namespace App\Modules\Assessment\Support;

/**
 * The one order of every list of children (spec §5.6, D-213), pure and
 * equal to the Phase 2 roster query of `MyClassesController::students()`:
 * a missing roll number last, then shorter roll numbers first
 * (`char_length`), then the roll number in binary order ('9' before '10',
 * '10' before '1A'), then the enrolment id. Children are never ranked by
 * anything else.
 */
final class RosterOrder
{
    /**
     * @template T of array<string, mixed>|object
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    public static function sort(array $rows, string $rollKey = 'roll_number', string $idKey = 'enrollment_id'): array
    {
        usort($rows, fn (array|object $a, array|object $b): int => self::compare(
            self::field($a, $rollKey),
            self::field($a, $idKey),
            self::field($b, $rollKey),
            self::field($b, $idKey),
        ));

        return array_values($rows);
    }

    public static function compare(?string $rollA, ?string $idA, ?string $rollB, ?string $idB): int
    {
        $order = [$rollA === null ? 1 : 0, $rollA === null ? 0 : mb_strlen($rollA)] <=> [$rollB === null ? 1 : 0, $rollB === null ? 0 : mb_strlen($rollB)];

        if ($order === 0) {
            $order = strcmp((string) $rollA, (string) $rollB) <=> 0;
        }

        return $order !== 0 ? $order : strcmp((string) $idA, (string) $idB) <=> 0;
    }

    private static function field(array|object $row, string $key): ?string
    {
        $value = is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);

        return $value === null ? null : (string) $value;
    }
}
