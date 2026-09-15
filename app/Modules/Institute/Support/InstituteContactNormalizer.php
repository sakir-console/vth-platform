<?php

namespace App\Modules\Institute\Support;

use App\Support\Localization\BengaliDigits;

/**
 * Institute contact details. These are not sign-in identifiers: they are
 * never stored in user_identities, never used to find an account and never
 * verified in V1.
 *
 * Phone: a Bangladesh mobile or landline number written with the trunk
 * prefix 0 or the country code 880 (Bangla or Latin digits, common
 * separators allowed), stored as +880 followed by 8–10 national digits.
 * Numbers without a prefix are ambiguous and rejected.
 */
final class InstituteContactNormalizer
{
    public function phone(string $input): ?string
    {
        $compact = (string) preg_replace('/[\p{Z}\s\-().\/]/u', '', BengaliDigits::toLatin(trim($input)));

        if (preg_match('/^\+?\d+$/', $compact) !== 1) {
            return null;
        }

        $digits = ltrim($compact, '+');
        $national = match (true) {
            str_starts_with($digits, '880') => substr($digits, 3),
            str_starts_with($digits, '0') => substr($digits, 1),
            default => null,
        };

        if ($national === null || preg_match('/^[1-9]\d{7,9}$/', $national) !== 1) {
            return null;
        }

        return '+880'.$national;
    }

    public function email(string $input): ?string
    {
        $value = trim($input);

        if ($value === '' || strlen($value) > 254 || substr_count($value, '@') !== 1 || preg_match('/[\p{Z}\s\p{Cc}]/u', $value) === 1) {
            return null;
        }

        [$local, $domain] = explode('@', $value, 2);
        $asciiDomain = $domain === '' ? false : idn_to_ascii(mb_strtolower($domain), IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        if ($local === '' || $asciiDomain === false || ! str_contains($asciiDomain, '.')) {
            return null;
        }

        $normalized = $local.'@'.strtolower($asciiDomain);

        return filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false ? $normalized : null;
    }
}
