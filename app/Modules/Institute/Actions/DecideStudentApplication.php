<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\StudentApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;

/**
 * Requests information on, or rejects, a student application. Rejection never
 * changes the guardian's account, sessions or links.
 */
final class DecideStudentApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordStudentApplicationTransition $history,
        private readonly InstituteAuthority $authority,
    ) {}

    public function requestInformation(User $reviewer, CurrentInstitute $context, string $applicationId, int $version, string $message, ?string $internalNote): StudentApplication
    {
        return $this->decide($reviewer, $context, $applicationId, $version, PermissionKey::InstituteStudentApplicationsRequestInformation, function (StudentApplication $application) use ($reviewer, $message, $internalNote): void {
            StudentGuardianGuard::requireApplicationStatus($application, $application->status === StudentApplicationStatus::PendingInstituteApproval);

            $application->forceFill(['status' => StudentApplicationStatus::MoreInformationRequired, 'version' => $application->version + 1])->save();
            $this->history->handle($application, StudentApplicationStatus::PendingInstituteApproval, $reviewer, ApplicationActorRole::InstituteAdmin, 'student_application.information_requested', $message, $internalNote);
        });
    }

    public function reject(User $reviewer, CurrentInstitute $context, string $applicationId, int $version, string $reason, ?string $internalNote): StudentApplication
    {
        return $this->decide($reviewer, $context, $applicationId, $version, PermissionKey::InstituteStudentApplicationsDecide, function (StudentApplication $application) use ($reviewer, $reason, $internalNote): void {
            StudentGuardianGuard::requireApplicationStatus($application, $application->status->isOpen());

            $from = $application->status;
            $application->forceFill([
                'status' => StudentApplicationStatus::Rejected,
                'decided_at' => now(),
                'decided_by_user_id' => $reviewer->id,
                'version' => $application->version + 1,
            ])->save();
            $this->history->handle($application, $from, $reviewer, ApplicationActorRole::InstituteAdmin, 'student_application.rejected', $reason, $internalNote);
        });
    }

    /**
     * @param  callable(StudentApplication): void  $change
     */
    private function decide(User $reviewer, CurrentInstitute $context, string $applicationId, int $version, PermissionKey $permission, callable $change): StudentApplication
    {
        $instituteId = $context->institute->id;

        return $this->transaction->run(function () use ($reviewer, $instituteId, $applicationId, $version, $permission, $change): StudentApplication {
            InstructorApplicationGuard::lockEligibleInstitute($instituteId, ApiErrorCode::StudentApplicationInstituteUnavailable);
            $application = StudentGuardianGuard::lockApplicationForInstitute($applicationId, $instituteId);
            $this->authority->recheck($reviewer, $instituteId, $permission);

            if ($application->applicant_user_id === $reviewer->id) {
                throw new RefusedRequest(ApiErrorCode::StudentApplicationSelfReviewForbidden, 403);
            }

            StudentGuardianGuard::requireApplicationVersion($application, $version);
            $change($application);

            return $application;
        });
    }
}
