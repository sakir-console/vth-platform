<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Documents\InspectedDocument;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationDocument;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores one application document in three steps, because the database and
 * the filesystem cannot share a transaction:
 *
 * 1. Reserve: lock the application, check it is editable and that stored
 *    plus uploading documents stay within the limit, insert an "uploading"
 *    row with a server-generated path.
 * 2. Write the file outside any transaction.
 * 3. Finalise: lock the application again, re-check it is still editable
 *    and that the reservation still exists, mark the row "stored".
 *
 * A failed write or finalisation removes the reservation and the file. A
 * crash between steps leaves an "uploading" row (or an unreferenced file)
 * that the scheduled cleanup removes. Submission, withdrawal and deletion
 * refuse to run while a reservation exists.
 */
final class UploadApplicationDocument
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $applicant, string $applicationId, UploadedFile $file, InspectedDocument $inspected): InstituteApplicationDocument
    {
        $reserved = $this->reserve($applicant, $applicationId, $inspected);

        try {
            $stored = $this->disk()->putFileAs($reserved->application_id, $file, $reserved->id);

            if ($stored !== $reserved->storage_path) {
                throw new RefusedRequest(ApiErrorCode::DocumentStorageFailed, 503);
            }
        } catch (Throwable $exception) {
            $this->discard($reserved);

            if (! $exception instanceof RefusedRequest) {
                report($exception);
            }

            throw new RefusedRequest(ApiErrorCode::DocumentStorageFailed, 503);
        }

        return $this->finalize($applicant, $reserved);
    }

    public static function diskName(): string
    {
        return (string) config('vth.institutes.documents.disk');
    }

    private function reserve(User $applicant, string $applicationId, InspectedDocument $inspected): InstituteApplicationDocument
    {
        return $this->transaction->run(function () use ($applicant, $applicationId, $inspected): InstituteApplicationDocument {
            $application = ApplicationGuard::lockForApplicant($applicationId, $applicant);
            ApplicationGuard::requireStatus($application, $application->status->isEditableByApplicant());
            $this->assertCapacity($application);

            // Same form as Eloquent's HasUlids keys.
            $id = strtolower((string) Str::ulid());
            $document = new InstituteApplicationDocument;
            $document->forceFill([
                'id' => $id,
                'application_id' => $application->id,
                'uploaded_by_user_id' => $applicant->id,
                'status' => DocumentStatus::Uploading,
                'disk' => self::diskName(),
                'storage_path' => $application->id.'/'.$id,
                'original_name' => $inspected->originalName,
                'extension' => $inspected->extension,
                'mime_type' => $inspected->mimeType,
                'size_bytes' => $inspected->size,
                'sha256' => $inspected->sha256,
                'scan_status' => 'not_scanned',
            ])->save();

            return $document;
        });
    }

    /**
     * Uploading reservations count toward the limit so parallel uploads
     * cannot exceed it. Removed documents kept for reviewers count toward a
     * separate, larger row limit.
     */
    private function assertCapacity(InstituteApplication $application): void
    {
        $documents = $application->documents()->lockForUpdate()->get(['id', 'status', 'removed_at']);
        $active = $documents->whereNull('removed_at')->count();

        if ($active >= (int) config('vth.institutes.documents.max_files') || $documents->count() >= (int) config('vth.institutes.documents.max_rows')) {
            throw new RefusedRequest(ApiErrorCode::DocumentLimitReached, 422, ['max_documents' => (int) config('vth.institutes.documents.max_files')]);
        }
    }

    private function finalize(User $applicant, InstituteApplicationDocument $reserved): InstituteApplicationDocument
    {
        [$document, $refusal] = $this->transaction->run(function () use ($applicant, $reserved): array {
            $application = InstituteApplication::query()->whereKey($reserved->application_id)->lockForUpdate()->firstOrFail();
            $document = InstituteApplicationDocument::query()
                ->whereKey($reserved->id)
                ->where('status', DocumentStatus::Uploading)
                ->lockForUpdate()
                ->first();

            if ($document === null) {
                return [null, new RefusedRequest(ApiErrorCode::Conflict, 409)];
            }

            if (! $application->status->isEditableByApplicant()) {
                $document->delete();

                return [null, new RefusedRequest(ApiErrorCode::ApplicationInvalidTransition, 409, ['status' => $application->status->value])];
            }

            $document->forceFill(['status' => DocumentStatus::Stored])->save();

            $this->audit->record('institute_application_document.uploaded', $applicant, 'institute_application_document', $document->id, [
                'application_id' => $application->id,
                'mime_type' => $document->mime_type,
                'size_bytes' => $document->size_bytes,
                'sha256' => $document->sha256,
            ]);

            return [$document, null];
        });

        if ($refusal !== null) {
            $this->deleteFile($reserved->storage_path);

            throw $refusal;
        }

        return $document;
    }

    private function discard(InstituteApplicationDocument $reserved): void
    {
        $this->transaction->run(function () use ($reserved): void {
            InstituteApplication::query()->whereKey($reserved->application_id)->lockForUpdate()->first();
            InstituteApplicationDocument::query()->whereKey($reserved->id)->where('status', DocumentStatus::Uploading)->lockForUpdate()->first()?->delete();
        });

        $this->deleteFile($reserved->storage_path);
    }

    private function deleteFile(string $path): void
    {
        try {
            $this->disk()->delete($path);
        } catch (Throwable) {
            // An unreferenced file is removed by the scheduled cleanup.
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }
}
