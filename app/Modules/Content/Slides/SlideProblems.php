<?php

namespace App\Modules\Content\Slides;

use App\Modules\Content\Enums\SlideType;
use App\Modules\Content\Enums\Variant;

/**
 * What keeps the pre-made slides of a version from being submitted (spec
 * §5.3, §5.7, D-185, D-187), from the stored snapshot. Bangla rows are
 * required; once the version has any English, every slide needs an English
 * row and narration exists in both languages or in neither. A slide
 * without Bangla narration needs a hold time. The per-variant deck rules
 * (small steps, refresher limits) are applied by ContentProblems.
 *
 * Interactive scenes (O-16): a scene slide never advances by a timer, so it
 * needs no hold time. Every stored scene is checked again against the
 * current SceneValidator and the scene row's own rules (the poster is the
 * start slide's picture, the alt text the start slide's), so a draft saved
 * under older rules cannot be submitted: `scene_invalid`, with the
 * validator's `reason` code, names the slide and language.
 */
final class SlideProblems
{
    /**
     * Problems that do not depend on a language.
     *
     * @param  array<string, mixed>  $state  ContentProblems::state()
     * @param  callable(string, array<string, string>=): void  $add
     */
    public static function structure(array $state, callable $add): void
    {
        foreach (self::slides($state) as [$variant, $slide]) {
            if ($slide['type'] === SlideType::Scene->value) {
                self::scene($variant, $slide, $add);

                continue;
            }

            if (($slide['translations']['bn']['audio_media_id'] ?? null) === null && $slide['hold_seconds'] === null) {
                $add('slide_hold_missing', ['variant' => $variant, 'slide_id' => $slide['id']]);
            }
        }
    }

    /**
     * The scene of every language row of a scene slide, re-checked.
     *
     * @param  array<string, mixed>  $slide  a SlideSnapshot entry
     * @param  callable(string, array<string, string>=): void  $add
     */
    private static function scene(string $variant, array $slide, callable $add): void
    {
        foreach (['bn', 'en'] as $locale) {
            $row = $slide['translations'][$locale] ?? null;

            if ($row === null) {
                continue;
            }

            $reason = self::sceneReason($row);

            if ($reason !== null) {
                $add('scene_invalid', ['variant' => $variant, 'slide_id' => $slide['id'], 'locale' => $locale, 'reason' => $reason]);
            }
        }
    }

    /**
     * Why a stored scene row is not valid under the current rules (a
     * SceneValidator code, `poster` or `alt` for the row's own rules), or
     * null when it is.
     *
     * @param  array<string, mixed>  $row  a SlideSnapshot language row of a scene slide
     */
    private static function sceneReason(array $row): ?string
    {
        $result = SceneValidator::validate($row['scene'] ?? null);

        if (! $result->ok()) {
            return $result->firstCode();
        }

        $scene = (array) $result->scene;

        if (($row['visual_media_id'] ?? null) !== SceneValidator::posterOf($scene)) {
            return 'poster';
        }

        return ($row['alt'] ?? null) === SceneValidator::altOf($scene) ? null : 'alt';
    }

    /**
     * Text problems in the required locales, and narration parity when
     * English is required.
     *
     * @param  array<string, mixed>  $state
     * @param  list<string>  $locales
     * @param  callable(string, array<string, string>=): void  $add
     */
    public static function text(array $state, array $locales, callable $add): void
    {
        foreach (self::slides($state) as [$variant, $slide]) {
            foreach ($locales as $locale) {
                $row = $slide['translations'][$locale];
                $ids = ['variant' => $variant, 'slide_id' => $slide['id'], 'locale' => $locale];

                if ($row === null && $locale === 'en') {
                    $add('english_incomplete', ['slide_id' => $slide['id'], 'variant' => $variant]);

                    continue;
                }

                if (! self::filled($row['alt'] ?? null)) {
                    $add('slide_alt_missing', $ids);
                }

                if (($row['audio_media_id'] ?? null) !== null && ! self::filled($row['transcript'] ?? null)) {
                    $add('slide_transcript_missing', $ids);
                }
            }

            $bn = $slide['translations']['bn'];
            $en = $slide['translations']['en'];

            if (in_array('en', $locales, true) && $bn !== null && $en !== null
                && ($bn['audio_media_id'] === null) !== ($en['audio_media_id'] === null)) {
                $add('slide_audio_missing', ['variant' => $variant, 'slide_id' => $slide['id'], 'locale' => $bn['audio_media_id'] === null ? 'bn' : 'en']);
            }
        }
    }

    /**
     * Whether any slide has an English row.
     *
     * @param  array<string, mixed>  $state
     */
    public static function hasEnglish(array $state): bool
    {
        foreach (self::slides($state) as [, $slide]) {
            if ($slide['translations']['en'] !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    private static function slides(array $state): array
    {
        $slides = [];

        foreach (Variant::values() as $variant) {
            foreach ($state['slides'][$variant] ?? [] as $slide) {
                $slides[] = [$variant, $slide];
            }
        }

        return $slides;
    }

    private static function filled(mixed $text): bool
    {
        return is_string($text) && $text !== '';
    }
}
