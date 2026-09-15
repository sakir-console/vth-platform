<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Account-scoped roles and permissions (Guardian), read from active account
 * role assignments. They never grant platform or institute access, and a
 * guardian permission never grants a child by itself.
 */
final class AccountRoleAccess
{
    /**
     * @return list<RoleKey>
     */
    public function roles(User $user): array
    {
        return DB::table('account_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.user_id', $user->id)
            ->whereNull('a.revoked_at')
            ->where('r.scope', AccessScope::Account->value)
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

        return DB::table('account_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('a.user_id', $user->id)
            ->whereNull('a.revoked_at')
            ->where('r.scope', AccessScope::Account->value)
            ->where('p.scope', AccessScope::Account->value)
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
        return $permission->scope() === AccessScope::Account
            && in_array($permission, $this->permissions($user), true);
    }
}
