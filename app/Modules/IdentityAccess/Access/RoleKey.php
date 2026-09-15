<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;

/**
 * System roles and their baseline permissions.
 *
 * Future institute feature limits and instructor delegation narrow a
 * membership's baseline; they never widen it.
 */
enum RoleKey: string
{
    case GlobalAdmin = 'global_admin';
    case InstituteAdmin = 'institute_admin';

    public function scope(): AccessScope
    {
        return match ($this) {
            self::GlobalAdmin => AccessScope::Platform,
            self::InstituteAdmin => AccessScope::Institute,
        };
    }

    /**
     * @return list<PermissionKey>
     */
    public function baseline(): array
    {
        return match ($this) {
            self::GlobalAdmin => [
                PermissionKey::PlatformApplicationsView,
                PermissionKey::PlatformApplicationsRequestInformation,
                PermissionKey::PlatformApplicationsDecide,
                PermissionKey::PlatformApplicationDocumentsView,
                PermissionKey::PlatformInstitutesView,
            ],
            self::InstituteAdmin => [
                PermissionKey::InstituteProfileView,
                PermissionKey::InstituteMembershipsView,
                PermissionKey::InstituteApplicationHistoryView,
                PermissionKey::InstituteSetupComplete,
            ],
        };
    }
}
