<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\StudentApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Database\ConcurrentTransaction;

/**
 * The guardian answers an information request, may correct the child's
 * display name or relationship, and sends the application back for review.
 */
final class ResubmitStudentApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordStudentApplicationTransition $history,
        private readonly InstituteFeatures $features,
    ) {}

    /**
     * @param  array{student_display_name?: string, relationship?: string}  $values
     */
    public function handle(User $guardian, string $applicationId, int $version, string $responseNote, array $values): StudentApplication
    {
        $instituteId = StudentApplication::query()->whereKey($applicationId)->where('applicant_user_id', $guardian->id)->firstOrFail(['institute_id'])->institute_id;

        return $this->transaction->run(function () use ($guardian, $applicationId, $instituteId, $version, $responseNote, $values): StudentApplication {
            InstructorApplicationGuard::lockEligibleInstitute($instituteId, ApiErrorCode::StudentApplicationInstituteUnavailable);
            $this->features->require($instituteId, FeatureKey::StudentOnboarding);
            $application = StudentGuardianGuard::lockApplicationForApplicant($applicationId, $guardian);
            StudentGuardianGuard::requireApplicationStatus($application, $application->status === StudentApplicationStatus::MoreInformationRequired);
            StudentGuardianGuard::requireApplicationVersion($application, $version);

            if (isset($values['student_display_name'])) {
                $values['student_name_key'] = StudentApplication::nameKey($values['student_display_name']);
            }

            $application->forceFill([
                ...$values,
                'status' => StudentApplicationStatus::PendingInstituteApproval,
                'declaration_accepted_at' => now(),
                'submission_count' => $application->submission_count + 1,
                'last_submitted_at' => now(),
                'version' => $application->version + 1,
            ])->save();

            $this->history->handle(
                $application,
                StudentApplicationStatus::MoreInformationRequired,
                $guardian,
                ApplicationActorRole::Applicant,
                'student_application.resubmitted',
                visibleNote: $responseNote,
            );

            return $application;
        });
    }
}
