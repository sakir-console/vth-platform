<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;

/**
 * Which institute permissions are exempt from feature gating (core) and
 * which feature every other permission belongs to. Core is an exemption,
 * never a grant: a permission still needs a role default or a delegated
 * grant. A permission that is neither core nor in a feature is never
 * effective (fail closed).
 */
final class InstitutePermissionMap
{
    /** @var list<PermissionKey> */
    public const CORE = [
        PermissionKey::InstituteProfileView,
        PermissionKey::InstituteMembershipsView,
        PermissionKey::InstituteApplicationHistoryView,
        PermissionKey::InstituteSetupComplete,
        PermissionKey::InstituteInstructorWorkspaceView,
        PermissionKey::InstituteStudentWorkspaceView,
        PermissionKey::InstituteInstructorPermissionsView,
        PermissionKey::InstituteInstructorPermissionsManage,
    ];

    public static function isCore(PermissionKey $permission): bool
    {
        return in_array($permission, self::CORE, true);
    }

    /**
     * The feature a permission belongs to; null for core and unmapped permissions.
     */
    public static function featureOf(PermissionKey $permission): ?FeatureKey
    {
        foreach (FeatureKey::cases() as $feature) {
            if (in_array($permission, $feature->permissions(), true)) {
                return $feature;
            }
        }

        return null;
    }

    /**
     * The refusal for a permission a role authorises but a disabled feature pauses.
     */
    public static function featureDisabled(PermissionKey $permission, int $status = 403): RefusedRequest
    {
        return new RefusedRequest(ApiErrorCode::InstituteFeatureDisabled, $status, ['feature' => self::featureOf($permission)?->value]);
    }
}
