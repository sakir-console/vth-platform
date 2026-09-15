<?php

namespace App\Modules\Institute\Actions;

use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationDocument;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Scheduled cleanup of document leftovers:
 *
 * - "uploading" reservations older than the stale threshold (interrupted
 *   uploads), with any partial file;
 * - never-submitted documents of applications withdrawn longer than the
 *   retention period;
 * - files on the documents disk that no row references and that are older
 *   than the orphan threshold.
 *
 * Each row is re-checked under the application lock, so an upload that
 * finalises concurrently is never removed. Submitted documents are retained.
 */
final class CleanApplicationDocuments
{
    private const STORAGE_PATH = '/^[0-9a-hjkmnp-tv-z]{26}\/[0-9a-hjkmnp-tv-z]{26}$/i';

    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @return array{abandoned_uploads: int, withdrawn_drafts: int, orphan_files: int}
     */
    public function handle(): array
    {
        $staleBefore = now()->subMinutes((int) config('vth.institutes.documents.stale_upload_minutes'));
        $withdrawnBefore = now()->subDays((int) config('vth.institutes.documents.withdrawn_draft_retention_days'));

        $abandoned = $this->removeEach(
            fn (Builder $query) => $query->where('status', DocumentStatus::Uploading)->where('created_at', '<', $staleBefore),
            'institute_application_document.upload_abandoned',
        );

        $withdrawn = $this->removeEach(
            fn (Builder $query) => $query->where('status', DocumentStatus::Stored)
                ->whereNull('submitted_at')
                ->whereHas('application', fn (Builder $application) => $application
                    ->where('status', ApplicationStatus::Withdrawn)
                    ->where('withdrawn_at', '<', $withdrawnBefore)),
            'institute_application_document.purged',
        );

        return ['abandoned_uploads' => $abandoned, 'withdrawn_drafts' => $withdrawn, 'orphan_files' => $this->removeOrphanFiles()];
    }

    /**
     * @param  callable(Builder): Builder  $scope
     */
    private function removeEach(callable $scope, string $event): int
    {
        $removed = 0;
        $candidates = $scope(InstituteApplicationDocument::query())->get(['id', 'application_id']);

        foreach ($candidates as $candidate) {
            $path = $this->transaction->run(function () use ($candidate, $scope, $event): ?string {
                InstituteApplication::query()->whereKey($candidate->application_id)->lockForUpdate()->first();
                $document = $scope(InstituteApplicationDocument::query()->whereKey($candidate->id))->lockForUpdate()->first();

                if (! $document instanceof InstituteApplicationDocument) {
                    return null;
                }

                $document->delete();
                $this->audit->record($event, null, 'institute_application_document', $document->id, ['application_id' => $document->application_id]);

                return $document->storage_path;
            });

            if ($path !== null) {
                $this->deleteFile($path);
                $removed++;
            }
        }

        return $removed;
    }

    private function removeOrphanFiles(): int
    {
        $disk = Storage::disk(UploadApplicationDocument::diskName());
        $cutoff = now()->subHours((int) config('vth.institutes.documents.orphan_file_hours'))->getTimestamp();
        $removed = 0;

        foreach ($disk->allFiles() as $path) {
            if (preg_match(self::STORAGE_PATH, $path) !== 1 || $disk->lastModified($path) > $cutoff) {
                continue;
            }

            if (! InstituteApplicationDocument::query()->where('storage_path', $path)->exists()) {
                $this->deleteFile($path);
                $removed++;
            }
        }

        return $removed;
    }

    private function deleteFile(string $path): void
    {
        try {
            Storage::disk(UploadApplicationDocument::diskName())->delete($path);
        } catch (Throwable) {
            // Retried on the next run.
        }
    }
}
