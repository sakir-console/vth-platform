<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\StudentApplication;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Database\ConcurrentTransaction;

final class WithdrawStudentApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordStudentApplicationTransition $history,
    ) {}

    public function handle(User $guardian, string $applicationId, int $version, ?string $reason): StudentApplication
    {
        return $this->transaction->run(function () use ($guardian, $applicationId, $version, $reason): StudentApplication {
            $application = StudentGuardianGuard::lockApplicationForApplicant($applicationId, $guardian);
            StudentGuardianGuard::requireApplicationStatus($application, $application->status->isOpen());
            StudentGuardianGuard::requireApplicationVersion($application, $version);

            $from = $application->status;
            $application->forceFill([
                'status' => StudentApplicationStatus::Withdrawn,
                'withdrawn_at' => now(),
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle($application, $from, $guardian, ApplicationActorRole::Applicant, 'student_application.withdrawn', visibleNote: $reason);

            return $application;
        });
    }
}
