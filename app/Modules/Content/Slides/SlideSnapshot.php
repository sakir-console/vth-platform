<?php

namespace App\Modules\Content\Slides;

use App\Modules\Content\Enums\Variant;
use Illuminate\Support\Facades\DB;

/**
 * The stored pre-made slides of a version as plain arrays (spec §5.3), in
 * one query whatever their number: all five variant keys, each a list by
 * position of the slide with its per-language rows (visual, texts and
 * narration). A scene slide's rows (O-16) also carry `scene`, the stored
 * scene as a plain array; the key exists on scene rows only, so every other
 * row reads exactly as before.
 */
final class SlideSnapshot
{
    /**
     * @return array<string, list<array{
     *     id: string, lineage_id: string, position: int, type: string, hold_seconds: int|null, loop: bool, still_frame: string|null,
     *     translations: array{bn: array{visual_media_id: string, alt: string|null, caption: string|null, transcript: string|null, audio_media_id: string|null, scene?: array<string, mixed>}|null, en: array{visual_media_id: string, alt: string|null, caption: string|null, transcript: string|null, audio_media_id: string|null, scene?: array<string, mixed>}|null}
     * }>>
     */
    public static function load(string $versionId): array
    {
        $slides = array_fill_keys(Variant::values(), []);
        $byId = [];

        foreach (DB::table('content_slides as s')
            ->leftJoin('content_slide_translations as t', 't.content_slide_id', '=', 's.id')
            ->where('s.content_version_id', $versionId)
            ->orderBy('s.position')
            ->orderBy('s.id')
            ->get([
                's.id', 's.lineage_id', 's.variant', 's.position', 's.type', 's.hold_seconds', 's.loop_animation', 's.still_frame',
                't.locale', 't.visual_media_id', 't.alt', 't.caption', 't.transcript', 't.audio_media_id', 't.scene',
            ]) as $row) {
            $byId[$row->id] ??= [
                'variant' => (string) $row->variant,
                'slide' => [
                    'id' => (string) $row->id,
                    'lineage_id' => (string) $row->lineage_id,
                    'position' => (int) $row->position,
                    'type' => (string) $row->type,
                    'hold_seconds' => $row->hold_seconds === null ? null : (int) $row->hold_seconds,
                    'loop' => (bool) $row->loop_animation,
                    'still_frame' => $row->still_frame === null ? null : (string) $row->still_frame,
                    'translations' => ['bn' => null, 'en' => null],
                ],
            ];

            if (in_array($row->locale, ['bn', 'en'], true)) {
                $scene = $row->scene === null ? null : json_decode((string) $row->scene, true);

                $byId[$row->id]['slide']['translations'][$row->locale] = [
                    'visual_media_id' => (string) $row->visual_media_id,
                    'alt' => $row->alt,
                    'caption' => $row->caption,
                    'transcript' => $row->transcript,
                    'audio_media_id' => $row->audio_media_id === null ? null : (string) $row->audio_media_id,
                    ...(is_array($scene) ? ['scene' => $scene] : []),
                ];
            }
        }

        foreach ($byId as $entry) {
            if (array_key_exists($entry['variant'], $slides)) {
                $slides[$entry['variant']][] = $entry['slide'];
            }
        }

        return $slides;
    }
}
