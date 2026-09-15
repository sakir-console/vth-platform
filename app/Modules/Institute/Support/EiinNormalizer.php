<?php

namespace App\Modules\Institute\Support;

use App\Support\Localization\BengaliDigits;

/**
 * Normalises an EIIN (BANBEIS Educational Institute Identification Number)
 * for storage and comparison.
 *
 * This is a format check only: Bangla or Latin digits, with spaces or
 * hyphens removed, leading zeros kept, stored as a string. No fixed length
 * is enforced because no authoritative published format was confirmed, and
 * the platform never verifies an EIIN against official records in V1.
 */
final class EiinNormalizer
{
    public const MAX_DIGITS = 16;

    public function normalize(string $input): ?string
    {
        $value = (string) preg_replace('/[\p{Z}\s\-]/u', '', BengaliDigits::toLatin($input));

        return preg_match('/^\d{1,'.self::MAX_DIGITS.'}$/', $value) === 1 ? $value : null;
    }
}
