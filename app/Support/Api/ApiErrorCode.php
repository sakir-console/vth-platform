<?php

namespace App\Support\Api;

/**
 * Stable, language-independent error codes returned by every API error
 * response. Clients (web and Flutter) branch on these values; the
 * accompanying message is localized and may change freely.
 *
 * Never rename or repurpose an existing value within an API version.
 */
enum ApiErrorCode: string
{
    case ValidationFailed = 'validation.failed';
    case Unauthenticated = 'auth.unauthenticated';
    case Forbidden = 'auth.forbidden';
    case CsrfTokenMismatch = 'auth.csrf_token_mismatch';
    case InvalidCredentials = 'auth.invalid_credentials';
    case TooManyAttempts = 'auth.too_many_attempts';
    case AccountPending = 'auth.account_pending';
    case AccountSuspended = 'auth.account_suspended';
    case TemporaryPasswordExpired = 'auth.temporary_password_expired';
    case PasswordChangeRequired = 'auth.password_change_required';
    case CurrentPasswordIncorrect = 'auth.current_password_incorrect';
    case TokenRequired = 'auth.token_required';
    case SessionRequired = 'auth.session_required';
    case AlreadyAuthenticated = 'auth.already_authenticated';
    case NotFound = 'resource.not_found';
    case Conflict = 'resource.conflict';
    case InstituteFeatureDisabled = 'institute.feature_disabled';
    case PermissionGrantNotDelegable = 'permission_grant.not_delegable';
    case PermissionGrantTargetIneligible = 'permission_grant.target_ineligible';
    case PermissionGrantSelfForbidden = 'permission_grant.self_forbidden';
    case AcademicSessionActiveExists = 'academic_session.active_exists';
    case AcademicSessionInvalidTransition = 'academic_session.invalid_transition';
    case AcademicSessionClosed = 'academic_session.closed';
    case AcademicSessionActivationConflicts = 'academic_session.activation_conflicts';
    case AcademicStructureDuplicate = 'academic_structure.duplicate';
    case AcademicStructureInUse = 'academic_structure.in_use';
    case AcademicStructureArchived = 'academic_structure.archived';
    case AcademicStructureMismatch = 'academic_structure.mismatch';
    case AcademicStructureSubjectNotOffered = 'academic_structure.subject_not_offered';
    case EnrollmentStudentAlreadyEnrolled = 'enrollment.student_already_enrolled';
    case EnrollmentCurrentElsewhere = 'enrollment.current_elsewhere';
    case EnrollmentRollTaken = 'enrollment.roll_taken';
    case EnrollmentStudentIneligible = 'enrollment.student_ineligible';
    case EnrollmentInvalidTransition = 'enrollment.invalid_transition';
    case InstructorAssignmentDuplicate = 'instructor_assignment.duplicate';
    case InstructorAssignmentInstructorIneligible = 'instructor_assignment.instructor_ineligible';
    case InstructorAssignmentInvalidTransition = 'instructor_assignment.invalid_transition';
    case ApplicationInvalidTransition = 'institute_application.invalid_transition';
    case ApplicationLimitReached = 'institute_application.limit_reached';
    case ApplicationDuplicateOpen = 'institute_application.duplicate_open';
    case ApplicationApplicantIneligible = 'institute_application.applicant_ineligible';
    case ApplicationSelfReviewForbidden = 'institute_application.self_review_forbidden';
    case ApplicationUploadInProgress = 'institute_application.upload_in_progress';
    case EiinUnavailable = 'institute.eiin_unavailable';
    case MembershipInactive = 'institute.membership_inactive';
    case InstructorApplicationInvalidTransition = 'instructor_application.invalid_transition';
    case InstructorApplicationLimitReached = 'instructor_application.limit_reached';
    case InstructorApplicationDuplicateOpen = 'instructor_application.duplicate_open';
    case InstructorApplicationAlreadyInstructor = 'instructor_application.already_instructor';
    case InstructorApplicationMembershipUnavailable = 'instructor_application.membership_unavailable';
    case InstructorApplicationApplicantIneligible = 'instructor_application.applicant_ineligible';
    case InstructorApplicationSelfReviewForbidden = 'instructor_application.self_review_forbidden';
    case InstructorApplicationInstituteUnavailable = 'instructor_application.institute_unavailable';
    case InstructorTemporaryPasswordUnavailable = 'instructor_account.temporary_password_unavailable';
    case StudentApplicationInvalidTransition = 'student_application.invalid_transition';
    case StudentApplicationLimitReached = 'student_application.limit_reached';
    case StudentApplicationSelfReviewForbidden = 'student_application.self_review_forbidden';
    case StudentApplicationApplicantIneligible = 'student_application.applicant_ineligible';
    case StudentApplicationInstituteUnavailable = 'student_application.institute_unavailable';
    case StudentPasswordUnavailable = 'student_account.password_unavailable';
    case StudentTemporaryPasswordUnavailable = 'student_account.temporary_password_unavailable';
    case GuardianAccountIneligible = 'guardian.account_ineligible';
    case GuardianLinkInvalidTransition = 'guardian_link.invalid_transition';
    case GuardianLinkDuplicateRequest = 'guardian_link.duplicate_request';
    case GuardianLinkLimitReached = 'guardian_link.limit_reached';
    case GuardianLinkGuardianLimitReached = 'guardian_link.guardian_limit_reached';
    case GuardianLinkStudentUnavailable = 'guardian_link.student_unavailable';
    case GuardianLinkAlreadyLinked = 'guardian_link.already_linked';
    case GuardianLinkSelfReviewForbidden = 'guardian_link.self_review_forbidden';
    case GuardianLinkInactive = 'guardian_link.inactive';
    case DocumentLimitReached = 'document.limit_reached';
    case DocumentStorageFailed = 'document.storage_failed';
    case CurriculumDuplicate = 'curriculum.duplicate';
    case CurriculumVersionOpenExists = 'curriculum_version.open_exists';
    case CurriculumVersionInvalidTransition = 'curriculum_version.invalid_transition';
    case CurriculumVersionAuthorOnly = 'curriculum_version.author_only';
    case CurriculumVersionSelfReviewForbidden = 'curriculum_version.self_review_forbidden';
    case CurriculumVersionIncomplete = 'curriculum_version.incomplete';
    case CurriculumVersionPrerequisiteCycle = 'curriculum_version.prerequisite_cycle';
    case CurriculumVersionDocumentChanged = 'curriculum_version.document_changed';
    case CurriculumVersionNoPublished = 'curriculum_version.no_published';
    case ContentVersionOpenExists = 'content_version.open_exists';
    case ContentVersionInvalidTransition = 'content_version.invalid_transition';
    case ContentVersionAuthorOnly = 'content_version.author_only';
    case ContentVersionSelfReviewForbidden = 'content_version.self_review_forbidden';
    case ContentVersionIncomplete = 'content_version.incomplete';
    case ContentVersionCurriculumOutdated = 'content_version.curriculum_outdated';
    case ContentVersionAnchorUnavailable = 'content_version.anchor_unavailable';
    case ContentVersionDocumentChanged = 'content_version.document_changed';
    case MediaUnavailable = 'media.unavailable';
    case MediaStorageFailed = 'media.storage_failed';
    // Phase 4 learning (learner writes; HTTP status given where thrown): 409 unavailable
    // (+ reason), 409 invalid_step (+ status, current_variant), 409 question_answered
    // (+ run_question_id), 422 key_reused, 409 no_material, 409 not_due (+ due_on),
    // 422 not_needed (+ reason), 409 active_exists (+ remediation_id), 409 inactive (+ status).
    case LearningRunUnavailable = 'learning_run.unavailable';
    case LearningRunInvalidStep = 'learning_run.invalid_step';
    case LearningRunQuestionAnswered = 'learning_run.question_answered';
    case LearningKeyReused = 'learning.key_reused';
    case LearningNoMaterial = 'learning.no_material';
    case LearningReviewNotDue = 'learning_review.not_due';
    case LearningRemediationNotNeeded = 'learning_remediation.not_needed';
    case LearningRemediationActiveExists = 'learning_remediation.active_exists';
    case LearningRemediationInactive = 'learning_remediation.inactive';
    // Phase 5 (spec §7.5; HTTP status given where thrown): 409 invalid_transition (+ status),
    // 409 not_open (+ phase, opens_on, closes_on), 409 attempt_closed (+ status), 409
    // item_answered (+ item_id), 409 item_unavailable (+ item_id), 409 has_responses, 422
    // open_limit (+ max), 422 incomplete (+ problems), 422 draft_limit (+ max), 409
    // learning_practice.not_offered (+ reason).
    case AssessmentInvalidTransition = 'assessment.invalid_transition';
    case AssessmentNotOpen = 'assessment.not_open';
    case AssessmentAttemptClosed = 'assessment.attempt_closed';
    case AssessmentItemAnswered = 'assessment.item_answered';
    case AssessmentItemUnavailable = 'assessment.item_unavailable';
    case AssessmentHasResponses = 'assessment.has_responses';
    case AssessmentOpenLimit = 'assessment.open_limit';
    case AssessmentIncomplete = 'assessment.incomplete';
    case AssessmentDraftLimit = 'assessment.draft_limit';
    case LearningPracticeNotOffered = 'learning_practice.not_offered';
    case PlatformRoleTargetIneligible = 'platform_role.target_ineligible';
    case MethodNotAllowed = 'http.method_not_allowed';
    case RateLimited = 'http.rate_limited';
    case HttpError = 'http.error';
    case ServiceUnavailable = 'server.unavailable';
    case ServerError = 'server.error';

    /**
     * Translation key holding the localized message for this code.
     */
    public function messageKey(): string
    {
        return 'api.errors.'.str_replace('.', '_', $this->value);
    }
}
