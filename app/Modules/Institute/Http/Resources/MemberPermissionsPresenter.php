<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAccess;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Access\InstitutePermissionMap;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\MembershipPermissionGrant;
use App\Modules\Institute\Support\PermissionGrantRevision;

/**
 * The delegable permissions of one membership for its institute's admins:
 * whether each is granted, whether its feature is enabled, whether it is
 * effective now, and the revision to pin the next change to.
 */
final class MemberPermissionsPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function forInstitute(InstituteMembership $membership, User $viewer, CurrentInstitute $context): array
    {
        $membership->loadMissing(['user', 'institute', 'roles.permissions']);
        $grants = MembershipPermissionGrant::query()->where('membership_id', $membership->id)->orderBy('id')->with(['permission', 'grantedBy'])->get();
        $active = $grants->whereNull('revoked_at')->keyBy(fn (MembershipPermissionGrant $grant) => $grant->permission->key);
        $enabled = app(InstituteFeatures::class)->enabled($membership->institute_id);
        $effective = app(InstituteAccess::class)->evaluate($membership, enabledFeatures: $enabled)->permissions;
        $self = $membership->user_id === $viewer->id;
        $eligible = ! $self && $membership->status === MembershipStatus::Active && $membership->roles->contains('key', RoleKey::Instructor->value);

        return [
            'membership' => InstitutePresenter::membership($membership),
            'self' => $self,
            'eligible' => $eligible,
            'can_manage' => $eligible && $context->can(PermissionKey::InstituteInstructorPermissionsManage),
            'revision' => PermissionGrantRevision::of($grants),
            'permissions' => array_map(function (PermissionKey $permission) use ($active, $enabled, $effective): array {
                $feature = InstitutePermissionMap::featureOf($permission);
                /** @var MembershipPermissionGrant|null $grant */
                $grant = $active->get($permission->value);

                return [
                    'key' => $permission->value,
                    'feature' => $feature?->value,
                    'feature_enabled' => $feature === null || in_array($feature, $enabled, true),
                    'granted' => $grant !== null,
                    'effective' => in_array($permission, $effective, true),
                    'granted_at' => $grant?->granted_at->toIso8601String(),
                    'granted_by' => $grant === null ? null : ['id' => $grant->grantedBy->id, 'display_name' => $grant->grantedBy->display_name],
                ];
            }, RoleKey::Instructor->delegable()),
        ];
    }
}
