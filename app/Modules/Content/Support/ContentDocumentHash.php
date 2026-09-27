<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Support\Hashing\CanonicalJson;

/**
 * The canonical SHA-256 of a lesson version (spec §5.8, schema
 * `vth.content.v1`). It is stored at submit, recomputed and compared at
 * publish, and then serves as the published content's hash. Row ids never
 * enter it; blocks are identified by lineage and ordered by position. Each
 * translation is the stored body (for audio `{transcript}` only) plus the
 * key `audio` — `{media_id, sha256}` for an audio block, null otherwise —
 * so the audio file is part of the hash but the API's `audio_media_id` is
 * never inside a hashed body. Images are hashed as `{media_id, sha256}`.
 */
final class ContentDocumentHash
{
    public const SCHEMA = 'vth.content.v1';

    /**
     * @param  array<string, mixed>|null  $snapshot  a ContentSnapshot of the version, when already loaded
     */
    public static function forVersion(ContentVersion $version, ?array $snapshot = null): string
    {
        $version->loadMissing('content');
        $snapshot ??= ContentSnapshot::load($version);
        $ids = ContentSnapshot::mediaIds($snapshot);
        $sha256 = $ids === [] ? [] : MediaAsset::query()->whereKey($ids)->pluck('sha256', 'id')->all();

        return self::hash([
            'content_id' => $version->content_id,
            'version_number' => $version->version_number,
            'kind' => $version->content->kind->value,
            'anchor' => $version->anchor->value,
            'curriculum_version_id' => $version->curriculum_version_id,
            'curriculum_topic_id' => $version->curriculum_topic_id,
            'curriculum_exercise_id' => $version->curriculum_exercise_id,
            'page_start' => $version->page_start,
            'page_end' => $version->page_end,
            'estimated_minutes' => $version->estimated_minutes,
            ...$snapshot,
            'media' => $sha256,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input  version fields, a ContentSnapshot and `media` (sha256 by media id)
     */
    public static function hash(array $input): string
    {
        return CanonicalJson::hash(self::document($input));
    }

    /**
     * The canonical document that is hashed.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function document(array $input): array
    {
        $media = (array) ($input['media'] ?? []);
        $ref = fn (?string $id): ?array => $id === null ? null : ['media_id' => $id, 'sha256' => $media[$id] ?? null];
        $variants = [];

        foreach (Variant::values() as $variant) {
            $blocks = array_values((array) ($input['variants'][$variant] ?? []));
            usort($blocks, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

            $variants[$variant] = array_map(fn (array $block): array => [
                'lineage_id' => $block['lineage_id'],
                'type' => $block['type'],
                'settings' => $block['settings'] === [] ? null : $block['settings'],
                'image' => $ref($block['image_media_id'] ?? null),
                'translations' => [
                    'bn' => self::translation($block['translations']['bn'] ?? null, $ref),
                    'en' => self::translation($block['translations']['en'] ?? null, $ref),
                ],
            ], $blocks);
        }

        $concepts = array_values((array) ($input['concepts'] ?? []));
        sort($concepts, SORT_STRING);

        return [
            'schema' => self::SCHEMA,
            'content_id' => $input['content_id'],
            'version_number' => $input['version_number'],
            'kind' => $input['kind'],
            'anchor' => $input['anchor'],
            'curriculum_version_id' => $input['curriculum_version_id'],
            'curriculum_topic_id' => $input['curriculum_topic_id'],
            'curriculum_exercise_id' => $input['curriculum_exercise_id'],
            'page_start' => $input['page_start'],
            'page_end' => $input['page_end'],
            'estimated_minutes' => $input['estimated_minutes'],
            'title' => ['bn' => $input['title']['bn'] ?? null, 'en' => $input['title']['en'] ?? null],
            'summary' => ['bn' => $input['summary']['bn'] ?? null, 'en' => $input['summary']['en'] ?? null],
            'concepts' => $concepts,
            'variants' => $variants,
        ];
    }

    /**
     * @param  array{body: array<string, mixed>, audio_media_id: string|null}|null  $translation
     * @param  callable(string|null): (array{media_id: string, sha256: string|null}|null)  $ref
     * @return array<string, mixed>|null
     */
    private static function translation(?array $translation, callable $ref): ?array
    {
        if ($translation === null) {
            return null;
        }

        $body = $translation['body'];
        unset($body['audio_media_id']);

        return [...$body, 'audio' => $ref($translation['audio_media_id'] ?? null)];
    }
}
