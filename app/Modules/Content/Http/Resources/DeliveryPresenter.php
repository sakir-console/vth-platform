<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Slides\SlideDeck;
use App\Modules\Content\Slides\SlideTiming;
use App\Modules\Content\Support\ContentProblems;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumOutline;
use Closure;
use Illuminate\Support\Collection;

/**
 * The LessonDelivery shape (spec §7): one lesson in one language, as the
 * Studio preview and the institute library show it. Pinned signatures, so
 * that the library (B6) uses it unchanged:
 *
 * - lesson(): the lesson's language comes from LocaleResolver (the request
 *   locale when the version is complete in it, otherwise Bangla); `textbook`
 *   is built by the caller (the preview passes the version's own pin, the
 *   library the placement in the current curriculum version) and media URLs
 *   come from the caller's closure. A draft that is not complete yet
 *   delivers '' for missing required text and null for document_sha256.
 * - textbook(): the textbook reference, with titles in the curriculum
 *   version's own resolved language.
 *
 * Text is plain text; clients render it as text, never as HTML.
 *
 * Phase 4 (spec §5.8, D-198): every delivered variant carries its `deck`.
 * A block variant keeps its blocks and gets a deck generated from them
 * (SlideDeck::fromBlocks); a variant with pre-made slides is emitted with
 * `blocks: []` and its slides in the resolved language, when at least one
 * slide can be shown. Delivered media carry `duration_ms`. Check questions
 * are never part of a delivery.
 */
final class DeliveryPresenter
{
    /**
     * @param  array<string, mixed>|null  $textbook  a built LessonDelivery.textbook, or null for a concept-anchored lesson
     * @param  Closure(MediaAsset): string  $mediaUrl
     * @param  array<string, mixed>|null  $snapshot  a ContentSnapshot of the version, when already loaded
     * @return array<string, mixed>
     */
    public static function lesson(ContentVersion $version, string $requestedLocale, ?array $textbook, Closure $mediaUrl, ?array $snapshot = null): array
    {
        $version->loadMissing('content');
        $snapshot ??= ContentSnapshot::load($version);
        $resolved = LocaleResolver::lesson(ContentProblems::state($version, $snapshot), $requestedLocale);
        $locale = $resolved['locale'];
        $media = ContentSnapshot::media($snapshot);
        $variants = [];
        $timing = SlideTiming::fromConfig();

        foreach (Variant::values() as $variant) {
            $blocks = [];

            foreach ($snapshot['variants'][$variant] as $block) {
                $delivered = self::block($block, $locale, $media, $mediaUrl);

                if ($delivered !== null) {
                    $blocks[] = $delivered;
                }
            }

            if ($blocks !== []) {
                $variants[] = ['variant' => $variant, 'blocks' => $blocks, 'deck' => [
                    'source' => 'blocks',
                    'slides' => array_map(fn ($slide): array => $slide->toArray(), SlideDeck::fromBlocks($blocks, $timing)),
                ]];

                continue;
            }

            $slides = SlideDeck::fromSlides(array_values($snapshot['slides'][$variant] ?? []), $locale, $media, $mediaUrl);

            if ($slides !== []) {
                $variants[] = ['variant' => $variant, 'blocks' => [], 'deck' => ['source' => 'slides', 'slides' => $slides]];
            }
        }

        return [
            'content_id' => $version->content_id,
            'version_id' => $version->id,
            'version_number' => $version->version_number,
            'document_sha256' => $version->document_sha256,
            'kind' => $version->content->kind->value,
            'anchor' => $version->anchor->value,
            'locale' => $locale,
            'available_locales' => $resolved['available_locales'],
            'title' => $snapshot['title'][$locale] ?? '',
            'summary' => $snapshot['summary'][$locale] ?? null,
            'estimated_minutes' => $version->estimated_minutes,
            'published_at' => $version->published_at?->toIso8601String(),
            'textbook' => $textbook,
            'concepts' => array_map(fn (array $concept): array => [
                'learning_concept_id' => $concept['learning_concept_id'],
                'key' => $concept['key'],
                'name' => LocaleResolver::pick($concept['name'], $locale) ?? '',
            ], ContentPresenter::concepts($snapshot['concepts'], $version->curriculum_version_id)),
            'variants' => $variants,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function textbook(CurriculumVersion $version, ?CurriculumTopic $topic, ?CurriculumExercise $exercise, ?int $pageStart, ?int $pageEnd, string $requestedLocale): array
    {
        $outline = CurriculumOutline::load($version);
        $locale = LocaleResolver::curriculum($outline, $requestedLocale)['locale'];
        $chapter = null;
        $topicTitle = null;

        foreach ($outline['chapters'] as $candidate) {
            foreach ($candidate['topics'] as $node) {
                if ($topic !== null && $node['id'] === $topic->id) {
                    $chapter = $candidate;
                    $topicTitle = $node['title'];
                }
            }
        }

        return [
            'curriculum_version_id' => $version->id,
            'textbook_title' => LocaleResolver::pick($outline['textbook_title'], $locale) ?? '',
            'textbook_edition' => $version->textbook_edition,
            'section_term' => $version->section_term->value,
            'chapter' => $chapter === null ? null : ['number' => $chapter['number'], 'title' => LocaleResolver::pick($chapter['title'], $locale) ?? ''],
            'topic' => $topic === null ? null : [
                'id' => $topic->id,
                'lineage_id' => $topic->lineage_id,
                'title' => LocaleResolver::pick($topicTitle ?? [], $locale) ?? '',
                'page_start' => $topic->page_start,
                'page_end' => $topic->page_end,
            ],
            'exercise' => $exercise === null ? null : ['id' => $exercise->id, 'page_number' => $exercise->page_number, 'label' => $exercise->label],
            'page_start' => $pageStart,
            'page_end' => $pageEnd,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function media(MediaAsset $asset, Closure $mediaUrl): array
    {
        return [
            'id' => $asset->id,
            'kind' => $asset->kind->value,
            'mime_type' => $asset->mime_type,
            'size_bytes' => $asset->size_bytes,
            'width' => $asset->width,
            'height' => $asset->height,
            'duration_ms' => $asset->duration_ms,
            'url' => $mediaUrl($asset),
        ];
    }

    /**
     * A DeliveredBlock in the lesson's language, or null for an audio block
     * that has no narration yet (an incomplete draft).
     *
     * @param  array<string, mixed>  $block  a ContentSnapshot block
     * @param  Collection<string, MediaAsset>  $media
     * @param  Closure(MediaAsset): string  $mediaUrl
     * @return array<string, mixed>|null
     */
    private static function block(array $block, string $locale, Collection $media, Closure $mediaUrl): ?array
    {
        $translation = $block['translations'][$locale];
        $body = $translation['body'] ?? [];
        $base = ['id' => $block['id'], 'lineage_id' => $block['lineage_id'], 'type' => $block['type']];
        $text = fn (string $key): string => is_string($body[$key] ?? null) ? $body[$key] : '';

        return match (BlockType::from($block['type'])) {
            BlockType::Heading => [...$base, 'text' => $text('text')],
            BlockType::Paragraph => [...$base, 'spans' => array_values((array) ($body['spans'] ?? []))],
            BlockType::Steps => [...$base, 'items' => array_values((array) ($body['items'] ?? []))],
            BlockType::Example => [...$base, 'problem' => $text('problem'), 'steps' => array_values((array) ($body['steps'] ?? [])), 'answer' => $body['answer'] ?? null],
            BlockType::Image => self::withMedia($media->get((string) $block['image_media_id']), $mediaUrl, [
                ...$base,
                'decorative' => ($block['settings']['decorative'] ?? false) === true,
                'alt' => $text('alt'),
                'caption' => $body['caption'] ?? null,
            ]),
            BlockType::Audio => self::withMedia(
                $media->get((string) ($translation['audio_media_id'] ?? $block['translations'][LocaleResolver::FALLBACK]['audio_media_id'] ?? '')),
                $mediaUrl,
                [...$base, 'transcript' => $text('transcript')],
            ),
            BlockType::Callout => [...$base, 'tone' => (string) ($block['settings']['tone'] ?? 'tip'), 'text' => $text('text')],
        };
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  Closure(MediaAsset): string  $mediaUrl
     * @return array<string, mixed>|null
     */
    private static function withMedia(?MediaAsset $asset, Closure $mediaUrl, array $block): ?array
    {
        return $asset === null ? null : [...$block, 'media' => self::media($asset, $mediaUrl)];
    }
}
