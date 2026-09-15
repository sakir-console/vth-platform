<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use Illuminate\Support\Facades\Hash;

/**
 * The only place a sign-in password is checked.
 *
 * When the identifier is unknown or the account has no password, the
 * password is still checked against a dummy hash so response timing does
 * not reveal which case occurred.
 */
final class CredentialVerifier
{
    private static ?string $dummyHash = null;

    public function findUser(NormalizedIdentifier $identifier): ?User
    {
        return UserIdentity::query()
            ->where('type', $identifier->type)
            ->where('identifier', $identifier->value)
            ->with('user')
            ->first()
            ?->user;
    }

    /**
     * @return array{0: User|null, 1: bool} the matched account (if any) and whether the password is correct
     */
    public function check(NormalizedIdentifier $identifier, #[\SensitiveParameter] string $password): array
    {
        $user = $this->findUser($identifier);
        $hash = $user?->password;

        if ($hash === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('vth-dummy-password-for-timing'));

            return [$user, false];
        }

        if (! Hash::check($password, $hash)) {
            return [$user, false];
        }

        if (Hash::needsRehash($hash)) {
            $user->forceFill(['password' => $password])->save();
        }

        return [$user, true];
    }
}
