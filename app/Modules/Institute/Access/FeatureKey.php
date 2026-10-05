<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;

/**
 * Institute features a Global Admin enables or disables per institute. Each
 * covers existing permissions only. Every case declares its own default with
 * no fallback, so a future feature is never enabled without a decision.
 */
enum FeatureKey: string
{
    case InstructorOnboarding = 'instructor_onboarding';
    case StudentOnboarding = 'student_onboarding';
    case GuardianLinks = 'guardian_links';
    case Academics = 'academics';
    case ContentLibrary = 'content_library';
    case Learning = 'learning';
    case ClassInsights = 'class_insights';
    case Assessments = 'assessments';

    public function defaultEnabled(): bool
    {
        return match ($this) {
            self::InstructorOnboarding => true,
            self::StudentOnboarding => true,
            self::GuardianLinks => true,
            // Phase 2 owner decision: on for existing and new institutes.
            self::Academics => true,
            // Phase 3 owner decision
            self::ContentLibrary => true,
            // Phase 4 owner decision: off until the learner-data retention rule (Q9) is approved
            self::Learning => false,
            // Phase 5 owner decision: off until retention (Q1) and a pilot (Q2) are recorded
            self::ClassInsights => false,
            // Phase 5 owner decision: off until retention (Q1) and a pilot (Q2) are recorded
            self::Assessments => false,
        };
    }

    /**
     * @return list<PermissionKey>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::InstructorOnboarding => [
                PermissionKey::InstituteInstructorApplicationsView,
                PermissionKey::InstituteInstructorApplicationsRequestInformation,
                PermissionKey::InstituteInstructorApplicationsDecide,
                PermissionKey::InstituteInstructorAccountsCreate,
                PermissionKey::InstituteInstructorCredentialsReissue,
            ],
            self::StudentOnboarding => [
                PermissionKey::InstituteStudentApplicationsView,
                PermissionKey::InstituteStudentApplicationsRequestInformation,
                PermissionKey::InstituteStudentApplicationsDecide,
                PermissionKey::InstituteStudentAccountsCreate,
                PermissionKey::InstituteStudentCredentialsReissue,
            ],
            self::GuardianLinks => [
                PermissionKey::InstituteGuardianLinksView,
                PermissionKey::InstituteGuardianLinksDecide,
                PermissionKey::InstituteGuardianAccountsCreate,
            ],
            // Students' and guardians' own enrollment reads are not gated (core workspace and child permissions).
            self::Academics => [
                PermissionKey::InstituteAcademicStructureView,
                PermissionKey::InstituteAcademicStructureManage,
                PermissionKey::InstituteEnrollmentsView,
                PermissionKey::InstituteEnrollmentsManage,
                PermissionKey::InstituteInstructorAssignmentsView,
                PermissionKey::InstituteInstructorAssignmentsManage,
                PermissionKey::InstituteAssignedClassesView,
            ],
            // The library reads the institute's classes, so its routes also require `academics`.
            self::ContentLibrary => [
                PermissionKey::InstituteContentLibraryView,
                PermissionKey::InstituteAssignedContentView,
            ],
            // Students' own learning: runs, mastery, the foundation walk and rewards.
            self::Learning => [
                PermissionKey::InstituteLearningUse,
            ],
            // Phase 5: teachers' class insights and the Institute Admin's learning overview.
            self::ClassInsights => [
                PermissionKey::InstituteClassInsightsView,
                PermissionKey::InstituteLearningOverviewView,
            ],
            // Phase 5: class checks built by teachers, overseen by Institute Admins, taken by students.
            self::Assessments => [
                PermissionKey::InstituteAssessmentsManage,
                PermissionKey::InstituteAssessmentsOversee,
                PermissionKey::InstituteAssessmentsTake,
            ],
        };
    }
}
