<?php

namespace App\Modules\Content\Media;

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Models\MediaAsset;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Re-validates the stored bytes of the Lottie media a version references
 * (spec §5.9, D-188): the validator may tighten, and a stricter rule must
 * never leave an older file live. The document save and the publish call
 * it after their shared media locks, and only when a Lottie is referenced.
 * A file that fails (or cannot be read) answers 422 `media.unavailable`
 * with the media id, the field that references it and the reason.
 */
final class StoredLottieCheck
{
    /**
     * @param  list<array{id: string, field: string}>  $references
     *
     * @throws RefusedRequest
     */
    public function assert(array $references): void
    {
        $ids = array_values(array_unique(array_column($references, 'id')));

        if ($ids === []) {
            return;
        }

        $assets = MediaAsset::query()->whereKey($ids)->where('kind', MediaKind::Lottie->value)->get()->keyBy('id');
        $limits = LottieLimits::fromConfig();
        $reasons = [];

        foreach ($references as $reference) {
            $asset = $assets->get($reference['id']);

            if ($asset === null) {
                continue;
            }

            if (! array_key_exists($asset->id, $reasons)) {
                $reasons[$asset->id] = self::reason($asset, $limits);
            }

            if ($reasons[$asset->id] !== null) {
                throw new RefusedRequest(ApiErrorCode::MediaUnavailable, 422, [
                    'media_id' => $reference['id'],
                    'field' => $reference['field'],
                    'reason' => $reasons[$asset->id],
                ]);
            }
        }
    }

    /**
     * Why the stored file of a Lottie medium fails the current rules, or
     * null when it passes.
     */
    public static function reason(MediaAsset $asset, LottieLimits $limits): ?string
    {
        try {
            $bytes = Storage::disk($asset->disk)->get($asset->storage_path);
        } catch (Throwable) {
            $bytes = null;
        }

        if (! is_string($bytes) || $bytes === '') {
            return 'invalid_json';
        }

        $result = LottieValidator::inspect($bytes, $limits);

        return $result->passed() ? null : $result->reason;
    }
}
