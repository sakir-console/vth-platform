<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Media\InspectedMedia;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAuthority;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use App\Support\Text\PlainText;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores one normalised media file in three steps (spec §5.11, D-055),
 * because the database and the filesystem cannot share a transaction:
 *
 * 1. Reserve: re-check the author permission, refuse when the library would
 *    exceed its total size (503), insert an "uploading" row at {kind}/{id}.
 * 2. Write the normalised bytes outside any transaction; a failure removes
 *    the reservation (503).
 * 3. Finalise: re-check, lock the reservation, mark it stored and audit. A
 *    reservation that is gone (removed by the cleanup) answers 409 and the
 *    file is deleted.
 *
 * A crash between steps leaves an "uploading" row or an unreferenced file,
 * which the hourly cleanup removes.
 */
final class UploadMediaAsset
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly PlatformAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $actor, InspectedMedia $inspected, string $label): MediaAsset
    {
        $reserved = $this->reserve($actor, $inspected, PlainText::clean($label));

        try {
            if ($this->disk()->put($reserved->storage_path, $inspected->bytes) !== true) {
                throw new RefusedRequest(ApiErrorCode::MediaStorageFailed, 503);
            }
        } catch (Throwable $exception) {
            $this->discard($reserved);

            if (! $exception instanceof RefusedRequest) {
                report($exception);
            }

            throw new RefusedRequest(ApiErrorCode::MediaStorageFailed, 503);
        }

        try {
            $asset = $this->finalize($actor, $reserved);
        } catch (Throwable $exception) {
            $this->discard($reserved);

            throw $exception;
        }

        if ($asset === null) {
            $this->deleteFile($reserved->storage_path);

            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }

        return $asset;
    }

    public static function diskName(): string
    {
        return (string) config('vth.content.media.disk');
    }

    private function reserve(User $actor, InspectedMedia $inspected, string $label): MediaAsset
    {
        return $this->transaction->run(function () use ($actor, $inspected, $label): MediaAsset {
            $this->authority->recheck($actor, PermissionKey::PlatformContentAuthor);

            $used = (int) MediaAsset::query()
                ->whereIn('status', [MediaStatus::Stored->value, MediaStatus::Uploading->value])
                ->sum('size_bytes');

            if ($used + $inspected->size > (int) config('vth.content.media.max_total_bytes')) {
                throw new RefusedRequest(ApiErrorCode::MediaStorageFailed, 503);
            }

            // Same form as Eloquent's HasUlids keys.
            $id = strtolower((string) Str::ulid());
            $asset = new MediaAsset;
            $asset->forceFill([
                'id' => $id,
                'kind' => $inspected->kind,
                'status' => MediaStatus::Uploading,
                'disk' => self::diskName(),
                'storage_path' => $inspected->kind->value.'/'.$id,
                'mime_type' => $inspected->mimeType,
                'size_bytes' => $inspected->size,
                'sha256' => $inspected->sha256,
                'source_sha256' => $inspected->sourceSha256,
                'width' => $inspected->width,
                'height' => $inspected->height,
                'label' => $label,
                'uploaded_by_user_id' => $actor->id,
            ])->save();

            return $asset;
        });
    }

    /**
     * The stored asset, or null when the reservation no longer exists.
     */
    private function finalize(User $actor, MediaAsset $reserved): ?MediaAsset
    {
        return $this->transaction->run(function () use ($actor, $reserved): ?MediaAsset {
            $this->authority->recheck($actor, PermissionKey::PlatformContentAuthor);

            $asset = MediaAsset::query()
                ->whereKey($reserved->id)
                ->where('status', MediaStatus::Uploading)
                ->lockForUpdate()
                ->first();

            if (! $asset instanceof MediaAsset) {
                return null;
            }

            $asset->forceFill(['status' => MediaStatus::Stored])->save();

            $this->audit->record('media_asset.uploaded', $actor, 'media_asset', $asset->id, [
                'media_id' => $asset->id,
                'kind' => $asset->kind->value,
                'mime_type' => $asset->mime_type,
                'size_bytes' => $asset->size_bytes,
                'sha256' => $asset->sha256,
            ]);

            return $asset;
        });
    }

    private function discard(MediaAsset $reserved): void
    {
        try {
            $this->transaction->run(function () use ($reserved): void {
                MediaAsset::query()->whereKey($reserved->id)->where('status', MediaStatus::Uploading)->lockForUpdate()->first()?->delete();
            });
        } catch (Throwable) {
            // A stale reservation is removed by the scheduled cleanup.
        }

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
