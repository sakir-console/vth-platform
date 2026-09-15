<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Re-checks, inside a writer's transaction, that the acting user still holds
 * a usable membership of the institute with the required effective
 * permission. The institute row, its feature settings, the membership and
 * its grants are read with shared locks, so a concurrent suspension, role,
 * grant or feature change cannot commit while the write is in progress.
 * Token abilities are only a ceiling; this is the authority.
 *
 * Lock order: institutes → institute_feature_states → institute_memberships
 * → membership_permission_grants. Call after locking users, the institute
 * and the records being changed, and before locking other memberships.
 */
final class InstituteAuthority
{
    public function __construct(
        private readonly InstituteAccess $access,
        private readonly InstituteFeatures $features,
    ) {}

    public function recheck(User $actor, string $instituteId, PermissionKey $permission): InstituteMembership
    {
        Institute::query()->whereKey($instituteId)->sharedLock()->first();
        $enabled = $this->features->enabled($instituteId, lock: true);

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

        $access = $this->access->evaluate($membership, lock: true, enabledFeatures: $enabled);

        if (in_array($permission, $access->permissions, true)) {
            return $membership;
        }

        if (in_array($permission, $access->paused, true)) {
            throw InstitutePermissionMap::featureDisabled($permission);
        }

        throw new AuthorizationException;
    }
}
