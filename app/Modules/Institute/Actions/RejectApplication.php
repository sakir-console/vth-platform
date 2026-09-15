<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Database\ConcurrentTransaction;

/**
 * Rejects an application with a reason shown to the applicant. Rejection is
 * final for this application; it never changes the applicant's account or
 * other memberships.
 */
final class RejectApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordApplicationTransition $history,
    ) {}

    public function handle(User $reviewer, string $applicationId, int $version, string $reason, ?string $internalNote): InstituteApplication
    {
        return $this->transaction->run(function () use ($reviewer, $applicationId, $version, $reason, $internalNote): InstituteApplication {
            $application = ApplicationGuard::lockForReview($applicationId);
            ReviewerGuard::refuseSelfReview($application, $reviewer);
            ApplicationGuard::requireStatus($application, in_array($application->status, ApplicationStatus::underReview(), true));
            ApplicationGuard::requireVersion($application, $version);

            $from = $application->status;
            $application->forceFill([
                'status' => ApplicationStatus::Rejected,
                'decided_at' => now(),
                'decided_by_user_id' => $reviewer->id,
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle(
                $application,
                $from,
                $reviewer,
                ApplicationActorRole::GlobalAdmin,
                'institute_application.rejected',
                visibleNote: $reason,
                internalNote: $internalNote,
            );

            return $application;
        });
    }
}
