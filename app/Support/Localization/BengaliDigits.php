<?php

namespace App\Support\Localization;

/**
 * Converts Bengali digits typed by users into Latin digits.
 */
final class BengaliDigits
{
    private const MAP = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    public static function toLatin(string $value): string
    {
        return strtr($value, self::MAP);
    }
}
