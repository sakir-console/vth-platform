<?php

namespace App\Modules\Curriculum\Support;

use App\Support\Localization\BengaliDigits;
use App\Support\Text\PlainText;

/**
 * Normalises a textbook exercise label ("৩", "অনুশীলনী ৩", "2 (ক)") before it is
 * validated and stored (spec §5.7): plain-text cleaning, Bengali digits as
 * ASCII, runs of whitespace as one space. The result may contain letters and
 * combining marks of any script (Bangla vowel signs and virama are marks),
 * digits, spaces and . - ( ) /, and is at most 24 characters long.
 */
final class ExerciseLabel
{
    public const MAX_LENGTH = 24;

    private const PATTERN = '/^[\p{L}\p{M}\p{N} .\-()\/]+$/u';

    /**
     * The normalised label, or null when it is empty or not allowed.
     */
    public static function normalize(string $label): ?string
    {
        $clean = BengaliDigits::toLatin(PlainText::clean($label));
        $clean = trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $clean));

        if ($clean === '' || mb_strlen($clean) > self::MAX_LENGTH || preg_match(self::PATTERN, $clean) !== 1) {
            return null;
        }

        return $clean;
    }
}
