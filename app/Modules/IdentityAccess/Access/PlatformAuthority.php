<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Re-checks, inside a platform writer's transaction, that the acting user is
 * still active and still holds one of the required platform permissions.
 * The user row and the active platform role assignments are read with shared
 * locks, so a concurrent suspension or revocation cannot commit while the
 * write is in progress; a revocation committed earlier is seen. Token
 * abilities and the request's gate check are only a first filter; this is
 * the authority. It never uses the per-instance cache of PlatformAccess.
 *
 * Lock order: users → platform_role_assignments (ascending id). Call it
 * first in the transaction, after locking only `users` rows.
 */
final class PlatformAuthority
{
    public function recheck(User $actor, PermissionKey ...$anyOf): User
    {
        $user = User::query()->whereKey($actor->getKey())->sharedLock()->firstOrFail();

        if ($user->status !== AccountStatus::Active) {
            throw new RefusedRequest(ApiErrorCode::AccountSuspended, 403);
        }

        $roleIds = PlatformRoleAssignment::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderBy('id')
            ->sharedLock()
            ->pluck('role_id');

        if ($roleIds->isEmpty()) {
            throw new AuthorizationException;
        }

        $held = DB::table('role_permissions as rp')
            ->join('roles as r', 'r.id', '=', 'rp.role_id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('rp.role_id', $roleIds->all())
            ->where('r.scope', AccessScope::Platform->value)
            ->where('p.scope', AccessScope::Platform->value)
            ->distinct()
            ->pluck('p.key')
            ->all();

        foreach ($anyOf as $permission) {
            if ($permission->scope() === AccessScope::Platform && in_array($permission->value, $held, true)) {
                return $user;
            }
        }

        throw new AuthorizationException;
    }
}
