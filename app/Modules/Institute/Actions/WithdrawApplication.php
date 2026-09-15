<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Database\ConcurrentTransaction;

/**
 * The applicant withdraws an open application. Withdrawal is final and does
 * not affect the account or any membership.
 */
final class WithdrawApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordApplicationTransition $history,
    ) {}

    public function handle(User $applicant, string $applicationId, int $version, ?string $reason): InstituteApplication
    {
        return $this->transaction->run(function () use ($applicant, $applicationId, $version, $reason): InstituteApplication {
            $application = ApplicationGuard::lockForApplicant($applicationId, $applicant);
            ApplicationGuard::requireStatus($application, $application->status->isOpen());
            ApplicationGuard::requireVersion($application, $version);
            ApplicationGuard::refuseDuringUpload($application);

            $from = $application->status;
            $application->forceFill([
                'status' => ApplicationStatus::Withdrawn,
                'withdrawn_at' => now(),
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle($application, $from, $applicant, ApplicationActorRole::Applicant, 'institute_application.withdrawn', visibleNote: $reason);

            return $application;
        });
    }
}
