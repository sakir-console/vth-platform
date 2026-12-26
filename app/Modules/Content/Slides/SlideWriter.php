<?php

namespace App\Modules\Content\Slides;

use App\Modules\Content\Models\ContentVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the pre-made slides of a draft (spec §5.4 step 8d) and copies them
 * into a new version. The document's slides (all five variants) are applied
 * as a diff keyed by id, like blocks: removed slides are deleted with their
 * translations, kept slides are updated in place (they may move to another
 * variant and keep their lineage), new slides get a server-issued id and
 * lineage. Each language row carries the slide's type and the kinds of its
 * media (checked by the save before any write).
 *
 * A scene slide's row (O-16) keeps its poster picture in `visual_media_id`
 * (kind image, whatever the slide's type) and the validated scene as JSON in
 * `scene`; every other row stores NULL there.
 */
final class SlideWriter
{
    private const CHUNK = 200;

    /**
     * @param  array<string, list<array<string, mixed>>>|null  $slidesByVariant  SlideDocument entries, null when absent (unchanged)
     */
    public function apply(ContentVersion $version, ?array $slidesByVariant, Carbon $now): void
    {
        if ($slidesByVariant === null) {
            return;
        }

        $slides = array_merge(...array_values($slidesByVariant));
        $existing = DB::table('content_slides')->where('content_version_id', $version->id)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
        $removed = array_values(array_diff($existing, array_filter(array_column($slides, 'id'))));

        if ($removed !== []) {
            DB::table('content_slide_translations')->whereIn('content_slide_id', $removed)->delete();
            DB::table('content_slides')->whereIn('id', $removed)->delete();
        }

        $new = [];
        $upserts = [];
        $deletes = ['bn' => [], 'en' => []];

        foreach ($slides as $slide) {
            $type = $slide['type']->value;
            $fields = [
                'variant' => $slide['variant'],
                'position' => $slide['position'],
                'hold_seconds' => $slide['hold_seconds'],
                'loop_animation' => $slide['loop'],
                'still_frame' => $slide['still_frame'],
                'updated_at' => $now,
            ];

            if ($slide['id'] !== null) {
                $id = $slide['id'];
                DB::table('content_slides')->where('id', $id)->update($fields);
            } else {
                $id = strtolower((string) Str::ulid());
                $new[] = [
                    'id' => $id, 'content_version_id' => $version->id, 'lineage_id' => strtolower((string) Str::ulid()),
                    'type' => $type, ...$fields, 'created_at' => $now,
                ];
            }

            foreach (['bn', 'en'] as $locale) {
                $texts = $slide['translations'][$locale];

                if ($texts === null) {
                    $deletes[$locale][] = $id;

                    continue;
                }

                $upserts[] = [
                    'content_slide_id' => $id,
                    'slide_type' => $type,
                    'locale' => $locale,
                    'visual_media_id' => $texts['visual_media_id'],
                    'visual_media_kind' => $slide['type']->visualKind()->value,
                    'alt' => $texts['alt'],
                    'caption' => $texts['caption'],
                    'transcript' => $texts['transcript'],
                    'audio_media_id' => $texts['audio_media_id'],
                    'audio_media_kind' => $texts['audio_media_id'] === null ? null : 'audio',
                    'scene' => ($texts['scene'] ?? null) === null ? null : json_encode($texts['scene'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($new, self::CHUNK) as $chunk) {
            DB::table('content_slides')->insert($chunk);
        }

        foreach ($deletes as $locale => $ids) {
            if ($ids !== []) {
                DB::table('content_slide_translations')->whereIn('content_slide_id', $ids)->where('locale', $locale)->delete();
            }
        }

        foreach (array_chunk($upserts, self::CHUNK) as $chunk) {
            DB::table('content_slide_translations')->upsert(
                $chunk,
                ['content_slide_id', 'locale'],
                ['visual_media_id', 'visual_media_kind', 'alt', 'caption', 'transcript', 'audio_media_id', 'audio_media_kind', 'scene', 'updated_at'],
            );
        }
    }

    /**
     * Copies the slides of a version into a new draft: new ids, the same
     * lineages, every language row with its media references.
     */
    public function copy(ContentVersion $from, ContentVersion $to, Carbon $now): void
    {
        $slides = DB::table('content_slides')->where('content_version_id', $from->id)->orderBy('variant')->orderBy('position')->orderBy('id')->get();

        if ($slides->isEmpty()) {
            return;
        }

        $ids = [];

        foreach ($slides as $slide) {
            $ids[$slide->id] = strtolower((string) Str::ulid());
        }

        $rows = $slides->map(fn (object $row): array => [
            'id' => $ids[$row->id], 'content_version_id' => $to->id, 'lineage_id' => $row->lineage_id, 'variant' => $row->variant,
            'position' => $row->position, 'type' => $row->type, 'hold_seconds' => $row->hold_seconds, 'loop_animation' => (bool) $row->loop_animation,
            'still_frame' => $row->still_frame, 'created_at' => $now, 'updated_at' => $now,
        ])->all();

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('content_slides')->insert($chunk);
        }

        $translations = DB::table('content_slide_translations')->whereIn('content_slide_id', array_keys($ids))->get()
            ->map(fn (object $row): array => [
                'content_slide_id' => $ids[$row->content_slide_id], 'slide_type' => $row->slide_type, 'locale' => $row->locale,
                'visual_media_id' => $row->visual_media_id, 'visual_media_kind' => $row->visual_media_kind, 'alt' => $row->alt,
                'caption' => $row->caption, 'transcript' => $row->transcript, 'audio_media_id' => $row->audio_media_id,
                'audio_media_kind' => $row->audio_media_kind, 'scene' => $row->scene, 'created_at' => $now, 'updated_at' => $now,
            ])
            ->all();

        foreach (array_chunk($translations, self::CHUNK) as $chunk) {
            DB::table('content_slide_translations')->insert($chunk);
        }
    }
}
