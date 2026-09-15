<?php

namespace App\Modules\IdentityAccess\Rules;

use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A password may not simply repeat the account's phone number, email address
 * (or its local part) or username.
 */
final readonly class NotUserIdentifier implements ValidationRule
{
    public function __construct(private ?User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->user === null || ! is_string($value)) {
            return;
        }

        $candidate = mb_strtolower((string) preg_replace('/\s+/u', '', $value));

        foreach ($this->user->loadMissing('identities')->identities as $identity) {
            if (in_array($candidate, self::variants($identity), true)) {
                $fail('auth.password_rules.matches_identifier')->translate();

                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function variants(UserIdentity $identity): array
    {
        return match ($identity->type) {
            IdentityType::Phone => [$identity->identifier, ltrim($identity->identifier, '+'), '0'.substr($identity->identifier, 4), substr($identity->identifier, 4)],
            IdentityType::Email => [$identity->identifier, strstr($identity->identifier, '@', true) ?: $identity->identifier],
            IdentityType::Username => [$identity->identifier],
        };
    }
}
