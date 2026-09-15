<?php

namespace App\Modules\IdentityAccess\Identity;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Enums\LoginMode;
use Normalizer;

/**
 * The single source of truth for turning user input into stored identifiers.
 *
 * - Phone: Bangla or Latin digits, optional +880/880/0 prefix and common
 *   separators; canonical form is E.164 (+8801XXXXXXXXX).
 * - Email: trimmed, one "@", no whitespace or control characters, whole
 *   address lowercased (providers treat local parts case-insensitively; this
 *   keeps lookup deterministic) and the domain converted to ASCII.
 * - Username: NFKC, lowercase ASCII letters, digits and single . _ - between
 *   them, 4–32 characters, starting with a letter, not reserved.
 */
final class IdentifierNormalizer
{
    private const BENGALI_DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /** @var list<string> */
    public const RESERVED_USERNAMES = [
        'admin', 'administrator', 'root', 'system', 'support', 'staff', 'api', 'vth',
        'help', 'login', 'logout', 'account', 'me', 'null', 'undefined', 'guardian', 'student',
        'instructor', 'teacher', 'institute', 'global', 'superuser', 'moderator', 'security',
    ];

    public function parse(string $input, ?LoginMode $mode = null): NormalizedIdentifier
    {
        return match ($mode) {
            LoginMode::Phone => $this->phone($input),
            LoginMode::Username => $this->username($input),
            LoginMode::PhoneOrEmail => str_contains($input, '@') ? $this->email($input) : $this->phone($input),
            null => $this->guess($input),
        };
    }

    public function phone(string $input): NormalizedIdentifier
    {
        $compact = (string) preg_replace('/[\p{Z}\s\-().]/u', '', strtr(self::trim($input), self::BENGALI_DIGITS));

        if (preg_match('/^\+?\d+$/', $compact) !== 1) {
            throw new InvalidIdentifier(IdentityType::Phone);
        }

        $digits = ltrim($compact, '+');
        $national = match (true) {
            str_starts_with($digits, '880') => substr($digits, 3),
            str_starts_with($digits, '0') => substr($digits, 1),
            default => $digits,
        };

        if (preg_match('/^1[3-9]\d{8}$/', $national) !== 1) {
            throw new InvalidIdentifier(IdentityType::Phone);
        }

        return new NormalizedIdentifier(IdentityType::Phone, '+880'.$national);
    }

    public function email(string $input): NormalizedIdentifier
    {
        $value = self::trim($input);

        if ($value === '' || strlen($value) > 254 || preg_match('/[\p{Z}\s\p{Cc}]/u', $value) === 1 || substr_count($value, '@') !== 1) {
            throw new InvalidIdentifier(IdentityType::Email);
        }

        [$local, $domain] = explode('@', $value, 2);
        $asciiDomain = $domain === '' ? false : idn_to_ascii(mb_strtolower($domain), IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        if ($local === '' || $asciiDomain === false || preg_match('/^[\x21-\x7E]+$/', $local) !== 1) {
            throw new InvalidIdentifier(IdentityType::Email);
        }

        $normalized = strtolower($local).'@'.strtolower($asciiDomain);

        if (filter_var($normalized, FILTER_VALIDATE_EMAIL) === false || ! str_contains($asciiDomain, '.')) {
            throw new InvalidIdentifier(IdentityType::Email);
        }

        return new NormalizedIdentifier(IdentityType::Email, $normalized);
    }

    public function username(string $input): NormalizedIdentifier
    {
        $value = Normalizer::normalize(self::trim($input), Normalizer::FORM_KC);

        if (! is_string($value) || preg_match('/^[A-Za-z0-9._-]+$/', $value) !== 1) {
            throw new InvalidIdentifier(IdentityType::Username);
        }

        $value = strtolower($value);
        $length = strlen($value);

        if ($length < 4 || $length > 32
            || preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/', $value) !== 1
            || in_array($value, self::RESERVED_USERNAMES, true)) {
            throw new InvalidIdentifier(IdentityType::Username);
        }

        return new NormalizedIdentifier(IdentityType::Username, $value);
    }

    private function guess(string $input): NormalizedIdentifier
    {
        if (str_contains($input, '@')) {
            return $this->email($input);
        }

        try {
            return $this->phone($input);
        } catch (InvalidIdentifier) {
            try {
                return $this->username($input);
            } catch (InvalidIdentifier) {
                throw new InvalidIdentifier(null);
            }
        }
    }

    private static function trim(string $input): string
    {
        return (string) preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $input);
    }
}
