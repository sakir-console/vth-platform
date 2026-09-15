<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\Permission;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteAccess;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Access\InstitutePermissionMap;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\MembershipPermissionGrant;
use App\Modules\Institute\Support\PermissionGrantRevision;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An Institute Admin grants or revokes delegable permissions of one active
 * Instructor membership.
 *
 * Request semantics: `changes` lists only the permissions to change
 * (key => granted). Permissions not listed are left exactly as they are — in
 * particular saved grants whose feature is currently disabled are never
 * revoked implicitly. Granting needs the permission's feature to be enabled
 * and the permission in the granter's own effective set; revoking is always
 * allowed. The write is pinned to the grant revision (PermissionGrantRevision),
 * compared while the target membership row is locked.
 *
 * Lock order: institutes → institute_feature_states → institute_memberships
 * (ascending id) → membership_permission_grants.
 */
final class UpdateMemberPermissions
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly InstituteAuthority $authority,
        private readonly InstituteAccess $access,
        private readonly InstituteFeatures $features,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array<string, bool>  $changes
     */
    public function handle(User $admin, string $instituteId, string $membershipId, string $revision, array $changes): InstituteMembership
    {
        $target = InstituteMembership::query()->where('institute_id', $instituteId)->find($membershipId) ?? throw new NotFoundHttpException;

        if ($target->user_id === $admin->id) {
            throw new RefusedRequest(ApiErrorCode::PermissionGrantSelfForbidden, 403);
        }

        try {
            return $this->transaction->run(function () use ($admin, $instituteId, $target, $revision, $changes): InstituteMembership {
                Institute::query()->whereKey($instituteId)->sharedLock()->firstOrFail();
                $enabled = $this->features->enabled($instituteId, lock: true);

                $ids = InstituteMembership::query()
                    ->where('institute_id', $instituteId)
                    ->where(fn ($query) => $query->whereKey($target->id)->orWhere('user_id', $admin->id))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id');

                if (! $ids->contains($target->id)) {
                    throw new NotFoundHttpException;
                }

                $actorMembership = $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteInstructorPermissionsManage);
                $target = $target->refresh()->load(['institute', 'roles.permissions']);

                if ($target->status !== MembershipStatus::Active || ! $target->roles->contains('key', RoleKey::Instructor->value)) {
                    throw new RefusedRequest(ApiErrorCode::PermissionGrantTargetIneligible, 422);
                }

                $grants = MembershipPermissionGrant::query()->where('membership_id', $target->id)->orderBy('id')->lockForUpdate()->with('permission')->get();
                $current = PermissionGrantRevision::of($grants);

                if (! hash_equals($current, $revision)) {
                    throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['revision' => $current]);
                }

                $granter = $this->access->evaluate($actorMembership, lock: true, enabledFeatures: $enabled);
                $active = $grants->whereNull('revoked_at')->keyBy(fn (MembershipPermissionGrant $grant) => $grant->permission->key);

                foreach ($changes as $key => $granted) {
                    $permission = PermissionKey::tryFrom($key);

                    if ($permission === null || ! in_array($permission, RoleKey::Instructor->delegable(), true)) {
                        throw new RefusedRequest(ApiErrorCode::PermissionGrantNotDelegable, 422, ['permission' => $key]);
                    }

                    /** @var MembershipPermissionGrant|null $existing */
                    $existing = $active->get($key);

                    if ($granted && $existing === null) {
                        $this->grant($admin, $target, $permission, $enabled, $granter->permissions);
                    } elseif (! $granted && $existing !== null) {
                        $existing->forceFill(['revoked_at' => now(), 'revoked_by_user_id' => $admin->id])->save();
                        $this->audit->record('membership_permission.revoked', $admin, 'institute_membership', $target->id, ['permission' => $key, 'grant_id' => $existing->id], $instituteId);
                    }
                }

                return $target;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }

    /**
     * @param  list<FeatureKey>  $enabled
     * @param  list<PermissionKey>  $granterPermissions
     */
    private function grant(User $admin, InstituteMembership $target, PermissionKey $permission, array $enabled, array $granterPermissions): void
    {
        $feature = InstitutePermissionMap::featureOf($permission);

        if ($feature !== null && ! in_array($feature, $enabled, true)) {
            throw InstitutePermissionMap::featureDisabled($permission, 422);
        }

        if (! in_array($permission, $granterPermissions, true)) {
            throw new AuthorizationException;
        }

        $grant = new MembershipPermissionGrant;
        $grant->forceFill([
            'membership_id' => $target->id,
            'permission_id' => Permission::query()->where('key', $permission->value)->value('id'),
            'granted_by_user_id' => $admin->id,
            'granted_at' => now(),
        ])->save();

        $this->audit->record('membership_permission.granted', $admin, 'institute_membership', $target->id, ['permission' => $permission->value, 'grant_id' => $grant->id], $target->institute_id);
    }
}
