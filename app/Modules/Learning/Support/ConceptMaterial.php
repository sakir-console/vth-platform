<?php

namespace App\Modules\Learning\Support;

use App\Modules\Content\Support\LessonPlacement;
use Illuminate\Support\Facades\DB;

/**
 * Material lookups under a curriculum version V (spec §6.9), batched and
 * without locks. Only the published contents placed under V count. A
 * content is "tagged P" when its placed version has at least one check
 * question whose concept link (T3) is P. Ties go to the most recently
 * published content, then the content id.
 *
 * - probe(P): contents of any kind tagged P — those with at least two
 *   tagged questions first, then concept-anchored contents including P,
 *   then topic-anchored contents whose placed topic introduces P, then the
 *   others;
 * - learn(P): contents of kind `lesson` tagged P — concept-anchored
 *   including P, then topic-anchored whose topic introduces P, then others;
 * - relearn(R, origin): the origin content when it is still placed and
 *   tagged R, else learn(R);
 * - review(C): refreshers tagged C (concept-anchored including C, then
 *   topic-anchored whose topic links C, then others) in mode `full`, else
 *   learn(C) in mode `check_only`.
 *
 * The placed contents of a version are read once per instance in five
 * queries, however many lookups follow.
 */
final class ConceptMaterial
{
    /** @var array<string, list<array<string, mixed>>> the lesson entries (LESSON_KINDS) by curriculum version */
    private array $entries = [];

    /** @var array<string, list<array<string, mixed>>> the practice entries (PRACTICE_KINDS) by curriculum version */
    private array $practiceEntries = [];

    public function __construct(private readonly LessonPlacement $placement) {}

    /**
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    public function probe(string $curriculumId, string $versionId, string $conceptId): ?array
    {
        return $this->best(
            array_filter($this->entries($curriculumId, $versionId), fn (array $entry): bool => ($entry['tagged'][$conceptId] ?? 0) >= 1),
            fn (array $entry): int => match (true) {
                $entry['tagged'][$conceptId] >= 2 => 0,
                isset($entry['concepts'][$conceptId]) => 1,
                isset($entry['introduces'][$conceptId]) => 2,
                default => 3,
            },
        );
    }

    /**
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    public function learn(string $curriculumId, string $versionId, string $conceptId): ?array
    {
        return $this->best(
            array_filter($this->entries($curriculumId, $versionId), fn (array $entry): bool => $entry['kind'] === 'lesson' && ($entry['tagged'][$conceptId] ?? 0) >= 1),
            fn (array $entry): int => match (true) {
                isset($entry['concepts'][$conceptId]) => 0,
                isset($entry['introduces'][$conceptId]) => 1,
                default => 2,
            },
        );
    }

    /**
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    public function relearn(string $curriculumId, string $versionId, string $rootId, ?string $originContentId): ?array
    {
        if ($originContentId !== null) {
            foreach ($this->entries($curriculumId, $versionId) as $entry) {
                if ($entry['content_id'] === $originContentId && ($entry['tagged'][$rootId] ?? 0) >= 1) {
                    return self::material($entry);
                }
            }
        }

        return $this->learn($curriculumId, $versionId, $rootId);
    }

    /**
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null, mode: string}|null
     */
    public function review(string $curriculumId, string $versionId, string $conceptId): ?array
    {
        $refresher = $this->best(
            array_filter($this->entries($curriculumId, $versionId), fn (array $entry): bool => $entry['kind'] === 'refresher' && ($entry['tagged'][$conceptId] ?? 0) >= 1),
            fn (array $entry): int => match (true) {
                isset($entry['concepts'][$conceptId]) => 0,
                isset($entry['links'][$conceptId]) => 1,
                default => 2,
            },
        );

        if ($refresher !== null) {
            return [...$refresher, 'mode' => 'full'];
        }

        $lesson = $this->learn($curriculumId, $versionId, $conceptId);

        return $lesson === null ? null : [...$lesson, 'mode' => 'check_only'];
    }

    /**
     * Practice material for a misconception under V (Phase 5, spec §5.5):
     * the placed practice sets (PRACTICE_KINDS) whose placed version targets
     * it (T11), the newest publication first, then the content id. It reads
     * its own cache, never the lesson entries, so a practice set never
     * reaches probe, learn, relearn or review material.
     *
     * @return array{content_id: string, content_version_id: string, anchor: string, estimated_minutes: int|null, learning_concept_id: string}|null
     */
    public function practice(string $curriculumId, string $versionId, string $misconceptionId): ?array
    {
        $best = null;

        foreach ($this->practiceEntries($curriculumId, $versionId) as $entry) {
            if ($entry['learning_misconception_id'] !== $misconceptionId) {
                continue;
            }

            if ($best === null || [self::invert($entry['published_at']), $entry['content_id']] < [self::invert($best['published_at']), $best['content_id']]) {
                $best = $entry;
            }
        }

        return $best === null ? null : [
            'content_id' => $best['content_id'],
            'content_version_id' => $best['content_version_id'],
            'anchor' => $best['anchor'],
            'estimated_minutes' => $best['estimated_minutes'],
            'learning_concept_id' => $best['learning_concept_id'],
        ];
    }

    /**
     * The misconceptions of the list that have practice material under V.
     *
     * @param  list<string>  $misconceptionIds
     * @return array<string, true>
     */
    public function hasPractice(string $curriculumId, string $versionId, array $misconceptionIds): array
    {
        $found = [];

        foreach ($misconceptionIds as $misconceptionId) {
            if ($this->practice($curriculumId, $versionId, $misconceptionId) !== null) {
                $found[$misconceptionId] = true;
            }
        }

        return $found;
    }

    /**
     * The concepts of the list that have review material under V.
     *
     * @param  list<string>  $conceptIds
     * @return array<string, true>
     */
    public function hasReviewMaterial(string $curriculumId, string $versionId, array $conceptIds): array
    {
        $found = [];

        foreach ($conceptIds as $conceptId) {
            if ($this->review($curriculumId, $versionId, $conceptId) !== null) {
                $found[$conceptId] = true;
            }
        }

        return $found;
    }

    /**
     * The placed contents of V with their tags and placement relations.
     *
     * @return list<array<string, mixed>>
     */
    private function entries(string $curriculumId, string $versionId): array
    {
        if (isset($this->entries[$versionId])) {
            return $this->entries[$versionId];
        }

        $topicRows = $this->placement->topicPlacements($curriculumId, $versionId);
        $conceptRows = $this->placement->conceptPlacements($curriculumId, $versionId);
        $versionIds = $topicRows->pluck('content_version_id')->merge($conceptRows->pluck('content_version_id'))->unique()->values()->all();

        if ($versionIds === []) {
            return $this->entries[$versionId] = [];
        }

        $entries = [];

        foreach (DB::table('content_versions as cv')
            ->join('contents as c', 'c.id', '=', 'cv.content_id')
            ->whereIn('cv.id', $versionIds)
            ->get(['cv.id', 'cv.content_id', 'c.kind', 'cv.anchor', 'cv.published_at', 'cv.estimated_minutes']) as $row) {
            $entries[(string) $row->id] = [
                'content_id' => (string) $row->content_id,
                'content_version_id' => (string) $row->id,
                'kind' => (string) $row->kind,
                'anchor' => (string) $row->anchor,
                'published_at' => (string) $row->published_at,
                'estimated_minutes' => $row->estimated_minutes === null ? null : (int) $row->estimated_minutes,
                'tagged' => [],
                'concepts' => [],
                'introduces' => [],
                'links' => [],
                'topic_id' => null,
            ];
        }

        foreach (DB::table('content_check_question_concepts')
            ->whereIn('content_version_id', $versionIds)
            ->groupBy('content_version_id', 'learning_concept_id')
            ->selectRaw('content_version_id, learning_concept_id, count(*) as tagged')
            ->get() as $row) {
            if (isset($entries[(string) $row->content_version_id])) {
                $entries[(string) $row->content_version_id]['tagged'][(string) $row->learning_concept_id] = (int) $row->tagged;
            }
        }

        foreach ($conceptRows as $row) {
            if (isset($entries[(string) $row->content_version_id])) {
                $entries[(string) $row->content_version_id]['concepts'][(string) $row->learning_concept_id] = true;
            }
        }

        $topicOf = [];

        foreach ($topicRows as $row) {
            if (isset($entries[(string) $row->content_version_id])) {
                $entries[(string) $row->content_version_id]['topic_id'] = (string) $row->topic_id;
                $topicOf[(string) $row->topic_id][] = (string) $row->content_version_id;
            }
        }

        if ($topicOf !== []) {
            foreach (DB::table('curriculum_topic_concepts')
                ->whereIn('curriculum_topic_id', array_keys($topicOf))
                ->get(['curriculum_topic_id', 'learning_concept_id', 'relation']) as $link) {
                foreach ($topicOf[(string) $link->curriculum_topic_id] ?? [] as $id) {
                    $entries[$id]['links'][(string) $link->learning_concept_id] = true;

                    if ($link->relation === 'introduces') {
                        $entries[$id]['introduces'][(string) $link->learning_concept_id] = true;
                    }
                }
            }
        }

        return $this->entries[$versionId] = array_values($entries);
    }

    /**
     * The placed practice sets of V with their targets, in three queries per
     * version (the two placements and the targets of their versions).
     *
     * @return list<array{content_id: string, content_version_id: string, anchor: string, published_at: string, estimated_minutes: int|null, learning_concept_id: string, learning_misconception_id: string}>
     */
    private function practiceEntries(string $curriculumId, string $versionId): array
    {
        if (isset($this->practiceEntries[$versionId])) {
            return $this->practiceEntries[$versionId];
        }

        $versionIds = $this->placement->topicPlacements($curriculumId, $versionId, null, LessonPlacement::PRACTICE_KINDS)->pluck('content_version_id')
            ->merge($this->placement->conceptPlacements($curriculumId, $versionId, null, LessonPlacement::PRACTICE_KINDS)->pluck('content_version_id'))
            ->unique()->values()->all();

        if ($versionIds === []) {
            return $this->practiceEntries[$versionId] = [];
        }

        $entries = [];

        foreach (DB::table('content_practice_targets as t')
            ->join('content_versions as cv', 'cv.id', '=', 't.content_version_id')
            ->whereIn('t.content_version_id', $versionIds)
            ->orderBy('cv.content_id')
            ->get(['cv.id', 'cv.content_id', 'cv.anchor', 'cv.published_at', 'cv.estimated_minutes', 't.learning_concept_id', 't.learning_misconception_id']) as $row) {
            $entries[] = [
                'content_id' => (string) $row->content_id,
                'content_version_id' => (string) $row->id,
                'anchor' => (string) $row->anchor,
                'published_at' => (string) $row->published_at,
                'estimated_minutes' => $row->estimated_minutes === null ? null : (int) $row->estimated_minutes,
                'learning_concept_id' => (string) $row->learning_concept_id,
                'learning_misconception_id' => (string) $row->learning_misconception_id,
            ];
        }

        return $this->practiceEntries[$versionId] = $entries;
    }

    /**
     * The first candidate by rank, then newest publication, then content id.
     *
     * @param  array<int, array<string, mixed>>  $candidates
     * @param  callable(array<string, mixed>): int  $rank
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}|null
     */
    private function best(array $candidates, callable $rank): ?array
    {
        $best = null;
        $bestKey = null;

        foreach ($candidates as $entry) {
            $key = [$rank($entry), self::invert($entry['published_at']), $entry['content_id']];

            if ($bestKey === null || $key < $bestKey) {
                $best = $entry;
                $bestKey = $key;
            }
        }

        return $best === null ? null : self::material($best);
    }

    /**
     * A sort key that orders later instants first.
     */
    private static function invert(string $instant): string
    {
        return strtr($instant, '0123456789', '9876543210');
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array{content_id: string, content_version_id: string, kind: string, anchor: string, estimated_minutes: int|null}
     */
    private static function material(array $entry): array
    {
        return [
            'content_id' => $entry['content_id'],
            'content_version_id' => $entry['content_version_id'],
            'kind' => $entry['kind'],
            'anchor' => $entry['anchor'],
            'estimated_minutes' => $entry['estimated_minutes'],
        ];
    }
}
