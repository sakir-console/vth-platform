<?php

namespace App\Modules\IdentityAccess\Rules;

use App\Modules\IdentityAccess\Models\User;
use Illuminate\Validation\Rules\Password;

/**
 * Rules for setting a password: a minimum length with no composition rules
 * (passphrases welcome), bcrypt's 72-byte limit, a common-password check and
 * no reuse of the account's own identifiers.
 */
final class PasswordPolicy
{
    /**
     * @return list<mixed>
     */
    public static function rules(?User $user = null): array
    {
        return [
            'required',
            'string',
            Password::min((int) config('vth.auth.password_min_length')),
            new WithinByteLimit((int) config('vth.auth.password_max_bytes')),
            new NotCommonPassword,
            new NotUserIdentifier($user),
            'confirmed',
        ];
    }
}
