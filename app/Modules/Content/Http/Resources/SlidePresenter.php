<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Enums\SlideType;
use App\Modules\Content\Enums\Variant;

/**
 * The EditorSlide shape of the Studio (spec §5.5, §9.2): a pre-made slide
 * with both languages and their media ids. Staff only. A scene slide's
 * language rows (O-16) also carry `scene`, the stored scene; the other types'
 * rows have no such key.
 */
final class SlidePresenter
{
    /**
     * @param  array<string, mixed>  $slide  a SlideSnapshot entry
     * @return array<string, mixed>
     */
    public static function editor(array $slide): array
    {
        $texts = fn (?array $row): ?array => $row === null ? null : [
            'visual_media_id' => $row['visual_media_id'],
            'alt' => $row['alt'],
            'caption' => $row['caption'],
            'transcript' => $row['transcript'],
            'audio_media_id' => $row['audio_media_id'],
            ...($slide['type'] === SlideType::Scene->value ? ['scene' => $row['scene'] ?? null] : []),
        ];

        return [
            'id' => $slide['id'],
            'lineage_id' => $slide['lineage_id'],
            'position' => $slide['position'],
            'type' => $slide['type'],
            'hold_seconds' => $slide['hold_seconds'],
            'loop' => $slide['loop'],
            'still_frame' => $slide['still_frame'],
            'translations' => ['bn' => $texts($slide['translations']['bn']), 'en' => $texts($slide['translations']['en'])],
        ];
    }

    /**
     * All five variant keys of a snapshot's slides.
     *
     * @param  array<string, list<array<string, mixed>>>  $slides
     * @return array<string, list<array<string, mixed>>>
     */
    public static function editorDeck(array $slides): array
    {
        $deck = [];

        foreach (Variant::values() as $variant) {
            $deck[$variant] = array_map(fn (array $slide): array => self::editor($slide), array_values($slides[$variant] ?? []));
        }

        return $deck;
    }
}
