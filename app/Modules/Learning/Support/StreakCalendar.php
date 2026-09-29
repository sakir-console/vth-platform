<?php

namespace App\Modules\Learning\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Study-day streaks (D-195, spec §6.14), pure. A study day is a local
 * (Asia/Dhaka) date with at least one answer or one completed run. The
 * current streak counts the study days in the unbroken run of dates ending
 * today (or yesterday, when today has no study yet); a rest weekday (ISO
 * 1–7, vth.learning.streak_rest_weekdays) without study neither breaks nor
 * extends it. Dates are Y-m-d strings.
 */
final class StreakCalendar
{
    /**
     * @param  iterable<string>  $studyDates
     * @param  list<int>  $restWeekdays
     */
    public static function current(iterable $studyDates, string $today, array $restWeekdays): int
    {
        $studied = self::set($studyDates);

        if ($studied === []) {
            return 0;
        }

        $earliest = min(array_keys($studied));
        $date = isset($studied[$today]) ? $today : self::shift($today, -1);
        $count = 0;

        while ($date >= $earliest) {
            if (isset($studied[$date])) {
                $count++;
            } elseif (! self::isRest($date, $restWeekdays)) {
                break;
            }

            $date = self::shift($date, -1);
        }

        return $count;
    }

    /**
     * The largest streak over the whole history, by the same rule.
     *
     * @param  iterable<string>  $studyDates
     * @param  list<int>  $restWeekdays
     */
    public static function best(iterable $studyDates, array $restWeekdays): int
    {
        $studied = self::set($studyDates);

        if ($studied === []) {
            return 0;
        }

        $dates = array_keys($studied);
        sort($dates);
        $best = 0;
        $count = 0;
        $date = $dates[0];
        $last = $dates[count($dates) - 1];

        while ($date <= $last) {
            if (isset($studied[$date])) {
                $count++;
                $best = max($best, $count);
            } elseif (! self::isRest($date, $restWeekdays)) {
                $count = 0;
            }

            $date = self::shift($date, 1);
        }

        return $best;
    }

    /**
     * The seven dates ending today, oldest first; `rest` marks a rest
     * weekday without study.
     *
     * @param  iterable<string>  $studyDates
     * @param  list<int>  $restWeekdays
     * @return list<array{date: string, studied: bool, rest: bool}>
     */
    public static function week(iterable $studyDates, string $today, array $restWeekdays): array
    {
        $studied = self::set($studyDates);
        $days = [];

        for ($offset = -6; $offset <= 0; $offset++) {
            $date = self::shift($today, $offset);
            $isStudied = isset($studied[$date]);
            $days[] = ['date' => $date, 'studied' => $isStudied, 'rest' => ! $isStudied && self::isRest($date, $restWeekdays)];
        }

        return $days;
    }

    /**
     * @param  list<int>  $restWeekdays
     */
    public static function isRest(string $date, array $restWeekdays): bool
    {
        return in_array((int) self::day($date)->format('N'), array_map('intval', $restWeekdays), true);
    }

    /**
     * @param  iterable<string>  $studyDates
     * @return array<string, true>
     */
    private static function set(iterable $studyDates): array
    {
        $set = [];

        foreach ($studyDates as $date) {
            $set[substr((string) $date, 0, 10)] = true;
        }

        return $set;
    }

    private static function shift(string $date, int $days): string
    {
        return self::day($date)->modify(($days >= 0 ? '+' : '').$days.' day')->format('Y-m-d');
    }

    private static function day(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' 00:00:00', new DateTimeZone('UTC'));
    }
}
