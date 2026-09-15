<?php

namespace App\Modules\IdentityAccess\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * bcrypt ignores everything after 72 bytes, so longer passwords are refused
 * rather than silently truncated. A Bangla character takes three bytes.
 */
final readonly class WithinByteLimit implements ValidationRule
{
    public function __construct(private int $maxBytes) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > $this->maxBytes) {
            $fail('auth.password_rules.too_long')->translate(['max' => $this->maxBytes]);
        }
    }
}
