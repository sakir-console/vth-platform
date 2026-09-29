<?php

namespace App\Modules\Content\Console;

use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\MediaAsset;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Hourly cleanup of the content media library (spec §5.11):
 *
 * - "uploading" reservations older than the stale threshold (interrupted
 *   uploads), with their files;
 * - files on the disk that no row references and that are older than the
 *   orphan threshold.
 *
 * Only paths of the form {image|audio|lottie}/<ulid> are candidates, so any other
 * file under the disk root is ignored and never deleted. Symbolic links are
 * skipped by the disk (`links` = skip). Each reservation is re-checked under
 * a row lock, so an upload that finalises concurrently is never removed.
 * Stored media are never removed.
 */
final class CleanContentMedia extends Command
{
    public const STORAGE_PATH = '/^(image|audio|lottie)\/[0-9a-hjkmnp-tv-z]{26}$/i';

    protected $signature = 'vth:content-media:clean';

    protected $description = 'Remove abandoned content media uploads and unreferenced content media files';

    public function handle(ConcurrentTransaction $transaction, AuditRecorder $audit): int
    {
        $staleBefore = now()->subMinutes((int) config('vth.content.media.stale_upload_minutes'));
        $abandoned = 0;

        $candidates = MediaAsset::query()
            ->where('status', MediaStatus::Uploading)
            ->where('created_at', '<', $staleBefore)
            ->orderBy('id')
            ->pluck('id');

        foreach ($candidates as $id) {
            $path = $transaction->run(function () use ($id, $staleBefore, $audit): ?string {
                $asset = MediaAsset::query()
                    ->whereKey($id)
                    ->where('status', MediaStatus::Uploading)
                    ->where('created_at', '<', $staleBefore)
                    ->lockForUpdate()
                    ->first();

                if (! $asset instanceof MediaAsset) {
                    return null;
                }

                $asset->delete();
                $audit->record('media_asset.cleaned', null, 'media_asset', $asset->id, ['media_id' => $asset->id, 'kind' => $asset->kind->value]);

                return $asset->storage_path;
            });

            if ($path !== null) {
                $this->deleteFile($path);
                $abandoned++;
            }
        }

        $orphans = $this->removeOrphanFiles();

        $this->components->info(sprintf('Removed %d abandoned uploads and %d unreferenced files.', $abandoned, $orphans));

        return self::SUCCESS;
    }

    private function removeOrphanFiles(): int
    {
        $disk = self::disk();
        $cutoff = now()->subHours((int) config('vth.content.media.orphan_file_hours'))->getTimestamp();
        $removed = 0;

        foreach ($disk->allFiles() as $path) {
            if (preg_match(self::STORAGE_PATH, $path) !== 1 || $disk->lastModified($path) > $cutoff) {
                continue;
            }

            if (! MediaAsset::query()->where('storage_path', $path)->exists()) {
                $this->deleteFile($path);
                $removed++;
            }
        }

        return $removed;
    }

    private function deleteFile(string $path): void
    {
        try {
            self::disk()->delete($path);
        } catch (Throwable) {
            // Retried on the next run.
        }
    }

    private static function disk(): Filesystem
    {
        return Storage::disk((string) config('vth.content.media.disk'));
    }
}
