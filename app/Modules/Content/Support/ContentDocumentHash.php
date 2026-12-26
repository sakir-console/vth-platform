<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Slides\SceneMedia;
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
 *
 * Phase 4 (spec §5.3, D-153): `check_questions` follows `variants` only when
 * the version has a question, and `slides` (all five variants) only when it
 * has a pre-made slide; the SCHEMA is unchanged. Items keep their order,
 * which is the answer of an order question and the pairing of a match.
 *
 * Phase 5 (spec §5.2, D-202): an option gains `learning_misconception_id`
 * only when it is linked, a question `wrong_numbers` (by value) only when
 * it has one, and the document `practice_target` (after `slides`) only
 * when set, so every Phase 3 and Phase 4 hash is unchanged.
 *
 * Interactive scenes (O-16, docs/interactive-slides.md): a slide language row
 * that holds a scene gains `scene` (the stored, normalised scene, hashed as
 * canonical JSON) and `scene_media` (every picture of the scene as
 * `{media_id, sha256}`, sorted by media id), only when it holds one, so a
 * deck without scenes hashes exactly as before (D-153).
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

        $document = [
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

        // Phase 4 (D-153): added only when non-empty, so a document without
        // questions and slides is byte-identical to Phase 3's.
        $questions = is_array($input['check_questions'] ?? null) ? array_values($input['check_questions']) : [];

        if ($questions !== []) {
            $document['check_questions'] = self::questions($questions);
        }

        $slides = is_array($input['slides'] ?? null) ? $input['slides'] : [];
        $hasSlides = false;

        foreach (Variant::values() as $variant) {
            $hasSlides = $hasSlides || ((array) ($slides[$variant] ?? [])) !== [];
        }

        if ($hasSlides) {
            $document['slides'] = self::slides($slides, $ref);
        }

        // Phase 5 (D-202): only when set.
        if (($input['practice_target'] ?? null) !== null) {
            $document['practice_target'] = (string) $input['practice_target'];
        }

        return $document;
    }

    /**
     * @param  list<array<string, mixed>>  $questions  CheckQuestionSnapshot entries
     * @return list<array<string, mixed>>
     */
    private static function questions(array $questions): array
    {
        $byPosition = function (array $rows): array {
            $rows = array_values($rows);
            usort($rows, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

            return $rows;
        };
        $texts = fn (?array $translation, array $keys): ?array => $translation === null ? null
            : array_combine($keys, array_map(fn (string $key): mixed => $translation[$key] ?? null, $keys));

        return array_map(fn (array $question): array => self::withWrongNumbers([
            'lineage_id' => $question['lineage_id'],
            'type' => $question['type'],
            'learning_concept_id' => $question['learning_concept_id'] ?? null,
            'number_answer' => $question['number_answer'] ?? null,
            'translations' => [
                'bn' => $texts($question['translations']['bn'] ?? null, ['prompt', 'explanation', 'hint']),
                'en' => $texts($question['translations']['en'] ?? null, ['prompt', 'explanation', 'hint']),
            ],
            'options' => array_map(fn (array $option): array => self::withMisconception([
                'lineage_id' => $option['lineage_id'],
                'is_correct' => (bool) $option['is_correct'],
                'translations' => [
                    'bn' => $texts($option['translations']['bn'] ?? null, ['text', 'feedback']),
                    'en' => $texts($option['translations']['en'] ?? null, ['text', 'feedback']),
                ],
            ], $option['learning_misconception_id'] ?? null), $byPosition((array) ($question['options'] ?? []))),
            'items' => array_map(fn (array $item): array => [
                'lineage_id' => $item['lineage_id'],
                'translations' => [
                    'bn' => $texts($item['translations']['bn'] ?? null, ['text', 'match_text', 'feedback']),
                    'en' => $texts($item['translations']['en'] ?? null, ['text', 'match_text', 'feedback']),
                ],
            ], $byPosition((array) ($question['items'] ?? []))),
        ], (array) ($question['wrong_numbers'] ?? [])), $byPosition($questions));
    }

    /**
     * An option entry, with its misconception only when linked.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private static function withMisconception(array $entry, ?string $misconceptionId): array
    {
        return $misconceptionId === null ? $entry : [...$entry, 'learning_misconception_id' => $misconceptionId];
    }

    /**
     * A question entry, with its wrong numbers (by value) only when it has
     * one.
     *
     * @param  array<string, mixed>  $entry
     * @param  list<array{value: int, learning_misconception_id: string}>  $wrongNumbers
     * @return array<string, mixed>
     */
    private static function withWrongNumbers(array $entry, array $wrongNumbers): array
    {
        if ($wrongNumbers === []) {
            return $entry;
        }

        usort($wrongNumbers, fn (array $a, array $b): int => (int) $a['value'] <=> (int) $b['value']);

        return [...$entry, 'wrong_numbers' => array_map(fn (array $wrong): array => [
            'value' => (int) $wrong['value'],
            'learning_misconception_id' => (string) $wrong['learning_misconception_id'],
        ], array_values($wrongNumbers))];
    }

    /**
     * @param  array<string, mixed>  $slides  SlideSnapshot entries by variant
     * @param  callable(string|null): (array{media_id: string, sha256: string|null}|null)  $ref
     * @return array<string, list<array<string, mixed>>>
     */
    private static function slides(array $slides, callable $ref): array
    {
        $document = [];
        $texts = fn (?array $translation): ?array => $translation === null ? null : [
            'visual' => $ref($translation['visual_media_id'] ?? null),
            'alt' => $translation['alt'] ?? null,
            'caption' => $translation['caption'] ?? null,
            'transcript' => $translation['transcript'] ?? null,
            'audio' => $ref($translation['audio_media_id'] ?? null),
            ...self::scene($translation['scene'] ?? null, $ref),
        ];

        foreach (Variant::values() as $variant) {
            $rows = array_values((array) ($slides[$variant] ?? []));
            usort($rows, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

            $document[$variant] = array_map(fn (array $slide): array => [
                'lineage_id' => $slide['lineage_id'],
                'type' => $slide['type'],
                'hold_seconds' => $slide['hold_seconds'] ?? null,
                'loop' => (bool) ($slide['loop'] ?? false),
                'still_frame' => $slide['still_frame'] ?? null,
                'translations' => [
                    'bn' => $texts($slide['translations']['bn'] ?? null),
                    'en' => $texts($slide['translations']['en'] ?? null),
                ],
            ], $rows);
        }

        return $document;
    }

    /**
     * The `scene` and `scene_media` entries of a slide language row, empty
     * when the row holds no scene.
     *
     * @param  array<string, mixed>|null  $scene
     * @param  callable(string|null): (array{media_id: string, sha256: string|null}|null)  $ref
     * @return array<string, mixed>
     */
    private static function scene(?array $scene, callable $ref): array
    {
        if ($scene === null) {
            return [];
        }

        $ids = SceneMedia::ids($scene);
        sort($ids, SORT_STRING);

        return ['scene' => $scene, 'scene_media' => array_map($ref, $ids)];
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
