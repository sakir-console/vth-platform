<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Platform-scoped roles and permissions of an account, read from active
 * platform role assignments. There is no blanket bypass: a Global Admin can
 * do exactly what its permissions allow, and nothing in any institute
 * without a membership.
 *
 * Results are cached on this instance only; the container creates a new
 * instance per resolution, so revocations apply to the next request.
 */
final class PlatformAccess
{
    /** @var array<string, list<RoleKey>> */
    private array $roles = [];

    /** @var array<string, list<PermissionKey>> */
    private array $permissions = [];

    /**
     * @return list<RoleKey>
     */
    public function roles(User $user): array
    {
        return $this->roles[$user->id] ??= DB::table('platform_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.user_id', $user->id)
            ->whereNull('a.revoked_at')
            ->where('r.scope', AccessScope::Platform->value)
            ->orderBy('r.key')
            ->pluck('r.key')
            ->map(fn (string $key) => RoleKey::tryFrom($key))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<PermissionKey>
     */
    public function permissions(User $user): array
    {
        if (! $user->status->canAuthenticate()) {
            return [];
        }

        return $this->permissions[$user->id] ??= DB::table('platform_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('a.user_id', $user->id)
            ->whereNull('a.revoked_at')
            ->where('r.scope', AccessScope::Platform->value)
            ->where('p.scope', AccessScope::Platform->value)
            ->distinct()
            ->orderBy('p.key')
            ->pluck('p.key')
            ->map(fn (string $key) => PermissionKey::tryFrom($key))
            ->filter()
            ->values()
            ->all();
    }

    public function has(User $user, PermissionKey $permission): bool
    {
        return $permission->scope() === AccessScope::Platform
            && in_array($permission, $this->permissions($user), true);
    }
}
