<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Checks\CheckQuestionSnapshot;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Slides\SceneMedia;
use App\Modules\Content\Slides\SlideSnapshot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Loads the stored document of a lesson version in a fixed number of
 * queries, as plain arrays: title and summary ({bn, en}), the sorted
 * concept ids, and the blocks of the five variants by position, each with
 * its settings map and one stored body per language (audio id from its
 * column). The presenters, the submit problems and the document hash all
 * read this one shape.
 *
 * Phase 4 (spec §5.3): the keys `check_questions` (CheckQuestionSnapshot)
 * and `slides` (SlideSnapshot, all five variants) are loaded in five more
 * queries, independent of their number.
 *
 * Phase 5 (spec §5.2): `practice_target`, the registry id of a practice
 * set's target misconception (null otherwise), in one more query.
 */
final class ContentSnapshot
{
    /** Cache key prefix of a final version's media closure. */
    public const MEDIA_SET_KEY = 'content-media-ids:';

    /** How long a final version's media closure is remembered. */
    private const MEDIA_SET_SECONDS = 3600;

    /**
     * @return array{
     *     title: array{bn: string|null, en: string|null},
     *     summary: array{bn: string|null, en: string|null},
     *     concepts: list<string>,
     *     variants: array<string, list<array{id: string, lineage_id: string, type: string, position: int, settings: array<string, mixed>, image_media_id: string|null, translations: array{bn: array{body: array<string, mixed>, audio_media_id: string|null}|null, en: array{body: array<string, mixed>, audio_media_id: string|null}|null}}>>
     * }
     */
    public static function load(ContentVersion $version): array
    {
        $title = ['bn' => null, 'en' => null];
        $summary = ['bn' => null, 'en' => null];

        foreach (DB::table('content_version_translations')->where('content_version_id', $version->id)->get() as $row) {
            if (in_array($row->locale, ['bn', 'en'], true)) {
                $title[$row->locale] = $row->title;
                $summary[$row->locale] = $row->summary;
            }
        }

        $concepts = DB::table('content_version_concepts')->where('content_version_id', $version->id)
            ->orderBy('learning_concept_id')
            ->pluck('learning_concept_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        $translations = [];

        foreach (DB::table('content_block_translations as t')
            ->join('content_blocks as b', 'b.id', '=', 't.content_block_id')
            ->where('b.content_version_id', $version->id)
            ->get(['t.content_block_id', 't.locale', 't.body', 't.audio_media_id']) as $row) {
            $body = json_decode((string) $row->body, true);
            $translations[$row->content_block_id][$row->locale] = [
                'body' => is_array($body) ? $body : [],
                'audio_media_id' => $row->audio_media_id,
            ];
        }

        $variants = array_fill_keys(Variant::values(), []);

        foreach (DB::table('content_blocks')->where('content_version_id', $version->id)->orderBy('position')->orderBy('id')->get() as $row) {
            $settings = json_decode((string) $row->settings, true);
            $variants[$row->variant][] = [
                'id' => $row->id,
                'lineage_id' => $row->lineage_id,
                'type' => $row->type,
                'position' => (int) $row->position,
                'settings' => is_array($settings) ? $settings : [],
                'image_media_id' => $row->image_media_id,
                'translations' => [
                    'bn' => $translations[$row->id]['bn'] ?? null,
                    'en' => $translations[$row->id]['en'] ?? null,
                ],
            ];
        }

        return [
            'title' => $title,
            'summary' => $summary,
            'concepts' => array_values($concepts),
            'variants' => $variants,
            'check_questions' => CheckQuestionSnapshot::load($version->id),
            'slides' => SlideSnapshot::load($version->id),
            'practice_target' => self::practiceTarget($version->id),
        ];
    }

    /**
     * The target misconception of a practice version (its registry id).
     */
    public static function practiceTarget(string $versionId): ?string
    {
        $target = DB::table('content_practice_targets')->where('content_version_id', $versionId)->value('learning_misconception_id');

        return $target === null ? null : (string) $target;
    }

    /**
     * Every media id the blocks and slides reference (block images and
     * translation audio; slide visuals and narration; every picture of a
     * scene slide's scene, O-16). This is the media closure of a version:
     * learner media authorisation, publish re-checks, hashing, preview and
     * the library all read it.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    public static function mediaIds(array $snapshot): array
    {
        $ids = [];

        foreach ($snapshot['variants'] as $blocks) {
            foreach ($blocks as $block) {
                if ($block['image_media_id'] !== null) {
                    $ids[] = $block['image_media_id'];
                }

                foreach ($block['translations'] as $translation) {
                    if (($translation['audio_media_id'] ?? null) !== null) {
                        $ids[] = $translation['audio_media_id'];
                    }
                }
            }
        }

        foreach ($snapshot['slides'] ?? [] as $slides) {
            foreach ($slides as $slide) {
                foreach ($slide['translations'] as $translation) {
                    if ($translation === null) {
                        continue;
                    }

                    $ids[] = $translation['visual_media_id'];

                    if ($translation['audio_media_id'] !== null) {
                        $ids[] = $translation['audio_media_id'];
                    }

                    if (isset($translation['scene'])) {
                        array_push($ids, ...SceneMedia::ids($translation['scene']));
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * The media closure of a version as a set, for the membership test of a
     * media route (a run's, a teacher's or the library's): the ids of
     * mediaIds(load()). A published or superseded version never changes
     * (its document is frozen at submit and checked by hash at publish), so
     * its closure is remembered by version id and content hash instead of
     * loading the whole lesson, scenes included, for every picture of a
     * deck. Only the closure is remembered: whether the version is
     * withdrawn, who may see it and whether the file is stored are checked on
     * every request by the caller. A version that is not final, or has no
     * hash yet, is read every time.
     *
     * @return array<string, true> media id => true
     */
    public static function mediaIdSet(ContentVersion $version): array
    {
        $read = fn (): array => array_fill_keys(self::mediaIds(self::load($version)), true);
        $final = $version->status === ContentVersionStatus::Published || $version->status === ContentVersionStatus::Superseded;

        if (! $final || $version->document_sha256 === null) {
            return $read();
        }

        return Cache::remember(self::MEDIA_SET_KEY.$version->id.':'.$version->document_sha256, self::MEDIA_SET_SECONDS, $read);
    }

    /**
     * The referenced media rows, by id.
     *
     * @param  array<string, mixed>  $snapshot
     * @return Collection<string, MediaAsset>
     */
    public static function media(array $snapshot): Collection
    {
        $ids = self::mediaIds($snapshot);

        return $ids === [] ? new Collection : MediaAsset::query()->whereKey($ids)->with('uploadedBy')->orderBy('id')->get()->keyBy('id');
    }

    /**
     * The variants that have at least one block or pre-made slide, in the
     * fixed order.
     *
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    public static function nonEmptyVariants(array $snapshot): array
    {
        return array_values(array_filter(Variant::values(), fn (string $variant): bool => ($snapshot['variants'][$variant] ?? []) !== [] || ($snapshot['slides'][$variant] ?? []) !== []));
    }
}
