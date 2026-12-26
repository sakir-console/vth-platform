<?php

namespace App\Modules\Content\Slides;

use App\Modules\Content\Http\Resources\DeliveryPresenter;
use App\Modules\Content\Models\MediaAsset;
use Closure;
use Illuminate\Support\Collection;
use Normalizer;

/**
 * The decks of delivered variants (spec §5.8, D-186, D-198).
 *
 * fromBlocks() generates a deck from a variant's delivered blocks by an
 * exact, locale-independent rule, walking the blocks in order:
 *
 * - a block starts a new slide when there is no current slide, when it is
 *   a heading, when it is an audio block and the slide already has
 *   narration, when it is an image and the slide already holds an image,
 *   or when it is any other content block and the slide already holds the
 *   maximum number of content blocks;
 * - a heading becomes the slide's title (its first block), an audio block
 *   its narration, anything else a content block;
 * - slides are numbered from 1; a slide's key is its first block's lineage;
 * - its hold counts the code points (NFC) of the visible text: heading,
 *   spans, steps items, an example's problem, steps and answer, image
 *   captions and callouts (never alt text or transcripts), plus the images.
 *
 * It is pure: no configuration, no clock and no database (SlideTiming is
 * built by the caller). fromSlides() presents pre-made slides in the
 * resolved language.
 *
 * An interactive scene (O-16) is delivered as one slide
 * `{kind: 'scene', alt, scene}` where `scene` is the stored scene plus
 * `media`, the DeliveredMedia of every picture it names (the same shape in
 * the learner delivery, the preview and both library lessons, D-198). It
 * has no timer: `hold_ms` is 0 and the player never advances by itself.
 */
final class SlideDeck
{
    /**
     * @param  list<array<string, mixed>>  $deliveredBlocks  DeliveredBlocks in position order, already in the delivered language
     * @return list<GeneratedSlide>
     */
    public static function fromBlocks(array $deliveredBlocks, SlideTiming $timing): array
    {
        $slides = [];
        $current = null;

        foreach ($deliveredBlocks as $block) {
            $type = (string) ($block['type'] ?? '');
            $isAudio = $type === 'audio';
            $isImage = $type === 'image';

            $starts = $current === null
                || $type === 'heading'
                || ($isAudio && $current['narration'] !== null)
                || ($isImage && $current['images'] > 0)
                || (! $isAudio && $type !== 'heading' && $current['content'] >= $timing->maxContentBlocks);

            if ($starts) {
                if ($current !== null) {
                    $slides[] = $current;
                }

                $current = ['key' => (string) $block['lineage_id'], 'blocks' => [], 'narration' => null, 'content' => 0, 'images' => 0, 'chars' => 0];
            }

            if ($isAudio) {
                $current['narration'] = (string) $block['lineage_id'];

                continue;
            }

            $current['blocks'][] = (string) $block['lineage_id'];
            $current['chars'] += self::chars($block);

            if ($type !== 'heading') {
                $current['content']++;
            }

            if ($isImage) {
                $current['images']++;
            }
        }

        if ($current !== null) {
            $slides[] = $current;
        }

        return array_map(fn (array $slide, int $index): GeneratedSlide => new GeneratedSlide(
            $index + 1,
            $slide['key'],
            $timing->holdMs($slide['chars'], $slide['images']),
            $slide['blocks'],
            $slide['narration'],
        ), $slides, array_keys($slides));
    }

    /**
     * Pre-made slides in the resolved language: a slide without a row in
     * that language (an incomplete draft) or without its visual is left
     * out, and the rest are numbered from 1. The hold is `hold_seconds`
     * (0 = until the narration ends), except that a non-looping Lottie
     * holds at least as long as its animation.
     *
     * @param  list<array<string, mixed>>  $snapshotSlides  SlideSnapshot entries of one variant, by position
     * @param  Collection<string, MediaAsset>  $media
     * @param  Closure(MediaAsset): string  $mediaUrl
     * @return list<array<string, mixed>>
     */
    public static function fromSlides(array $snapshotSlides, string $locale, Collection $media, Closure $mediaUrl): array
    {
        $deck = [];

        foreach ($snapshotSlides as $slide) {
            $row = $slide['translations'][$locale] ?? null;
            $visual = $row === null ? null : $media->get((string) $row['visual_media_id']);

            if ($row === null || $visual === null) {
                continue;
            }

            if ($slide['type'] === 'scene') {
                $scene = self::scene($row['scene'] ?? null, $media, $mediaUrl);

                if ($scene !== null) {
                    $deck[] = [
                        'kind' => 'scene',
                        'index' => count($deck) + 1,
                        'key' => $slide['lineage_id'],
                        'hold_ms' => 0,
                        'alt' => (string) ($row['alt'] ?? ''),
                        'scene' => $scene,
                    ];
                }

                continue;
            }

            $audio = $row['audio_media_id'] === null ? null : $media->get((string) $row['audio_media_id']);
            $lottie = $slide['type'] === 'lottie';
            $hold = ((int) ($slide['hold_seconds'] ?? 0)) * 1000;

            if ($lottie && ! $slide['loop']) {
                $hold = max($hold, (int) ($visual->duration_ms ?? 0));
            }

            $delivered = [
                'kind' => $slide['type'],
                'index' => count($deck) + 1,
                'key' => $slide['lineage_id'],
                'hold_ms' => $hold,
                'alt' => (string) ($row['alt'] ?? ''),
                'caption' => $row['caption'],
                'transcript' => $row['transcript'],
                'visual' => DeliveryPresenter::media($visual, $mediaUrl),
                'narration' => $audio === null ? null : DeliveryPresenter::media($audio, $mediaUrl),
            ];

            if ($lottie) {
                $delivered['loop'] = (bool) $slide['loop'];
                $delivered['still_frame'] = (string) $slide['still_frame'];
            }

            $deck[] = $delivered;
        }

        return $deck;
    }

    /**
     * A stored scene with its pictures resolved: `media` maps every picture
     * id to its DeliveredMedia. Null (the slide is left out) when the scene
     * is missing or names a picture that cannot be shown.
     *
     * @param  array<string, mixed>|null  $scene
     * @param  Collection<string, MediaAsset>  $media
     * @param  Closure(MediaAsset): string  $mediaUrl
     * @return array<string, mixed>|null
     */
    private static function scene(?array $scene, Collection $media, Closure $mediaUrl): ?array
    {
        if ($scene === null) {
            return null;
        }

        $delivered = [];

        foreach (SceneMedia::ids($scene) as $id) {
            $asset = $media->get($id);

            if ($asset === null) {
                return null;
            }

            $delivered[$id] = DeliveryPresenter::media($asset, $mediaUrl);
        }

        return [...$scene, 'media' => $delivered];
    }

    /**
     * The visible characters of a delivered block (code points, NFC).
     *
     * @param  array<string, mixed>  $block
     */
    public static function chars(array $block): int
    {
        $texts = match ((string) ($block['type'] ?? '')) {
            'heading', 'callout' => [$block['text'] ?? null],
            'paragraph' => array_map(fn (mixed $span): mixed => is_array($span) ? ($span['text'] ?? null) : null, (array) ($block['spans'] ?? [])),
            'steps' => (array) ($block['items'] ?? []),
            'example' => [$block['problem'] ?? null, ...((array) ($block['steps'] ?? [])), $block['answer'] ?? null],
            'image' => [$block['caption'] ?? null],
            default => [],
        };

        $chars = 0;

        foreach ($texts as $text) {
            if (is_string($text) && $text !== '') {
                $chars += mb_strlen(Normalizer::normalize($text, Normalizer::FORM_C) ?: $text, 'UTF-8');
            }
        }

        return $chars;
    }
}
