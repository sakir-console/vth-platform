<?php

namespace App\Modules\Learning\Support;

/**
 * The recurrence rule of a misconception (spec §5.4, D-205), pure: no I/O,
 * facade, config or clock. Thresholds are arguments; callers read
 * `vth.misconceptions`. Dates are Asia/Dhaka `Y-m-d` strings as stored in
 * `local_date`; `at` is the stored instant (`Y-m-d H:i:s.u`), used only to
 * order observations, with the id as the tie-break.
 *
 * Within the `$windowDays` dates ending today:
 * - `recurring`: hits on at least `$minHitDates` distinct dates and at
 *   least `$minHitLineages` distinct question lineages;
 * - `fading`: recurring, and after the last hit at least `$fadeMinClean`
 *   clean observations on at least `$fadeMinCleanDates` distinct dates;
 * - `seen`: any other hit in the window;
 * - null: no hit in the window.
 */
final class MisconceptionTracker
{
    /**
     * @param  list<array{id: string, outcome: string, local_date: string, lineage: string, at: string}>  $observations
     * @return array{state: string, hits: int, hit_dates: int, hit_lineages: int, first_hit_on: string, last_hit_on: string, clean_after: int}|null
     */
    public static function state(array $observations, string $today, int $windowDays, int $minHitDates, int $minHitLineages, int $fadeMinClean, int $fadeMinCleanDates): ?array
    {
        $from = self::shift($today, -($windowDays - 1));
        $window = array_values(array_filter(
            $observations,
            fn (array $row): bool => strcmp((string) $row['local_date'], $from) >= 0 && strcmp((string) $row['local_date'], $today) <= 0,
        ));
        usort($window, fn (array $a, array $b): int => self::order($a, $b));

        $hits = array_values(array_filter($window, fn (array $row): bool => $row['outcome'] === 'hit'));

        if ($hits === []) {
            return null;
        }

        $hitDates = array_unique(array_map(fn (array $row): string => (string) $row['local_date'], $hits));
        $hitLineages = array_unique(array_map(fn (array $row): string => (string) $row['lineage'], $hits));
        $pattern = count($hitDates) >= $minHitDates && count($hitLineages) >= $minHitLineages;
        $last = $hits[count($hits) - 1];
        $clean = array_values(array_filter(
            $window,
            fn (array $row): bool => $row['outcome'] === 'clean' && self::order($row, $last) > 0,
        ));
        $cleanDates = array_unique(array_map(fn (array $row): string => (string) $row['local_date'], $clean));
        $fading = $pattern && count($clean) >= $fadeMinClean && count($cleanDates) >= $fadeMinCleanDates;
        sort($hitDates, SORT_STRING);

        return [
            'state' => $fading ? 'fading' : ($pattern ? 'recurring' : 'seen'),
            'hits' => count($hits),
            'hit_dates' => count($hitDates),
            'hit_lineages' => count($hitLineages),
            'first_hit_on' => (string) $hitDates[0],
            'last_hit_on' => (string) $hitDates[count($hitDates) - 1],
            'clean_after' => count($clean),
        ];
    }

    /**
     * Groups rows by `learning_misconception_id` and folds each group; a
     * misconception without a hit in the window is left out.
     *
     * @param  list<array{learning_misconception_id: string, id: string, outcome: string, local_date: string, lineage: string, at: string}>  $rows
     * @return array<string, array{state: string, hits: int, hit_dates: int, hit_lineages: int, first_hit_on: string, last_hit_on: string, clean_after: int}>
     */
    public static function statesByMisconception(array $rows, string $today, int $windowDays, int $minHitDates, int $minHitLineages, int $fadeMinClean, int $fadeMinCleanDates): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $groups[(string) $row['learning_misconception_id']][] = $row;
        }

        ksort($groups, SORT_STRING);
        $states = [];

        foreach ($groups as $misconceptionId => $observations) {
            $state = self::state($observations, $today, $windowDays, $minHitDates, $minHitLineages, $fadeMinClean, $fadeMinCleanDates);

            if ($state !== null) {
                $states[(string) $misconceptionId] = $state;
            }
        }

        return $states;
    }

    /**
     * @param  array{id: string, at: string}  $a
     * @param  array{id: string, at: string}  $b
     */
    private static function order(array $a, array $b): int
    {
        return strcmp((string) $a['at'], (string) $b['at']) ?: strcmp((string) $a['id'], (string) $b['id']);
    }

    /**
     * A `Y-m-d` date moved by whole days, computed on the calendar only.
     */
    private static function shift(string $date, int $days): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return gmdate('Y-m-d', (int) gmmktime(0, 0, 0, $month, $day + $days, $year));
    }
}
