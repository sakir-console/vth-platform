<?php

namespace App\Modules\Learning\Support;

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Http\Resources\DeliveryPresenter;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Support\ContentProblems;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Learning\Models\LearningRun;

/**
 * A run's lesson as the learner receives it (D-147, D-171, spec §8.1):
 * DeliveryPresenter::lesson() of the run's pinned version, each variant
 * with its deck (D-198), every media URL rewritten to the run's media route
 * (L10), and `document_sha256` always null, because after D-153 the
 * document hash commits to the check-question answers. The textbook
 * reference is the placement in the curriculum version the run started
 * under. lesson() keeps only the variants the run has shown.
 */
final class LearnerDelivery
{
    public function __construct(private readonly LessonPlacement $placement) {}

    /**
     * The language the lesson is delivered in (D-137).
     *
     * @param  array<string, mixed>  $snapshot
     */
    public static function locale(ContentVersion $version, array $snapshot, string $requested): string
    {
        return LocaleResolver::lesson(ContentProblems::state($version, $snapshot), $requested)['locale'];
    }

    /**
     * The whole delivery of the pinned version (every non-empty variant).
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function deliver(LearningRun $run, ContentVersion $version, array $snapshot, string $requested): array
    {
        $delivery = DeliveryPresenter::lesson($version, $requested, $this->textbook($run, $version, $requested), fn (MediaAsset $asset): string => self::mediaUrl($run, $asset->id), $snapshot);
        $delivery['document_sha256'] = null;

        return $delivery;
    }

    /**
     * The delivery with only the variants seen so far.
     *
     * @param  array<string, mixed>  $delivery
     * @param  list<string>  $seen
     * @return array<string, mixed>
     */
    public static function seen(array $delivery, array $seen): array
    {
        $delivery['variants'] = array_values(array_filter($delivery['variants'], fn (array $variant): bool => in_array($variant['variant'], $seen, true)));

        return $delivery;
    }

    /**
     * One delivered variant (blocks and deck), or null when it is empty.
     *
     * @param  array<string, mixed>  $delivery
     * @return array<string, mixed>|null
     */
    public static function variant(array $delivery, string $variant): ?array
    {
        foreach ($delivery['variants'] as $entry) {
            if ($entry['variant'] === $variant) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * The minimum reading time of a question-less lesson (spec §6.4): the
     * primary deck's holds, each at least vth.content.slides.hold_min_seconds,
     * capped at vth.learning.read_min_seconds. A scene (O-16) is delivered as
     * one slide that plays a whole deck and has no hold of its own, so it
     * counts as many slides as its scene has, like the same deck as pictures.
     *
     * @param  array<string, mixed>  $delivery
     */
    public static function readMinMs(array $delivery): int
    {
        $floor = (int) config('vth.content.slides.hold_min_seconds') * 1000;
        $total = 0;

        foreach (self::variant($delivery, 'primary')['deck']['slides'] ?? [] as $slide) {
            $steps = ($slide['kind'] ?? null) === 'scene' ? max(1, count((array) ($slide['scene']['slides'] ?? []))) : 1;
            $total += $steps * max((int) $slide['hold_ms'], $floor);
        }

        return min((int) config('vth.learning.read_min_seconds') * 1000, $total);
    }

    public static function mediaUrl(LearningRun $run, string $mediaId): string
    {
        return route('api.v1.institutes.learning.runs.media', [
            'institute' => $run->institute_id,
            'learningRun' => $run->id,
            'mediaAsset' => $mediaId,
        ], false);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function textbook(LearningRun $run, ContentVersion $version, string $requested): ?array
    {
        if ($version->anchor === ContentAnchor::Concept) {
            return null;
        }

        $current = CurriculumVersion::query()->find($run->curriculum_version_id);
        $placement = $current === null ? null : $this->placement->topicPlacements($run->curriculum_id, $current->id, $run->content_id, LessonPlacement::RUN_KINDS)->first();

        if ($current === null || $placement === null) {
            return null;
        }

        $pinned = $version->curriculum_version_id === $current->id;

        return DeliveryPresenter::textbook(
            $current,
            CurriculumTopic::query()->find($placement->topic_id),
            $placement->exercise_id === null ? null : CurriculumExercise::query()->find($placement->exercise_id),
            $pinned ? $version->page_start : null,
            $pinned ? $version->page_end : null,
            $requested,
        );
    }
}
