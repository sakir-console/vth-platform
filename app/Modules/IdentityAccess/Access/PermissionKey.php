<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;

/**
 * Permissions checked by Laravel gates, policies and institute context.
 * The database catalog (roles, permissions, role_permissions) mirrors these
 * values; AccessCatalogTest keeps them equal.
 */
enum PermissionKey: string
{
    case PlatformApplicationsView = 'platform.institute_applications.view';
    case PlatformApplicationsRequestInformation = 'platform.institute_applications.request_information';
    case PlatformApplicationsDecide = 'platform.institute_applications.decide';
    case PlatformApplicationDocumentsView = 'platform.institute_application_documents.view';
    case PlatformInstitutesView = 'platform.institutes.view';
    case PlatformInstituteFeaturesView = 'platform.institute_features.view';
    case PlatformInstituteFeaturesManage = 'platform.institute_features.manage';
    case PlatformAcademicCatalogView = 'platform.academic_catalog.view';
    // Phase 3: curriculum and content are platform data written only by content staff.
    case PlatformCurriculumView = 'platform.curriculum.view';
    case PlatformCurriculumAuthor = 'platform.curriculum.author';
    case PlatformCurriculumReview = 'platform.curriculum.review';
    case PlatformContentView = 'platform.content.view';
    case PlatformContentAuthor = 'platform.content.author';
    case PlatformContentReview = 'platform.content.review';
    case PlatformContentStaffView = 'platform.content_staff.view';
    case PlatformContentStaffManage = 'platform.content_staff.manage';
    case InstituteProfileView = 'institute.profile.view';
    case InstituteMembershipsView = 'institute.memberships.view';
    case InstituteApplicationHistoryView = 'institute.application_history.view';
    case InstituteSetupComplete = 'institute.setup.complete';
    case InstituteInstructorApplicationsView = 'institute.instructor_applications.view';
    case InstituteInstructorApplicationsRequestInformation = 'institute.instructor_applications.request_information';
    case InstituteInstructorApplicationsDecide = 'institute.instructor_applications.decide';
    case InstituteInstructorAccountsCreate = 'institute.instructor_accounts.create';
    case InstituteInstructorCredentialsReissue = 'institute.instructor_credentials.reissue';
    case InstituteInstructorWorkspaceView = 'institute.instructor_workspace.view';
    case InstituteStudentApplicationsView = 'institute.student_applications.view';
    case InstituteStudentApplicationsRequestInformation = 'institute.student_applications.request_information';
    case InstituteStudentApplicationsDecide = 'institute.student_applications.decide';
    case InstituteStudentAccountsCreate = 'institute.student_accounts.create';
    case InstituteStudentCredentialsReissue = 'institute.student_credentials.reissue';
    case InstituteGuardianLinksView = 'institute.guardian_links.view';
    case InstituteGuardianLinksDecide = 'institute.guardian_links.decide';
    case InstituteGuardianAccountsCreate = 'institute.guardian_accounts.create';
    case InstituteStudentWorkspaceView = 'institute.student_workspace.view';
    case InstituteInstructorPermissionsView = 'institute.instructor_permissions.view';
    case InstituteInstructorPermissionsManage = 'institute.instructor_permissions.manage';
    case InstituteAcademicStructureView = 'institute.academic_structure.view';
    case InstituteAcademicStructureManage = 'institute.academic_structure.manage';
    case InstituteEnrollmentsView = 'institute.enrollments.view';
    case InstituteEnrollmentsManage = 'institute.enrollments.manage';
    case InstituteInstructorAssignmentsView = 'institute.instructor_assignments.view';
    case InstituteInstructorAssignmentsManage = 'institute.instructor_assignments.manage';
    // Only rosters of the instructor's own active assignments in an active session.
    case InstituteAssignedClassesView = 'institute.assigned_classes.view';
    // Published curricula and lessons of the institute's classes (Institute Admin).
    case InstituteContentLibraryView = 'institute.content_library.view';
    // Published curricula and lessons of the instructor's own active assignments only.
    case InstituteAssignedContentView = 'institute.assigned_content.view';
    // Phase 4: the student's own learning (runs, mastery, rewards), gated by the learning feature.
    case InstituteLearningUse = 'institute.learning.use';
    // Phase 5 (D-211): staff insights and class checks, gated by class_insights and assessments (both off by default).
    case InstituteClassInsightsView = 'institute.class_insights.view';
    case InstituteLearningOverviewView = 'institute.learning_overview.view';
    case InstituteAssessmentsManage = 'institute.assessments.manage';
    case InstituteAssessmentsOversee = 'institute.assessments.oversee';
    case InstituteAssessmentsTake = 'institute.assessments.take';
    case GuardianWorkspaceView = 'guardian.workspace.view';
    case GuardianChildrenView = 'guardian.children.view';

    public function scope(): AccessScope
    {
        return match (true) {
            str_starts_with($this->value, 'platform.') => AccessScope::Platform,
            str_starts_with($this->value, 'guardian.') => AccessScope::Account,
            default => AccessScope::Institute,
        };
    }
}
