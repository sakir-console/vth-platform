<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\AssignAccountRole;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Identity\StudentUsernames;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\StudentApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Approves a student application atomically: locks the guardian, the
 * institute and the application; re-checks the institute, the reviewer's own
 * permission, self-review, the version and the guardian's account; then
 * creates the child's account (server-generated username, no password yet),
 * an active membership with the Student role and a verified primary guardian
 * link, and records history and audit.
 *
 * The child's account has no password until the verified applying guardian
 * sets it once. The guardian's own account and credentials never change.
 */
final class ApproveStudentApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordStudentApplicationTransition $history,
        private readonly InstituteAuthority $authority,
        private readonly AssignInstituteRole $instituteRoles,
        private readonly AssignAccountRole $accountRoles,
        private readonly StudentUsernames $usernames,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $reviewer, CurrentInstitute $context, string $applicationId, int $version, ?string $applicantNote, ?string $internalNote): StudentApplication
    {
        $instituteId = $context->institute->id;
        $guardianId = StudentApplication::query()->whereKey($applicationId)->where('institute_id', $instituteId)->firstOrFail(['applicant_user_id'])->applicant_user_id;

        try {
            return $this->transaction->run(function () use ($reviewer, $instituteId, $guardianId, $applicationId, $version, $applicantNote, $internalNote): StudentApplication {
                $guardian = StudentGuardianGuard::lockUsers($guardianId)->firstOrFail();
                InstructorApplicationGuard::lockEligibleInstitute($instituteId, ApiErrorCode::StudentApplicationInstituteUnavailable);
                $application = StudentGuardianGuard::lockApplicationForInstitute($applicationId, $instituteId);
                $this->authority->recheck($reviewer, $instituteId, PermissionKey::InstituteStudentApplicationsDecide);

                if ($application->applicant_user_id !== $guardian->id) {
                    throw new RefusedRequest(ApiErrorCode::Conflict, 409);
                }

                if ($guardian->id === $reviewer->id) {
                    throw new RefusedRequest(ApiErrorCode::StudentApplicationSelfReviewForbidden, 403);
                }

                StudentGuardianGuard::requireApplicationStatus($application, $application->status === StudentApplicationStatus::PendingInstituteApproval);
                StudentGuardianGuard::requireApplicationVersion($application, $version);

                if (! $guardian->status->canAuthenticate()) {
                    throw new RefusedRequest(ApiErrorCode::StudentApplicationApplicantIneligible, 422, ['account_status' => $guardian->status->value]);
                }

                StudentGuardianGuard::refuseStudentAccount($guardian);

                $student = new User;
                $student->forceFill([
                    'display_name' => $application->student_display_name,
                    'password' => null,
                    'locale' => $guardian->locale,
                    'status' => AccountStatus::Active,
                    'must_change_password' => false,
                    'password_changed_at' => null,
                    'temporary_password_expires_at' => null,
                ])->save();
                $this->usernames->assign($student);

                $membership = new InstituteMembership;
                $membership->forceFill([
                    'institute_id' => $instituteId,
                    'user_id' => $student->id,
                    'status' => MembershipStatus::Active,
                    'source' => MembershipSource::StudentApplication->value,
                    'created_by_user_id' => $reviewer->id,
                    'activated_at' => now(),
                ])->save();
                $this->instituteRoles->handle($membership, RoleKey::Student, $reviewer);

                $link = new GuardianStudentLink;
                $link->forceFill([
                    'guardian_user_id' => $guardian->id,
                    'student_user_id' => $student->id,
                    'institute_id' => $instituteId,
                    'origin' => GuardianLinkOrigin::StudentApplication,
                    'status' => GuardianLinkStatus::Verified,
                    'relationship' => $application->relationship,
                    'is_primary' => true,
                    'source_student_application_id' => $application->id,
                    'linked_by_user_id' => $guardian->id,
                    'verified_by_user_id' => $reviewer->id,
                    'verified_at' => now(),
                    'version' => 1,
                ])->save();

                $application->forceFill([
                    'status' => StudentApplicationStatus::Approved,
                    'decided_at' => now(),
                    'decided_by_user_id' => $reviewer->id,
                    'student_user_id' => $student->id,
                    'membership_id' => $membership->id,
                    'version' => $application->version + 1,
                ])->save();

                $this->history->handle($application, StudentApplicationStatus::PendingInstituteApproval, $reviewer, ApplicationActorRole::InstituteAdmin, 'student_application.approved', $applicantNote, $internalNote);
                $this->audit->record('student_account.created', $reviewer, 'user', $student->id, ['identity_types' => ['username'], 'student_application_id' => $application->id], $instituteId);
                $this->audit->record('institute_membership.created', $reviewer, 'institute_membership', $membership->id, ['student_application_id' => $application->id], $instituteId);
                $this->audit->record('institute_membership.role_assigned', $reviewer, 'institute_membership', $membership->id, ['role' => RoleKey::Student->value, 'student_application_id' => $application->id], $instituteId);
                $this->audit->record('guardian_link.verified', $reviewer, 'guardian_link', $link->id, ['student_user_id' => $student->id, 'is_primary' => true, 'student_application_id' => $application->id], $instituteId);
                $this->accountRoles->handle($guardian, RoleKey::Guardian, null);

                return $application;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }
}
