<?php

namespace App\Modules\Learning\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Parses and presents stored learner instants (timestamp(6) columns read as
 * `Y-m-d H:i:s.u` strings) the same way everywhere.
 */
final class LearnerTime
{
    public static function instant(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        $value = (string) $value;

        return str_contains($value, '.')
            ? CarbonImmutable::createFromFormat('Y-m-d H:i:s.u', str_pad($value, 26, '0')) ?: CarbonImmutable::parse($value)
            : CarbonImmutable::parse($value);
    }

    /**
     * An ISO-8601 string, as every other API instant.
     */
    public static function iso(mixed $value): ?string
    {
        return self::instant($value)?->toIso8601String();
    }
}
