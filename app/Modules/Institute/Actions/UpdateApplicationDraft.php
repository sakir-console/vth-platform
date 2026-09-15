<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Support\ApplicationFields;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;

/**
 * Updates institute fields of a draft or of an application waiting for more
 * information. The audit record lists changed field names, never values.
 */
final class UpdateApplicationDraft
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public function handle(User $applicant, string $applicationId, array $values, int $version): InstituteApplication
    {
        return $this->transaction->run(function () use ($applicant, $applicationId, $values, $version): InstituteApplication {
            $application = ApplicationGuard::lockForApplicant($applicationId, $applicant);
            ApplicationGuard::requireStatus($application, $application->status->isEditableByApplicant());
            ApplicationGuard::requireVersion($application, $version);

            ApplicationFields::apply($application, $values);
            $changed = array_values(array_intersect(array_keys($application->getDirty()), ApplicationFields::ALL));

            if ($changed !== []) {
                $application->version = $application->version + 1;
                $application->save();

                $this->audit->record('institute_application.updated', $applicant, 'institute_application', $application->id, ['fields' => $changed]);
            }

            return $application;
        });
    }
}
