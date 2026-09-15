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
    case Instructor = 'instructor';

    public function scope(): AccessScope
    {
        return match ($this) {
            self::GlobalAdmin => AccessScope::Platform,
            self::InstituteAdmin, self::Instructor => AccessScope::Institute,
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
                PermissionKey::InstituteInstructorApplicationsView,
                PermissionKey::InstituteInstructorApplicationsRequestInformation,
                PermissionKey::InstituteInstructorApplicationsDecide,
                PermissionKey::InstituteInstructorAccountsCreate,
                PermissionKey::InstituteInstructorCredentialsReissue,
            ],
            // Deny by default (O-8): only the instructor's own workspace until
            // Phase 2 assignments and delegated grants exist.
            self::Instructor => [
                PermissionKey::InstituteInstructorWorkspaceView,
            ],
        };
    }
}
