<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;

/**
 * System roles with three separate lists:
 *
 * - baseline(): the role's default permissions (mirrored by role_permissions);
 * - delegable(): permissions an Institute Admin may grant to a membership
 *   holding the role;
 * - ceiling(): everything the role may ever hold. Defaults and grants outside
 *   it are ignored.
 *
 * Institute feature settings then narrow the result; nothing widens a role.
 */
enum RoleKey: string
{
    case GlobalAdmin = 'global_admin';
    case ContentAuthor = 'content_author';
    case ContentReviewer = 'content_reviewer';
    case InstituteAdmin = 'institute_admin';
    case Instructor = 'instructor';
    case Student = 'student';
    case Guardian = 'guardian';

    public function scope(): AccessScope
    {
        return match ($this) {
            self::GlobalAdmin, self::ContentAuthor, self::ContentReviewer => AccessScope::Platform,
            self::InstituteAdmin, self::Instructor, self::Student => AccessScope::Institute,
            self::Guardian => AccessScope::Account,
        };
    }

    /**
     * The platform roles held by content staff (Phase 3). An account holding
     * one of them is created as a dedicated staff account and never holds
     * `global_admin`.
     *
     * @return list<self>
     */
    public static function contentRoles(): array
    {
        return [self::ContentAuthor, self::ContentReviewer];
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
                PermissionKey::PlatformInstituteFeaturesView,
                PermissionKey::PlatformInstituteFeaturesManage,
                PermissionKey::PlatformAcademicCatalogView,
                // Phase 3 (D-123): read-only oversight and staff management; no authoring or review.
                PermissionKey::PlatformCurriculumView,
                PermissionKey::PlatformContentView,
                PermissionKey::PlatformContentStaffView,
                PermissionKey::PlatformContentStaffManage,
            ],
            self::ContentAuthor => [
                PermissionKey::PlatformCurriculumView,
                PermissionKey::PlatformCurriculumAuthor,
                PermissionKey::PlatformContentView,
                PermissionKey::PlatformContentAuthor,
            ],
            self::ContentReviewer => [
                PermissionKey::PlatformCurriculumView,
                PermissionKey::PlatformCurriculumReview,
                PermissionKey::PlatformContentView,
                PermissionKey::PlatformContentReview,
            ],
            self::InstituteAdmin => self::instituteAdminPermissions(),
            // Deny by default (O-8): the instructor's own workspace and the
            // rosters and published lessons of their own active assignments;
            // more only through explicit grants within delegable().
            self::Instructor => [
                PermissionKey::InstituteInstructorWorkspaceView,
                PermissionKey::InstituteAssignedClassesView,
                PermissionKey::InstituteAssignedContentView,
                // Phase 5 (D-211): gated by class_insights and assessments, both off by default.
                PermissionKey::InstituteClassInsightsView,
                PermissionKey::InstituteAssessmentsManage,
            ],
            self::Student => [
                PermissionKey::InstituteStudentWorkspaceView,
                // Phase 4: gated by the learning feature, which is off by default.
                PermissionKey::InstituteLearningUse,
                // Phase 5: gated by the assessments feature, which is off by default.
                PermissionKey::InstituteAssessmentsTake,
            ],
            // Never sufficient for a child on its own: every child request also
            // needs an active, institute-verified guardian link.
            self::Guardian => [
                PermissionKey::GuardianWorkspaceView,
                PermissionKey::GuardianChildrenView,
            ],
        };
    }

    /**
     * Phase 1D-D owner decision (option A): no student or guardian data,
     * credential operations, account creation, decisions, roster access or
     * delegation management.
     *
     * @return list<PermissionKey>
     */
    public function delegable(): array
    {
        return match ($this) {
            self::Instructor => [
                PermissionKey::InstituteProfileView,
                PermissionKey::InstituteInstructorApplicationsView,
                PermissionKey::InstituteInstructorApplicationsRequestInformation,
            ],
            self::GlobalAdmin, self::ContentAuthor, self::ContentReviewer, self::InstituteAdmin, self::Student, self::Guardian => [],
        };
    }

    /**
     * @return list<PermissionKey>
     */
    public function ceiling(): array
    {
        return match ($this) {
            self::GlobalAdmin, self::ContentAuthor, self::ContentReviewer => $this->baseline(),
            self::InstituteAdmin => self::instituteAdminPermissions(),
            self::Instructor => [
                PermissionKey::InstituteInstructorWorkspaceView,
                PermissionKey::InstituteAssignedClassesView,
                PermissionKey::InstituteAssignedContentView,
                PermissionKey::InstituteProfileView,
                PermissionKey::InstituteInstructorApplicationsView,
                PermissionKey::InstituteInstructorApplicationsRequestInformation,
                PermissionKey::InstituteClassInsightsView,
                PermissionKey::InstituteAssessmentsManage,
            ],
            self::Student => [
                PermissionKey::InstituteStudentWorkspaceView,
                // Phase 4: gated by the learning feature, which is off by default.
                PermissionKey::InstituteLearningUse,
                // Phase 5: gated by the assessments feature, which is off by default.
                PermissionKey::InstituteAssessmentsTake,
            ],
            self::Guardian => [
                PermissionKey::GuardianWorkspaceView,
                PermissionKey::GuardianChildrenView,
            ],
        };
    }

    /**
     * @return list<PermissionKey>
     */
    private static function instituteAdminPermissions(): array
    {
        return [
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
            PermissionKey::InstituteInstructorPermissionsView,
            PermissionKey::InstituteInstructorPermissionsManage,
            PermissionKey::InstituteAcademicStructureView,
            PermissionKey::InstituteAcademicStructureManage,
            PermissionKey::InstituteEnrollmentsView,
            PermissionKey::InstituteEnrollmentsManage,
            PermissionKey::InstituteInstructorAssignmentsView,
            PermissionKey::InstituteInstructorAssignmentsManage,
            PermissionKey::InstituteContentLibraryView,
            // Phase 5 (D-211): aggregates only, gated by class_insights and assessments.
            PermissionKey::InstituteLearningOverviewView,
            PermissionKey::InstituteAssessmentsOversee,
        ];
    }
}
