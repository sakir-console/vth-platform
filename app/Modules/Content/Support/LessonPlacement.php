<?php

namespace App\Modules\Content\Support;

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentVersionStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where published lessons are shown under a curriculum version (spec §5.9).
 * For curriculum C and a curriculum version V of C, the placed lessons are
 * the published content versions of C that are:
 *
 * (a) topic-anchored, where a topic of V has the same lineage as the
 *     version's pinned topic. The lesson shows under that topic of V; the
 *     exercise only if V's topic has an exercise with the same lineage
 *     (with V's page and label); the lesson's own pages only when its pin
 *     is V.
 * (b) concept-anchored, where one or more of its concepts is in V. The
 *     lesson shows under each such concept.
 *
 * Drafts, versions in review, superseded, withdrawn and discarded versions
 * are never placed. V is normally the current version; the usage report
 * also evaluates a candidate version. Reads take no locks.
 *
 * Phase 5 (spec §5.2, D-203): every method takes the content kinds it
 * places, defaulting to lessons and refreshers, so the learner tree, the
 * library, probes and learner material never see a practice set or a
 * question set. Only the callers of spec §5.2 pass another list.
 */
final class LessonPlacement
{
    /** Lessons and refreshers: every Phase 3 and Phase 4 caller. */
    public const LESSON_KINDS = ['lesson', 'refresher'];

    /** Contents a learning run may play (run usability and delivery). */
    public const RUN_KINDS = ['lesson', 'refresher', 'practice'];

    /** Practice sets (practice material). */
    public const PRACTICE_KINDS = ['practice'];

    /** Question sets (the question bank; never shown to learners). */
    public const BANK_KINDS = ['question_set'];

    /** Every kind (the curriculum usage report). */
    public const ALL_KINDS = ['lesson', 'refresher', 'practice', 'question_set'];

    /**
     * Topic placements under V: one row per placed content, with V's topic
     * and exercise.
     *
     * @param  list<string>  $kinds  the content kinds placed
     * @return Collection<int, object{content_version_id: string, content_id: string, topic_id: string, exercise_id: string|null, pinned_curriculum_version_id: string, page_start: int|null, page_end: int|null, published_at: string|null}>
     */
    public function topicPlacements(string $curriculumId, string $curriculumVersionId, ?string $contentId = null, array $kinds = self::LESSON_KINDS): Collection
    {
        return DB::table('content_versions as cv')
            ->join('contents as c', 'c.id', '=', 'cv.content_id')
            ->join('curriculum_topics as pinned_topic', 'pinned_topic.id', '=', 'cv.curriculum_topic_id')
            ->join('curriculum_topics as placed_topic', function ($join) use ($curriculumVersionId): void {
                $join->on('placed_topic.lineage_id', '=', 'pinned_topic.lineage_id')
                    ->where('placed_topic.curriculum_version_id', '=', $curriculumVersionId);
            })
            ->leftJoin('curriculum_exercises as pinned_exercise', 'pinned_exercise.id', '=', 'cv.curriculum_exercise_id')
            ->leftJoin('curriculum_exercises as placed_exercise', function ($join): void {
                $join->on('placed_exercise.curriculum_topic_id', '=', 'placed_topic.id')
                    ->on('placed_exercise.lineage_id', '=', 'pinned_exercise.lineage_id');
            })
            ->where('cv.curriculum_id', $curriculumId)
            ->where('cv.status', ContentVersionStatus::Published->value)
            ->where('cv.anchor', ContentAnchor::Topic->value)
            ->whereIn('c.kind', $kinds)
            ->when($contentId !== null, fn ($query) => $query->where('cv.content_id', $contentId))
            ->orderBy('cv.content_id')
            ->get([
                'cv.id as content_version_id',
                'cv.content_id',
                'placed_topic.id as topic_id',
                'placed_exercise.id as exercise_id',
                'cv.curriculum_version_id as pinned_curriculum_version_id',
                'cv.page_start',
                'cv.page_end',
                'cv.published_at',
            ]);
    }

    /**
     * Concept placements under V: one row per placed content and concept.
     *
     * @param  list<string>  $kinds  the content kinds placed
     * @return Collection<int, object{content_version_id: string, content_id: string, learning_concept_id: string, published_at: string|null}>
     */
    public function conceptPlacements(string $curriculumId, string $curriculumVersionId, ?string $contentId = null, array $kinds = self::LESSON_KINDS): Collection
    {
        return DB::table('content_versions as cv')
            ->join('contents as c', 'c.id', '=', 'cv.content_id')
            ->join('content_version_concepts as lesson_concept', 'lesson_concept.content_version_id', '=', 'cv.id')
            ->join('curriculum_version_concepts as placed_concept', function ($join) use ($curriculumVersionId): void {
                $join->on('placed_concept.learning_concept_id', '=', 'lesson_concept.learning_concept_id')
                    ->where('placed_concept.curriculum_version_id', '=', $curriculumVersionId);
            })
            ->where('cv.curriculum_id', $curriculumId)
            ->where('cv.status', ContentVersionStatus::Published->value)
            ->where('cv.anchor', ContentAnchor::Concept->value)
            ->whereIn('c.kind', $kinds)
            ->when($contentId !== null, fn ($query) => $query->where('cv.content_id', $contentId))
            ->orderBy('cv.content_id')
            ->orderBy('placed_concept.position')
            ->get([
                'cv.id as content_version_id',
                'cv.content_id',
                'lesson_concept.learning_concept_id',
                'cv.published_at',
            ]);
    }

    /**
     * The distinct contents placed under V by (a) or (b).
     *
     * @param  list<string>  $kinds  the content kinds placed
     * @return list<string>
     */
    public function placedContentIds(string $curriculumId, string $curriculumVersionId, array $kinds = self::LESSON_KINDS): array
    {
        return $this->topicPlacements($curriculumId, $curriculumVersionId, null, $kinds)->pluck('content_id')
            ->merge($this->conceptPlacements($curriculumId, $curriculumVersionId, null, $kinds)->pluck('content_id'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * The placed published version of one content under V, or null when the
     * content is not placed there.
     *
     * @param  list<string>  $kinds  the content kinds placed
     */
    public function placedVersionId(string $curriculumId, string $curriculumVersionId, string $contentId, array $kinds = self::LESSON_KINDS): ?string
    {
        return $this->topicPlacements($curriculumId, $curriculumVersionId, $contentId, $kinds)->first()?->content_version_id
            ?? $this->conceptPlacements($curriculumId, $curriculumVersionId, $contentId, $kinds)->first()?->content_version_id;
    }
}
