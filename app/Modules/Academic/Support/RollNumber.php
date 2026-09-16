<?php

namespace App\Modules\Academic\Support;

/**
 * Roll numbers are strings, so leading zeros are kept ("007" and "7" differ).
 * Normalisation trims, removes inner spaces, turns Bangla digits into ASCII
 * digits and upper-cases English letters; an empty value means no roll.
 */
final class RollNumber
{
    public const PATTERN = '/^[0-9A-Z][0-9A-Z-]{0,15}$/';

    private const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public static function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $roll = str_replace(self::BANGLA_DIGITS, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], (string) $value);
        $roll = strtoupper((string) preg_replace('/\s+/u', '', $roll));

        return $roll === '' ? null : $roll;
    }

    public static function isValid(?string $normalized): bool
    {
        return $normalized === null || preg_match(self::PATTERN, $normalized) === 1;
    }
}
