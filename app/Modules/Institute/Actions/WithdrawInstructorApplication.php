<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Support\Database\ConcurrentTransaction;

/**
 * The applicant withdraws an open application. Withdrawal is final and does
 * not affect the account or any membership.
 */
final class WithdrawInstructorApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordInstructorApplicationTransition $history,
    ) {}

    public function handle(User $applicant, string $applicationId, int $version, ?string $reason): InstructorApplication
    {
        return $this->transaction->run(function () use ($applicant, $applicationId, $version, $reason): InstructorApplication {
            $application = InstructorApplicationGuard::lockForApplicant($applicationId, $applicant);
            InstructorApplicationGuard::requireStatus($application, $application->status->isOpen());
            InstructorApplicationGuard::requireVersion($application, $version);

            $from = $application->status;
            $application->forceFill([
                'status' => InstructorApplicationStatus::Withdrawn,
                'withdrawn_at' => now(),
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle($application, $from, $applicant, ApplicationActorRole::Applicant, 'instructor_application.withdrawn', visibleNote: $reason);

            return $application;
        });
    }
}
