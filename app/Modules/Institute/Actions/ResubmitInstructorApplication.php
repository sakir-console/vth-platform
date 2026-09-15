<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Support\Database\ConcurrentTransaction;

/**
 * The applicant answers an information request and sends the application
 * back for review. The institute must still accept instructors.
 */
final class ResubmitInstructorApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordInstructorApplicationTransition $history,
        private readonly InstituteFeatures $features,
    ) {}

    /**
     * @param  array{designation?: ?string}  $values
     */
    public function handle(User $applicant, string $applicationId, int $version, string $responseNote, array $values): InstructorApplication
    {
        $instituteId = InstructorApplication::query()->whereKey($applicationId)->where('applicant_user_id', $applicant->id)->firstOrFail(['institute_id'])->institute_id;

        return $this->transaction->run(function () use ($applicant, $applicationId, $instituteId, $version, $responseNote, $values): InstructorApplication {
            InstructorApplicationGuard::lockEligibleInstitute($instituteId);
            $this->features->require($instituteId, FeatureKey::InstructorOnboarding);
            $application = InstructorApplicationGuard::lockForApplicant($applicationId, $applicant);
            InstructorApplicationGuard::requireStatus($application, $application->status === InstructorApplicationStatus::MoreInformationRequired);
            InstructorApplicationGuard::requireVersion($application, $version);

            $application->forceFill([
                ...$values,
                'status' => InstructorApplicationStatus::PendingInstituteApproval,
                'declaration_accepted_at' => now(),
                'submission_count' => $application->submission_count + 1,
                'last_submitted_at' => now(),
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle(
                $application,
                InstructorApplicationStatus::MoreInformationRequired,
                $applicant,
                ApplicationActorRole::Applicant,
                'instructor_application.resubmitted',
                visibleNote: $responseNote,
            );

            return $application;
        });
    }
}
