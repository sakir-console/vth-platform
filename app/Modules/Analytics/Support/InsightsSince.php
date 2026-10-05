<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Learning\Support\LearnerClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Staff insights start when the feature starts (D-235, spec §5.7 Since):
 * the class insights (T1, T2) and the institute overview (O1) fold only
 * learner rows dated on or after the Asia/Dhaka date of `changed_at` of the
 * institute's enabled `class_insights` state (the latest switch-on), read
 * plainly once per request. Switching the feature off and on again moves the
 * date. Learning recorded before it, under D-165 ("no staff sees learner
 * data"), is never exposed retroactively. Without an enabled row (the
 * routes refuse before this is read) the day is today.
 */
final class InsightsSince
{
    public static function of(string $instituteId): string
    {
        $changedAt = DB::table('institute_feature_states')
            ->where('institute_id', $instituteId)
            ->where('feature_key', FeatureKey::ClassInsights->value)
            ->where('enabled', true)
            ->value('changed_at');

        if ($changedAt === null) {
            return LearnerClock::today();
        }

        return LearnerClock::dateOf(CarbonImmutable::parse((string) $changedAt, 'UTC'), (string) config('vth.learning.timezone'));
    }

    /**
     * The later of two `Y-m-d` dates: a window's own start and `since`.
     */
    public static function later(string $start, string $since): string
    {
        return strcmp($start, $since) >= 0 ? $start : $since;
    }

    /**
     * A `Y-m-d` date moved by whole days, on the calendar only.
     */
    public static function shift(string $date, int $days): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return gmdate('Y-m-d', (int) gmmktime(0, 0, 0, $month, $day + $days, $year));
    }

    /**
     * The UTC instant (microseconds) at which an Asia/Dhaka date starts, to
     * bound rows that carry an instant only (confusions).
     */
    public static function startOf(string $date): string
    {
        return LearnerClock::stamp(CarbonImmutable::parse($date.' 00:00:00', (string) config('vth.learning.timezone'))->utc());
    }
}
