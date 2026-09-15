<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Re-checks, inside a writer's transaction, that the acting user still holds
 * a usable membership of the institute with the required permission. The
 * membership row is read with a shared lock, so a concurrent suspension or
 * role change cannot commit while the write is in progress. Token abilities
 * are only a ceiling; this is the authority.
 *
 * Lock order: call after locking users, institutes and instructor
 * applications, and before locking other memberships.
 */
final class InstituteAuthority
{
    public function __construct(private readonly InstituteAccess $access) {}

    public function recheck(User $actor, string $instituteId, PermissionKey $permission): InstituteMembership
    {
        $membership = InstituteMembership::query()
            ->where('user_id', $actor->id)
            ->where('institute_id', $instituteId)
            ->whereHas('institute')
            ->sharedLock()
            ->first();

        if ($membership === null) {
            throw new NotFoundHttpException;
        }

        $membership->load(['institute', 'roles.permissions']);
        $current = User::query()->whereKey($actor->id)->firstOrFail();

        if (! $this->access->isUsable($current, $membership)) {
            throw new RefusedRequest(ApiErrorCode::MembershipInactive, 403);
        }

        if (! in_array($permission, $this->access->permissions($membership), true)) {
            throw new AuthorizationException;
        }

        return $membership;
    }
}
