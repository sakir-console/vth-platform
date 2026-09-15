<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;

/**
 * Creates an active account that signs in with a password the person chose
 * themselves. Identifiers are stored unverified: V1 has no ownership
 * verification. Must run inside the caller's transaction; a duplicate
 * identifier raises a unique-constraint violation and nothing is attached to
 * an existing account.
 */
final class CreatePasswordAccount
{
    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     */
    public function handle(string $displayName, array $identifiers, #[\SensitiveParameter] string $password, string $locale): User
    {
        $user = new User;
        $user->forceFill([
            'display_name' => $displayName,
            'password' => $password,
            'locale' => $locale,
            'status' => AccountStatus::Active,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        foreach ($identifiers as $identifier) {
            $user->identities()->create([
                'type' => $identifier->type,
                'identifier' => $identifier->value,
                'is_primary' => true,
                'verified_at' => null,
            ]);
        }

        return $user;
    }
}
