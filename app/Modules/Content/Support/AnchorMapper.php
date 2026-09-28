<?php

namespace App\Modules\Content\Support;

use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Support\Facades\DB;

/**
 * Re-pinning (spec §5.9, D-136). Every draft save and every new version pins
 * the lesson to the curriculum's current published version V, read while
 * the curricula row is locked shared:
 *
 * - the topic of V with the same lineage as the chosen topic (none →
 *   `anchor_unavailable`, decided by the caller);
 * - the exercise of that topic with the same lineage (none → null,
 *   silently);
 * - the concepts that V contains (the others are dropped).
 */
final class AnchorMapper
{
    /**
     * The curriculum's published version. A writer passes `$lock` once it
     * holds the curricula row: the locking read returns the latest committed
     * row, so a curriculum publish that committed while the writer waited
     * for the curricula lock is seen, whatever the transaction's snapshot
     * (taken by the authority re-check) still holds.
     */
    public static function current(string $curriculumId, bool $lock = false): ?CurriculumVersion
    {
        $query = CurriculumVersion::query()
            ->where('curriculum_id', $curriculumId)
            ->where('status', CurriculumVersionStatus::Published);

        return ($lock ? $query->sharedLock() : $query)->first();
    }

    /**
     * A topic of one of the given curriculum versions.
     *
     * @param  list<string>  $versionIds
     * @return object{id: string, lineage_id: string, curriculum_version_id: string}|null
     */
    public static function topicOf(string $topicId, array $versionIds): ?object
    {
        return DB::table('curriculum_topics')->where('id', $topicId)->whereIn('curriculum_version_id', array_values(array_unique($versionIds)))
            ->first(['id', 'lineage_id', 'curriculum_version_id']);
    }

    /**
     * An exercise of the given topic.
     *
     * @return object{id: string, lineage_id: string}|null
     */
    public static function exerciseOf(string $exerciseId, string $topicId): ?object
    {
        return DB::table('curriculum_exercises')->where('id', $exerciseId)->where('curriculum_topic_id', $topicId)->first(['id', 'lineage_id']);
    }

    /**
     * The topic of V with the same lineage as the given topic, or null.
     */
    public static function mapTopic(string $topicId, string $currentVersionId): ?string
    {
        $lineage = DB::table('curriculum_topics')->where('id', $topicId)->value('lineage_id');

        if ($lineage === null) {
            return null;
        }

        $mapped = DB::table('curriculum_topics')->where('curriculum_version_id', $currentVersionId)->where('lineage_id', $lineage)->value('id');

        return $mapped === null ? null : (string) $mapped;
    }

    /**
     * The exercise of the mapped topic with the same lineage as the given
     * exercise, or null.
     */
    public static function mapExercise(?string $exerciseId, string $mappedTopicId): ?string
    {
        if ($exerciseId === null) {
            return null;
        }

        $lineage = DB::table('curriculum_exercises')->where('id', $exerciseId)->value('lineage_id');

        if ($lineage === null) {
            return null;
        }

        $mapped = DB::table('curriculum_exercises')->where('curriculum_topic_id', $mappedTopicId)->where('lineage_id', $lineage)->value('id');

        return $mapped === null ? null : (string) $mapped;
    }

    /**
     * The learning concepts of the given curriculum versions.
     *
     * @param  list<string>  $versionIds
     * @return array<string, true>
     */
    public static function conceptsOf(array $versionIds): array
    {
        return array_fill_keys(
            DB::table('curriculum_version_concepts')->whereIn('curriculum_version_id', array_values(array_unique($versionIds)))
                ->pluck('learning_concept_id')->map(fn (mixed $id): string => (string) $id)->all(),
            true,
        );
    }

    /**
     * The given concept ids that V contains, in their order.
     *
     * @param  list<string>  $conceptIds
     * @return list<string>
     */
    public static function keepConcepts(array $conceptIds, string $currentVersionId): array
    {
        $inCurrent = self::conceptsOf([$currentVersionId]);

        return array_values(array_filter($conceptIds, fn (string $id): bool => isset($inCurrent[$id])));
    }
}
