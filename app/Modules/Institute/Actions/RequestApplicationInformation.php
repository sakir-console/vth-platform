<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Database\ConcurrentTransaction;

final class RequestApplicationInformation
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordApplicationTransition $history,
    ) {}

    public function handle(User $reviewer, string $applicationId, int $version, string $message, ?string $internalNote): InstituteApplication
    {
        return $this->transaction->run(function () use ($reviewer, $applicationId, $version, $message, $internalNote): InstituteApplication {
            $application = ApplicationGuard::lockForReview($applicationId);
            ReviewerGuard::refuseSelfReview($application, $reviewer);
            ApplicationGuard::requireStatus($application, $application->status === ApplicationStatus::PendingGlobalApproval);
            ApplicationGuard::requireVersion($application, $version);

            $application->forceFill([
                'status' => ApplicationStatus::MoreInformationRequired,
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle(
                $application,
                ApplicationStatus::PendingGlobalApproval,
                $reviewer,
                ApplicationActorRole::GlobalAdmin,
                'institute_application.information_requested',
                visibleNote: $message,
                internalNote: $internalNote,
            );

            return $application;
        });
    }
}
