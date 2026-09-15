<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Support\Database\ConcurrentTransaction;

/**
 * Rejects an open application with a reason shown to the applicant.
 * Rejection is final for this application only: the applicant's account,
 * sessions and memberships are never changed, and they may apply again.
 */
final class RejectInstructorApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordInstructorApplicationTransition $history,
        private readonly InstituteAuthority $authority,
    ) {}

    public function handle(User $reviewer, CurrentInstitute $context, string $applicationId, int $version, string $reason, ?string $internalNote): InstructorApplication
    {
        $instituteId = $context->institute->id;

        return $this->transaction->run(function () use ($reviewer, $instituteId, $applicationId, $version, $reason, $internalNote): InstructorApplication {
            InstructorApplicationGuard::lockEligibleInstitute($instituteId);
            $application = InstructorApplicationGuard::lockForInstitute($applicationId, $instituteId);
            $this->authority->recheck($reviewer, $instituteId, PermissionKey::InstituteInstructorApplicationsDecide);
            InstructorApplicationGuard::refuseSelfReview($application, $reviewer);
            InstructorApplicationGuard::requireStatus($application, $application->status->isOpen());
            InstructorApplicationGuard::requireVersion($application, $version);

            $from = $application->status;
            $application->forceFill([
                'status' => InstructorApplicationStatus::Rejected,
                'decided_at' => now(),
                'decided_by_user_id' => $reviewer->id,
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle(
                $application,
                $from,
                $reviewer,
                ApplicationActorRole::InstituteAdmin,
                'instructor_application.rejected',
                visibleNote: $reason,
                internalNote: $internalNote,
            );

            return $application;
        });
    }
}
