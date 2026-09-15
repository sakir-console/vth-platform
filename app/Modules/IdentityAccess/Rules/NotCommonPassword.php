<?php

namespace App\Modules\IdentityAccess\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rejects passwords that attackers try first: a local list of very common
 * passwords, one repeated character and simple digit or letter runs. No
 * external service is called.
 */
final class NotCommonPassword implements ValidationRule
{
    /** @var list<string> */
    private const COMMON = [
        'password', 'password1', 'password123', 'passw0rd', 'p@ssw0rd', 'qwerty', 'qwerty123', 'qwertyuiop',
        'asdfghjkl', 'zxcvbnm', 'iloveyou', 'welcome', 'welcome1', 'letmein', 'admin123', 'abc12345',
        'abcd1234', 'aa123456', 'monkey123', 'football', 'baseball', 'dragon123', 'sunshine', 'princess',
        'bangladesh', 'bangladesh1', 'dhaka123', 'bangla123', 'allah786', 'bismillah', 'student123',
        'teacher123', 'school123', 'vth12345', 'changeme', 'default1', 'test1234', 'guest123',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $normalized = mb_strtolower(trim($value));

        if (in_array($normalized, self::COMMON, true)
            || preg_match('/^(.)\1+$/u', $normalized) === 1
            || self::isSimpleRun($normalized)) {
            $fail('auth.password_rules.too_common')->translate();
        }
    }

    private static function isSimpleRun(string $value): bool
    {
        foreach (['01234567890123456789', '98765432109876543210', 'abcdefghijklmnopqrstuvwxyz'] as $sequence) {
            if (strlen($value) >= 4 && str_contains($sequence, $value)) {
                return true;
            }
        }

        return false;
    }
}
