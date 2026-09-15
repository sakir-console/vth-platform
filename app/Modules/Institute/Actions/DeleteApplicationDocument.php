<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\InstituteApplicationDocument;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Removes a document while the application is editable. A document that was
 * never submitted is deleted with its file; a document that reviewers have
 * already received is marked removed and kept for the review record.
 */
final class DeleteApplicationDocument
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $applicant, string $applicationId, string $documentId): void
    {
        $deletedPath = $this->transaction->run(function () use ($applicant, $applicationId, $documentId): ?string {
            $application = ApplicationGuard::lockForApplicant($applicationId, $applicant);
            $document = InstituteApplicationDocument::query()
                ->whereKey($documentId)
                ->where('application_id', $application->id)
                ->whereNull('removed_at')
                ->lockForUpdate()
                ->firstOrFail();

            ApplicationGuard::requireStatus($application, $application->status->isEditableByApplicant());

            if ($document->status === DocumentStatus::Uploading) {
                throw new RefusedRequest(ApiErrorCode::ApplicationUploadInProgress, 409);
            }

            if ($document->submitted_at === null) {
                $document->delete();
                $this->audit->record('institute_application_document.deleted', $applicant, 'institute_application_document', $document->id, [
                    'application_id' => $application->id,
                    'removal' => 'deleted',
                ]);

                return $document->storage_path;
            }

            $document->forceFill(['removed_at' => now(), 'removed_by_user_id' => $applicant->id])->save();
            $this->audit->record('institute_application_document.removed', $applicant, 'institute_application_document', $document->id, [
                'application_id' => $application->id,
                'removal' => 'kept_for_review',
            ]);

            return null;
        });

        if ($deletedPath !== null) {
            try {
                Storage::disk(UploadApplicationDocument::diskName())->delete($deletedPath);
            } catch (Throwable) {
                // An unreferenced file is removed by the scheduled cleanup.
            }
        }
    }
}
