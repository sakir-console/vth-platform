<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Support\ApplicationFields;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Submits a draft or resubmits after an information request.
 *
 * The completeness check stands in for "pending_verification" in V1: it
 * checks required fields, formats and documents only. Submission is refused
 * while a document upload is still in progress.
 */
final class SubmitApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordApplicationTransition $history,
    ) {}

    public function handle(User $applicant, string $applicationId, int $version, ?string $responseNote): InstituteApplication
    {
        return $this->transaction->run(function () use ($applicant, $applicationId, $version, $responseNote): InstituteApplication {
            $application = ApplicationGuard::lockForApplicant($applicationId, $applicant);
            ApplicationGuard::requireStatus($application, $application->status->isEditableByApplicant());
            ApplicationGuard::requireVersion($application, $version);
            ApplicationGuard::refuseDuringUpload($application);

            $documents = $application->documents()
                ->where('status', DocumentStatus::Stored)
                ->whereNull('removed_at')
                ->lockForUpdate()
                ->get();

            $errors = ApplicationFields::completenessErrors($application);

            if ($documents->isEmpty()) {
                $errors['documents'] = [__('institutes.validation.documents_required')];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            if ($application->eiin !== null && Institute::withTrashed()->where('eiin', $application->eiin)->exists()) {
                throw new RefusedRequest(ApiErrorCode::EiinUnavailable, 422);
            }

            $from = $application->status;
            $application->forceFill([
                'status' => ApplicationStatus::PendingGlobalApproval,
                'submission_count' => $application->submission_count + 1,
                'first_submitted_at' => $application->first_submitted_at ?? now(),
                'last_submitted_at' => now(),
                'version' => $application->version + 1,
            ]);

            try {
                $application->save();
            } catch (UniqueConstraintViolationException) {
                throw new RefusedRequest(ApiErrorCode::ApplicationDuplicateOpen, 422);
            }

            $application->documents()->whereNull('submitted_at')->where('status', DocumentStatus::Stored)->update(['submitted_at' => now()]);

            $this->history->handle(
                $application,
                $from,
                $applicant,
                ApplicationActorRole::Applicant,
                $from === ApplicationStatus::Draft ? 'institute_application.submitted' : 'institute_application.resubmitted',
                visibleNote: $responseNote,
                withSnapshot: true,
            );

            return $application;
        });
    }
}
