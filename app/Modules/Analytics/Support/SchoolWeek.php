<?php

namespace App\Modules\Analytics\Support;

/**
 * The school weeks of the guardian weekly summary (spec §5.7 G1, D-219),
 * pure: dates are Asia/Dhaka `Y-m-d` strings computed on the calendar
 * only. Week 0 starts on the latest `$weekStartIso` weekday (ISO 1 =
 * Monday … 7 = Sunday; 6 = Saturday) on or before today; each week is
 * seven days, newest first.
 */
final class SchoolWeek
{
    /**
     * @return list<array{start: string, end: string}>
     */
    public static function weeks(string $today, int $weekStartIso, int $count): array
    {
        $weekday = (int) gmdate('N', self::timestamp($today));
        $back = ($weekday - $weekStartIso + 7) % 7;
        $start = self::shift($today, -$back);
        $weeks = [];

        for ($index = 0; $index < $count; $index++) {
            $weekStart = self::shift($start, -7 * $index);
            $weeks[] = ['start' => $weekStart, 'end' => self::shift($weekStart, 6)];
        }

        return $weeks;
    }

    private static function shift(string $date, int $days): string
    {
        return gmdate('Y-m-d', self::timestamp($date) + $days * 86400);
    }

    private static function timestamp(string $date): int
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return (int) gmmktime(0, 0, 0, $month, $day, $year);
    }
}
