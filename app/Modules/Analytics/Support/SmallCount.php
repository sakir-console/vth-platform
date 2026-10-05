<?php

namespace App\Modules\Analytics\Support;

/**
 * Small-count suppression for Institute Admin aggregates (spec §5.7,
 * D-214), pure. `$group` is the number of active enrolments a count is
 * drawn from and `$min` the threshold (`vth.analytics.min_group_size`).
 * A count is hidden when it names 1 to min − 1 children, or when its
 * complement does (the rest of the group would be singled out); 0 and the
 * whole group stay exact.
 */
final class SmallCount
{
    /**
     * @return array{value: int|null, suppressed: bool}
     */
    public static function band(int $n, int $group, int $min): array
    {
        $rest = $group - $n;

        if (($n >= 1 && $n < $min) || ($rest >= 1 && $rest < $min)) {
            return ['value' => null, 'suppressed' => true];
        }

        return ['value' => $n, 'suppressed' => false];
    }

    /**
     * Whether an entry of a "who struggles" list may be shown: at least
     * `$min` children on it and at least `$min` not on it.
     */
    public static function listable(int $n, int $group, int $min): bool
    {
        return $n >= $min && $group - $n >= $min;
    }
}
