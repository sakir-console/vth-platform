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
    case Student = 'student';
    case Guardian = 'guardian';

    public function scope(): AccessScope
    {
        return match ($this) {
            self::GlobalAdmin => AccessScope::Platform,
            self::InstituteAdmin, self::Instructor, self::Student => AccessScope::Institute,
            self::Guardian => AccessScope::Account,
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
                PermissionKey::InstituteStudentApplicationsView,
                PermissionKey::InstituteStudentApplicationsRequestInformation,
                PermissionKey::InstituteStudentApplicationsDecide,
                PermissionKey::InstituteStudentAccountsCreate,
                PermissionKey::InstituteStudentCredentialsReissue,
                PermissionKey::InstituteGuardianLinksView,
                PermissionKey::InstituteGuardianLinksDecide,
                PermissionKey::InstituteGuardianAccountsCreate,
            ],
            // Deny by default (O-8): only the instructor's own workspace until
            // Phase 2 assignments and delegated grants exist.
            self::Instructor => [
                PermissionKey::InstituteInstructorWorkspaceView,
            ],
            self::Student => [
                PermissionKey::InstituteStudentWorkspaceView,
            ],
            // Never sufficient for a child on its own: every child request also
            // needs an active, institute-verified guardian link.
            self::Guardian => [
                PermissionKey::GuardianWorkspaceView,
                PermissionKey::GuardianChildrenView,
            ],
        };
    }
}
