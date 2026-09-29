<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Models\MediaAsset;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;

/**
 * The MediaAsset shape of the pinned contract (spec §7; Phase 4 §8.5 adds
 * duration_ms, null except for Lottie). The URL is the
 * Studio stream (route 31); it is relative and never public.
 */
final class MediaPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function asset(MediaAsset $asset): array
    {
        $asset->loadMissing('uploadedBy');

        return [
            'id' => $asset->id,
            'kind' => $asset->kind->value,
            'mime_type' => $asset->mime_type,
            'size_bytes' => $asset->size_bytes,
            'width' => $asset->width,
            'height' => $asset->height,
            'duration_ms' => $asset->duration_ms,
            'label' => $asset->label,
            'uploaded_by' => CurriculumPresenter::staffRef($asset->uploadedBy),
            'created_at' => $asset->created_at->toIso8601String(),
            'url' => self::url($asset),
        ];
    }

    public static function url(MediaAsset $asset): string
    {
        return '/api/v1/admin/media/'.$asset->id.'/file';
    }
}
