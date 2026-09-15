<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Approves an instructor application atomically. One transaction locks, in
 * order, the applicant, the institute, the application and the applicant's
 * membership; re-checks that the institute is active and accepts
 * instructors, the transition, the version, self-review, the reviewer's own
 * current permission and the applicant's account; then creates an active
 * membership (or uses the applicant's existing active membership), grants
 * the Instructor role and records history and audit.
 *
 * Never changes the applicant's account status, password or identity
 * verification, and never reactivates a suspended or revoked membership.
 * The membership and role unique keys make a repeated or concurrent approval
 * fail without partial records.
 */
final class ApproveInstructorApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordInstructorApplicationTransition $history,
        private readonly InstituteAuthority $authority,
        private readonly AssignInstituteRole $roles,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $reviewer, CurrentInstitute $context, string $applicationId, int $version, ?string $applicantNote, ?string $internalNote): InstructorApplication
    {
        $instituteId = $context->institute->id;
        $applicantId = InstructorApplication::query()->whereKey($applicationId)->where('institute_id', $instituteId)->firstOrFail(['applicant_user_id'])->applicant_user_id;

        try {
            return $this->transaction->run(function () use ($reviewer, $instituteId, $applicantId, $applicationId, $version, $applicantNote, $internalNote): InstructorApplication {
                // Lock order: users → institutes → instructor_applications → institute_memberships.
                $applicant = User::query()->whereKey($applicantId)->lockForUpdate()->firstOrFail();
                InstructorApplicationGuard::lockEligibleInstitute($instituteId);
                $application = InstructorApplicationGuard::lockForInstitute($applicationId, $instituteId);
                $this->authority->recheck($reviewer, $instituteId, PermissionKey::InstituteInstructorApplicationsDecide);
                InstructorApplicationGuard::refuseSelfReview($application, $reviewer);
                InstructorApplicationGuard::requireStatus($application, $application->status === InstructorApplicationStatus::PendingInstituteApproval);
                InstructorApplicationGuard::requireVersion($application, $version);

                if ($application->applicant_user_id !== $applicant->id) {
                    throw new RefusedRequest(ApiErrorCode::Conflict, 409);
                }

                if (! $applicant->status->canAuthenticate()) {
                    throw new RefusedRequest(ApiErrorCode::InstructorApplicationApplicantIneligible, 422, ['account_status' => $applicant->status->value]);
                }

                $membership = InstituteMembership::query()->where('user_id', $applicant->id)->where('institute_id', $instituteId)->lockForUpdate()->first();
                $created = $membership === null;

                if ($membership === null) {
                    $membership = new InstituteMembership;
                    $membership->forceFill([
                        'institute_id' => $instituteId,
                        'user_id' => $applicant->id,
                        'status' => MembershipStatus::Active,
                        'source' => MembershipSource::InstructorApplication->value,
                        'created_by_user_id' => $reviewer->id,
                        'activated_at' => now(),
                    ])->save();
                } elseif ($membership->status !== MembershipStatus::Active) {
                    throw new RefusedRequest(ApiErrorCode::InstructorApplicationMembershipUnavailable, 422);
                } elseif ($membership->roles()->where('key', RoleKey::Instructor->value)->exists()) {
                    throw new RefusedRequest(ApiErrorCode::InstructorApplicationAlreadyInstructor, 422);
                }

                $this->roles->handle($membership, RoleKey::Instructor, $reviewer);

                $application->forceFill([
                    'status' => InstructorApplicationStatus::Approved,
                    'decided_at' => now(),
                    'decided_by_user_id' => $reviewer->id,
                    'membership_id' => $membership->id,
                    'version' => $application->version + 1,
                ])->save();

                $this->history->handle(
                    $application,
                    InstructorApplicationStatus::PendingInstituteApproval,
                    $reviewer,
                    ApplicationActorRole::InstituteAdmin,
                    'instructor_application.approved',
                    visibleNote: $applicantNote,
                    internalNote: $internalNote,
                );

                if ($created) {
                    $this->audit->record('institute_membership.created', $reviewer, 'institute_membership', $membership->id, ['instructor_application_id' => $application->id], $instituteId);
                }

                $this->audit->record('institute_membership.role_assigned', $reviewer, 'institute_membership', $membership->id, [
                    'role' => RoleKey::Instructor->value,
                    'instructor_application_id' => $application->id,
                ], $instituteId);

                return $application;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }
}
