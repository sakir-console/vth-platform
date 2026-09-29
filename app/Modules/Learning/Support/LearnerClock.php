<?php

namespace App\Modules\Learning\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Learner time (D-170, spec §3.0 and §6). The pure rules (dateOf, stamp,
 * after) are split from the two thin wrappers over Laravel's clock (now,
 * today), so travelTo moves every learner time. Inside a learner
 * transaction every date is dateOf($now, …) of that transaction's one
 * instant, never today(), which would read the clock again.
 */
final class LearnerClock
{
    /**
     * The local date (Y-m-d) of an instant in the given timezone. Pure.
     */
    public static function dateOf(CarbonInterface $instant, string $timezone): string
    {
        return CarbonImmutable::instance($instant)->setTimezone($timezone)->format('Y-m-d');
    }

    /**
     * The instant as bound to a timestamp(6) column, keeping microseconds
     * (the query builder's default format drops them). Pure.
     */
    public static function stamp(CarbonInterface $instant): string
    {
        return $instant->format('Y-m-d H:i:s.u');
    }

    /**
     * Laravel's clock, so travelTo applies.
     */
    public static function now(): CarbonImmutable
    {
        return now()->toImmutable();
    }

    /**
     * max(now, previous + 1 µs): a student's learner instants strictly
     * increase in commit order, also under a frozen test clock or a clock
     * that steps back. Pure.
     */
    public static function after(CarbonInterface $now, ?CarbonInterface $previous): CarbonImmutable
    {
        $now = CarbonImmutable::instance($now);

        if ($previous === null || $now->greaterThan($previous)) {
            return $now;
        }

        return CarbonImmutable::instance($previous)->addMicrosecond();
    }

    /**
     * Today's learning date, for reads (GET presenters) only.
     */
    public static function today(): string
    {
        return self::dateOf(self::now(), (string) config('vth.learning.timezone'));
    }
}
