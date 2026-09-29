<?php

namespace App\Modules\Content\Slides;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Checks\CheckQuestionDocument;
use App\Modules\Content\Enums\SlideType;
use App\Modules\Content\Enums\Variant;

/**
 * The pre-made slides of a document input (`ContentDocumentInput.slides`,
 * spec §5.1, D-185, D-187) after the rules that need no database. When the
 * key is present, all five variant keys must be present lists: a missing
 * key never means "none" or "unchanged". A slide language always carries
 * its visual, so it is never normalised away. A variant that has blocks in
 * the document cannot have slides too (`variant_mixed`).
 */
final class SlideDocument
{
    private const SLIDE_KEYS = ['id', 'type', 'hold_seconds', 'loop', 'still_frame', 'translations'];

    private const TEXT_KEYS = ['visual_media_id', 'alt', 'caption', 'transcript', 'audio_media_id'];

    /**
     * @param  array<string, bool>  $withBlocks  whether each variant has blocks in the document
     * @param  array<string, list<string>>  $errors
     * @return array<string, list<array<string, mixed>>> slides by variant, each in position order
     */
    public static function parse(mixed $input, array $withBlocks, array &$errors): array
    {
        $slides = array_fill_keys(Variant::values(), []);

        if (! CheckQuestionDocument::isObject($input)) {
            $errors['slides'][] = BlockSchema::message('array', 'slides');

            return $slides;
        }

        foreach (array_keys($input) as $key) {
            if (! in_array($key, Variant::values(), true)) {
                $errors['slides.'.$key][] = (string) __('content.validation.unknown_key');
            }
        }

        $limits = (array) config('vth.content.slides');
        $seen = ['slide' => []];
        $total = 0;

        foreach (Variant::values() as $variant) {
            $path = "slides.{$variant}";

            if (! array_key_exists($variant, $input)) {
                $errors[$path][] = BlockSchema::message('required', 'slides');

                continue;
            }

            $list = $input[$variant];

            if (! is_array($list) || ! array_is_list($list)) {
                $errors[$path][] = BlockSchema::message('list', 'slides');

                continue;
            }

            if (count($list) > (int) $limits['max_per_variant']) {
                $errors[$path][] = BlockSchema::message('max.array', 'slides', ['max' => (int) $limits['max_per_variant']]);

                continue;
            }

            $total += count($list);

            if ($list !== [] && ($withBlocks[$variant] ?? false)) {
                $errors[$path][] = (string) __('content.validation.variant_mixed');
            }

            foreach ($list as $index => $slide) {
                $parsed = self::slide($slide, "{$path}.{$index}", $limits, $seen, $errors);

                if ($parsed !== null) {
                    $slides[$variant][] = [...$parsed, 'variant' => $variant, 'position' => $index + 1];
                }
            }
        }

        if ($total > (int) $limits['max_per_version'] && ! isset($errors['slides'])) {
            $errors['slides'][] = BlockSchema::message('max.array', 'slides', ['max' => (int) $limits['max_per_version']]);
        }

        return $slides;
    }

    /**
     * @param  array<string, mixed>  $limits
     * @param  array<string, array<string, true>>  $seen
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>|null
     */
    private static function slide(mixed $slide, string $path, array $limits, array &$seen, array &$errors): ?array
    {
        if (! CheckQuestionDocument::isObject($slide)) {
            $errors[$path][] = BlockSchema::message('array', 'slides');

            return null;
        }

        CheckQuestionDocument::keys($slide, self::SLIDE_KEYS, $path, $errors);
        $id = CheckQuestionDocument::id($slide, $path, 'slide', $seen, $errors);
        $type = is_string($slide['type'] ?? null) ? SlideType::tryFrom($slide['type']) : null;

        if ($type === null) {
            $errors[$path.'.type'][] = BlockSchema::message(array_key_exists('type', $slide) ? 'in' : 'required', 'type');

            return null;
        }

        $hold = $slide['hold_seconds'] ?? null;
        $min = (int) $limits['hold_min_seconds'];
        $max = (int) $limits['hold_max_seconds'];

        if ($hold !== null && (! is_int($hold) || $hold < $min || $hold > $max)) {
            $errors[$path.'.hold_seconds'][] = is_int($hold)
                ? BlockSchema::message('between.numeric', 'hold_seconds', ['min' => $min, 'max' => $max])
                : BlockSchema::message('integer', 'hold_seconds');
            $hold = null;
        }

        $loop = $slide['loop'] ?? false;

        if (! is_bool($loop)) {
            $errors[$path.'.loop'][] = BlockSchema::message('boolean', 'loop');
            $loop = false;
        }

        $still = $slide['still_frame'] ?? null;

        if ($still !== null && ! in_array($still, ['first', 'last'], true)) {
            $errors[$path.'.still_frame'][] = BlockSchema::message('in', 'still_frame');
            $still = null;
        }

        if ($type === SlideType::Image) {
            if ($loop) {
                $errors[$path.'.loop'][] = (string) __('content.validation.slide_lottie_only');
                $loop = false;
            }

            if ($still !== null) {
                $errors[$path.'.still_frame'][] = (string) __('content.validation.slide_lottie_only');
                $still = null;
            }
        } elseif ($still === null && ! isset($errors[$path.'.still_frame'])) {
            $errors[$path.'.still_frame'][] = BlockSchema::message('required', 'still_frame');
        }

        $translations = CheckQuestionDocument::translations($slide, $path, $errors, function (mixed $body, string $localePath) use ($limits, &$errors): ?array {
            return self::texts($body, $localePath, $limits, $errors);
        });

        return [
            'id' => $id,
            'type' => $type,
            'hold_seconds' => $hold,
            'loop' => $loop,
            'still_frame' => $still,
            'translations' => $translations,
            'path' => $path,
        ];
    }

    /**
     * @param  array<string, mixed>  $limits
     * @param  array<string, list<string>>  $errors
     * @return array{visual_media_id: string|null, alt: string|null, caption: string|null, transcript: string|null, audio_media_id: string|null}|null
     */
    private static function texts(mixed $body, string $path, array $limits, array &$errors): ?array
    {
        if (! CheckQuestionDocument::isObject($body)) {
            $errors[$path][] = BlockSchema::message('array', 'translations');

            return null;
        }

        CheckQuestionDocument::keys($body, self::TEXT_KEYS, $path, $errors);

        $visual = $body['visual_media_id'] ?? null;

        if (! is_string($visual) || $visual === '') {
            $errors[$path.'.visual_media_id'][] = BlockSchema::message('required', 'visual_media_id');
            $visual = null;
        } elseif (! CheckQuestionDocument::isUlid($visual)) {
            $errors[$path.'.visual_media_id'][] = BlockSchema::message('ulid', 'visual_media_id');
            $visual = null;
        }

        $audio = $body['audio_media_id'] ?? null;

        if ($audio !== null && (! is_string($audio) || ! CheckQuestionDocument::isUlid($audio))) {
            $errors[$path.'.audio_media_id'][] = BlockSchema::message('ulid', 'audio_media_id');
            $audio = null;
        }

        $transcript = CheckQuestionDocument::text($body, 'transcript', (int) $limits['transcript_max'], $path, $errors);

        if ($transcript !== null && $audio === null && ! isset($errors[$path.'.audio_media_id'])) {
            $errors[$path.'.transcript'][] = (string) __('content.validation.slide_transcript_without_audio');
        }

        return [
            'visual_media_id' => $visual === null ? null : strtolower($visual),
            'alt' => CheckQuestionDocument::text($body, 'alt', (int) $limits['alt_max'], $path, $errors),
            'caption' => CheckQuestionDocument::text($body, 'caption', (int) $limits['caption_max'], $path, $errors),
            'transcript' => $transcript,
            'audio_media_id' => $audio === null ? null : strtolower($audio),
        ];
    }
}
