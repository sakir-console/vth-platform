<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\Permission;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\MembershipPermissionGrant;
use Illuminate\Database\Eloquent\Collection;

/**
 * Institute memberships of an account and the permissions they grant.
 *
 * A membership is usable only while the user's account, the membership and
 * the institute are all active; this is evaluated on every request, as are
 * role defaults, delegated grants and the institute's enabled features
 * (EffectivePermissions).
 */
final class InstituteAccess
{
    public function __construct(private readonly InstituteFeatures $features) {}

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
     * Effective and paused permissions of the membership. Inside a writer's
     * transaction pass `lock` (and the institute's enabled features read
     * under lock) so concurrent grant or feature changes are seen.
     *
     * @param  list<FeatureKey>|null  $enabledFeatures
     */
    public function evaluate(InstituteMembership $membership, bool $lock = false, ?array $enabledFeatures = null): EffectiveAccess
    {
        $roles = [];

        foreach ($membership->roles as $role) {
            /** @var Role $role */
            $key = RoleKey::tryFrom($role->key);

            if ($key !== null) {
                $roles[] = ['role' => $key, 'defaults' => $this->keys($role->permissions->all())];
            }
        }

        $grants = MembershipPermissionGrant::query()
            ->where('membership_id', $membership->id)
            ->whereNull('revoked_at')
            ->when($lock, fn ($query) => $query->sharedLock())
            ->with('permission')
            ->get()
            ->map(fn (MembershipPermissionGrant $grant) => $grant->permission)
            ->all();

        return EffectivePermissions::compute(
            $roles,
            $this->keys($grants),
            $enabledFeatures ?? $this->features->enabled($membership->institute_id, $lock),
        );
    }

    /**
     * @return list<PermissionKey>
     */
    public function permissions(InstituteMembership $membership): array
    {
        return $this->evaluate($membership)->permissions;
    }

    /**
     * @param  array<int, Permission>  $permissions
     * @return list<PermissionKey>
     */
    private function keys(array $permissions): array
    {
        return array_values(array_filter(array_map(fn (Permission $permission) => PermissionKey::tryFrom($permission->key), $permissions)));
    }
}
