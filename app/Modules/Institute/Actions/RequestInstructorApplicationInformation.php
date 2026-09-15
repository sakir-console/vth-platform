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

final class RequestInstructorApplicationInformation
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordInstructorApplicationTransition $history,
        private readonly InstituteAuthority $authority,
    ) {}

    public function handle(User $reviewer, CurrentInstitute $context, string $applicationId, int $version, string $message, ?string $internalNote): InstructorApplication
    {
        $instituteId = $context->institute->id;

        return $this->transaction->run(function () use ($reviewer, $instituteId, $applicationId, $version, $message, $internalNote): InstructorApplication {
            InstructorApplicationGuard::lockEligibleInstitute($instituteId);
            $application = InstructorApplicationGuard::lockForInstitute($applicationId, $instituteId);
            $this->authority->recheck($reviewer, $instituteId, PermissionKey::InstituteInstructorApplicationsRequestInformation);
            InstructorApplicationGuard::refuseSelfReview($application, $reviewer);
            InstructorApplicationGuard::requireStatus($application, $application->status === InstructorApplicationStatus::PendingInstituteApproval);
            InstructorApplicationGuard::requireVersion($application, $version);

            $application->forceFill([
                'status' => InstructorApplicationStatus::MoreInformationRequired,
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle(
                $application,
                InstructorApplicationStatus::PendingInstituteApproval,
                $reviewer,
                ApplicationActorRole::InstituteAdmin,
                'instructor_application.information_requested',
                visibleNote: $message,
                internalNote: $internalNote,
            );

            return $application;
        });
    }
}
