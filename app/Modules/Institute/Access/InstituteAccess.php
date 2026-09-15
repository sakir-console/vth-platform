<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Database\Eloquent\Collection;

/**
 * Institute memberships of an account and the permissions they grant.
 *
 * A membership is usable only while the user's account, the membership and
 * the institute are all active; this is evaluated on every request.
 */
final class InstituteAccess
{
    /**
     * Memberships of institutes that are not soft-deleted.
     *
     * @return Collection<int, InstituteMembership>
     */
    public function memberships(User $user): Collection
    {
        return InstituteMembership::query()
            ->where('user_id', $user->id)
            ->whereHas('institute')
            ->with(['institute', 'roles.permissions'])
            ->orderBy('activated_at')
            ->orderBy('id')
            ->get();
    }

    public function membership(User $user, string $instituteId): ?InstituteMembership
    {
        return InstituteMembership::query()
            ->where('user_id', $user->id)
            ->where('institute_id', $instituteId)
            ->whereHas('institute')
            ->with(['institute', 'roles.permissions'])
            ->first();
    }

    public function isUsable(User $user, InstituteMembership $membership): bool
    {
        return $user->status->canAuthenticate()
            && $membership->status === MembershipStatus::Active
            && $membership->institute->status === InstituteStatus::Active;
    }

    /**
     * The baseline permissions of the membership's institute-scoped roles.
     * Later phases narrow this set by institute feature limits and delegated
     * grants; they never widen it.
     *
     * @return list<PermissionKey>
     */
    public function permissions(InstituteMembership $membership): array
    {
        $keys = [];

        foreach ($membership->roles as $role) {
            if ($role->scope !== AccessScope::Institute) {
                continue;
            }

            foreach ($role->permissions as $permission) {
                if ($permission->scope === AccessScope::Institute) {
                    $keys[$permission->key] = true;
                }
            }
        }

        ksort($keys);

        return array_values(array_filter(array_map(fn (string $key) => PermissionKey::tryFrom($key), array_keys($keys))));
    }
}
