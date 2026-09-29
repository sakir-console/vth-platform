<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Checks\CheckQuestionProblems;
use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\CalloutTone;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Slides\SlideProblems;
use Illuminate\Support\Facades\DB;

/**
 * What keeps a lesson version from being submitted or published (spec §5.5
 * "Submit problems" and the per-variant rules). Computed from the stored
 * document (a ContentSnapshot) and the version row; drafts show them on
 * every read. Bangla is always required. English is all-or-nothing: once
 * any English text or narration exists in the version, everything Bangla
 * requires needs English too, including the narration of every audio block.
 * The list is capped; the count is the total.
 *
 * Phase 4 (spec §5.3): check questions (CheckQuestionProblems) and pre-made
 * slides (SlideProblems) add their problems. A variant is either a block
 * variant or a slide variant: the Phase 3 block rules apply to block
 * variants only, and a small-steps slide deck needs at least two slides.
 */
final class ContentProblems
{
    public const CAP = 50;

    /**
     * @param  array<string, mixed>|null  $snapshot  a ContentSnapshot of the version, when already loaded
     * @param  bool  $lockCurrent  a writer under the curricula lock: read the current curriculum version with a locking read
     * @return array{problems: list<array<string, string>>, problem_count: int}
     */
    public static function forVersion(ContentVersion $version, ?array $snapshot = null, bool $lockCurrent = false): array
    {
        return self::of(self::state($version, $snapshot ?? ContentSnapshot::load($version), $lockCurrent));
    }

    /**
     * Whether the version has every text Bangla requires in the locale
     * (spec §5.10 "complete in en"). Bangla is judged the same way.
     *
     * @param  array<string, mixed>  $state
     */
    public static function completeIn(array $state, string $locale): bool
    {
        $problems = [];
        $add = function (string $code, array $ids = []) use (&$problems): void {
            $problems[] = ['code' => $code, ...$ids];
        };

        self::textProblems($state, [$locale], $add);

        return $problems === [];
    }

    /**
     * The inputs of the problem rules for a stored version. A writer that
     * holds the curricula lock passes `$lockCurrent`, so the current
     * curriculum version is the one committed now, not the one in the
     * transaction's snapshot (AnchorMapper::current()).
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function state(ContentVersion $version, array $snapshot, bool $lockCurrent = false): array
    {
        $version->loadMissing('content');
        $topic = $version->curriculum_topic_id === null ? null
            : DB::table('curriculum_topics')->where('id', $version->curriculum_topic_id)->first(['page_start', 'page_end']);
        $exercisePage = $version->curriculum_exercise_id === null ? null
            : DB::table('curriculum_exercises')->where('id', $version->curriculum_exercise_id)->value('page_number');
        $current = AnchorMapper::current($version->curriculum_id, $lockCurrent)?->id;

        return [
            ...$snapshot,
            'kind' => $version->content->kind->value,
            'anchor' => $version->anchor->value,
            'page_start' => $version->page_start,
            'page_end' => $version->page_end,
            'estimated_minutes' => $version->estimated_minutes,
            'topic_pages' => $topic === null ? null : ['page_start' => self::int($topic->page_start), 'page_end' => self::int($topic->page_end)],
            'exercise_page' => self::int($exercisePage),
            'pinned_curriculum_version_id' => $version->curriculum_version_id,
            'current_curriculum_version_id' => $current === null ? null : (string) $current,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{problems: list<array<string, string>>, problem_count: int}
     */
    public static function of(array $state): array
    {
        $problems = [];
        $add = function (string $code, array $ids = []) use (&$problems): void {
            $problems[] = ['code' => $code, ...$ids];
        };

        $variants = $state['variants'];
        $refresher = $state['kind'] === ContentKind::Refresher->value;

        if (($state['title']['bn'] ?? null) === null) {
            $add('title_missing');
        }

        if (($state['concepts'] ?? []) === []) {
            $add('concepts_required');
        }

        if ($state['anchor'] === ContentAnchor::Topic->value && self::pagesOutsideTopic($state)) {
            $add('pages_outside_topic');
        }

        $slides = (array) ($state['slides'] ?? []);
        $primary = $variants[Variant::Primary->value] ?? [];
        $primarySlides = $slides[Variant::Primary->value] ?? [];

        if ($primary === [] && $primarySlides === []) {
            $add('primary_variant_empty');
        } elseif ($primary !== [] && ! self::hasType($primary, [BlockType::Paragraph, BlockType::Steps, BlockType::Example])) {
            $add('primary_variant_not_explaining');
        }

        if (! $refresher) {
            foreach (Variant::cases() as $variant) {
                $blocks = $variants[$variant->value] ?? [];
                $deck = $slides[$variant->value] ?? [];

                if ($variant !== Variant::Primary && $blocks !== [] && ! self::variantMet($variant, $blocks)) {
                    $add('variant_requirement_unmet', ['variant' => $variant->value]);
                } elseif ($variant === Variant::SmallSteps && $blocks === [] && $deck !== [] && count($deck) < (int) config('vth.content.slides.small_steps_min', 2)) {
                    $add('variant_requirement_unmet', ['variant' => $variant->value]);
                }
            }
        }

        CheckQuestionProblems::counts($state, $add);
        CheckQuestionProblems::structure($state, $add);
        SlideProblems::structure($state, $add);

        $locales = self::hasEnglish($state) ? ['bn', 'en'] : ['bn'];

        if (in_array('en', $locales, true) && ($state['title']['en'] ?? null) === null) {
            $add('english_incomplete');
        }

        self::textProblems($state, $locales, $add);

        if ($refresher) {
            foreach (Variant::cases() as $variant) {
                if ($variant !== Variant::Primary && (($variants[$variant->value] ?? []) !== [] || ($slides[$variant->value] ?? []) !== [])) {
                    $add('refresher_variants_not_allowed');

                    break;
                }
            }

            if (count($primary) > (int) config('vth.content.refresher_max_blocks', 12) || count($primarySlides) > (int) config('vth.content.slides.refresher_max', 12)) {
                $add('refresher_too_long');
            }

            $minutes = $state['estimated_minutes'];

            if ($minutes === null || $minutes < 1 || $minutes > (int) config('vth.content.refresher_max_minutes', 5)) {
                $add('refresher_minutes_required');
            }
        }

        if ($state['pinned_curriculum_version_id'] !== $state['current_curriculum_version_id']) {
            $add('curriculum_outdated');
        }

        return ['problems' => array_slice($problems, 0, self::CAP), 'problem_count' => count($problems)];
    }

    /**
     * Whether any English text or narration exists in the version.
     *
     * @param  array<string, mixed>  $state
     */
    public static function hasEnglish(array $state): bool
    {
        if (($state['title']['en'] ?? null) !== null || ($state['summary']['en'] ?? null) !== null) {
            return true;
        }

        foreach ($state['variants'] as $blocks) {
            foreach ($blocks as $block) {
                if ($block['translations']['en'] !== null) {
                    return true;
                }
            }
        }

        if (CheckQuestionProblems::hasEnglish($state) || SlideProblems::hasEnglish($state)) {
            return true;
        }

        return false;
    }

    /**
     * Block text problems for the required locales. A missing Bangla text
     * or alternative text is reported per block; a block with no English at
     * all is `english_incomplete`. Audio is reported as `audio_missing` when
     * the language has no row (the row carries the narration) and as
     * `transcript_missing` when the row has no transcript.
     *
     * @param  array<string, mixed>  $state
     * @param  list<string>  $locales
     * @param  callable(string, array<string, string>=): void  $add
     */
    private static function textProblems(array $state, array $locales, callable $add): void
    {
        if (in_array('en', $locales, true) && $locales === ['en'] && ($state['title']['en'] ?? null) === null) {
            $add('english_incomplete');
        }

        foreach (Variant::values() as $variant) {
            foreach ($state['variants'][$variant] ?? [] as $block) {
                $type = BlockType::from($block['type']);
                $ids = ['variant' => $variant, 'block_id' => $block['id']];

                foreach ($locales as $locale) {
                    $translation = $block['translations'][$locale];

                    if ($type === BlockType::Audio) {
                        if ($translation === null) {
                            $add('audio_missing', [...$ids, 'locale' => $locale]);
                        } elseif (BlockSchema::missing($type, $block['settings'], $translation['body']) !== null) {
                            $add('transcript_missing', [...$ids, 'locale' => $locale]);
                        }

                        continue;
                    }

                    if ($translation === null && $locale === 'en') {
                        if (BlockSchema::requiresText($type, $block['settings'])) {
                            $add('english_incomplete', ['block_id' => $block['id'], 'variant' => $variant]);
                        }

                        continue;
                    }

                    $missing = BlockSchema::missing($type, $block['settings'], $translation['body'] ?? null);

                    if ($missing !== null) {
                        $add($missing, [...$ids, 'locale' => $locale]);
                    }
                }
            }
        }

        SlideProblems::text($state, $locales, $add);
        CheckQuestionProblems::text($state, $locales, $add);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function pagesOutsideTopic(array $state): bool
    {
        $start = $state['page_start'];
        $end = $state['page_end'];
        $topic = $state['topic_pages'];

        if ($start === null || $end === null) {
            return false;
        }

        if ($topic !== null && $topic['page_start'] !== null && $topic['page_end'] !== null
            && ($start < $topic['page_start'] || $end > $topic['page_end'])) {
            return true;
        }

        $exercise = $state['exercise_page'];

        return $exercise !== null && ($exercise < $start || $exercise > $end);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    private static function variantMet(Variant $variant, array $blocks): bool
    {
        foreach ($blocks as $block) {
            $met = match ($variant) {
                Variant::SimplerWords => $block['type'] === BlockType::Paragraph->value,
                Variant::Drawing => $block['type'] === BlockType::Image->value && ($block['settings']['decorative'] ?? false) === false,
                Variant::RealLife => $block['type'] === BlockType::Example->value
                    || ($block['type'] === BlockType::Callout->value && ($block['settings']['tone'] ?? null) === CalloutTone::RealLife->value),
                Variant::SmallSteps => $block['type'] === BlockType::Steps->value
                    && count((array) ($block['translations']['bn']['body']['items'] ?? [])) >= 2,
                Variant::Primary => true,
            };

            if ($met) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<BlockType>  $types
     */
    private static function hasType(array $blocks, array $types): bool
    {
        $values = array_map(fn (BlockType $type): string => $type->value, $types);

        foreach ($blocks as $block) {
            if (in_array($block['type'], $values, true)) {
                return true;
            }
        }

        return false;
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
