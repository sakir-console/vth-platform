<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Support\CurriculumOutline;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The CurriculumCoverage shape (spec §5.9 "Coverage", §7, D-140): for each
 * topic of the current curriculum version (by chapter number, then
 * position), the lessons whose published version is placed under it by
 * lineage or whose open version's topic has the same lineage; for each
 * concept of that version, the concept-anchored lessons placed or open for
 * it. `variants` lists the explanation variants each version fills.
 */
final class CoveragePresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function coverage(Curriculum $curriculum, LessonPlacement $placement): array
    {
        $current = AnchorMapper::current($curriculum->id);

        if ($current === null) {
            return ['curriculum' => CurriculumPresenter::ref($curriculum), 'curriculum_version' => null, 'topics' => [], 'concepts' => []];
        }

        $outline = CurriculumOutline::load($current);
        $versions = ContentVersion::query()->where('curriculum_id', $curriculum->id)
            ->whereIn('status', [ContentVersionStatus::Published->value, ContentVersionStatus::Draft->value, ContentVersionStatus::InReview->value])
            ->get();
        $published = $versions->filter(fn (ContentVersion $version): bool => $version->status === ContentVersionStatus::Published)->keyBy('content_id');
        $open = $versions->filter(fn (ContentVersion $version): bool => $version->status->isOpen())->keyBy('content_id');

        $byTopic = [];

        foreach ($placement->topicPlacements($curriculum->id, $current->id) as $row) {
            $byTopic[$row->topic_id][$row->content_id] = true;
        }

        $openLineage = DB::table('curriculum_topics')->whereIn('id', $open->pluck('curriculum_topic_id')->filter()->all())->pluck('lineage_id', 'id')->all();
        $openByLineage = [];

        foreach ($open as $version) {
            if ($version->curriculum_topic_id !== null && isset($openLineage[$version->curriculum_topic_id])) {
                $openByLineage[$openLineage[$version->curriculum_topic_id]][$version->content_id] = true;
            }
        }

        $byConcept = [];

        foreach ($placement->conceptPlacements($curriculum->id, $current->id) as $row) {
            $byConcept[$row->learning_concept_id][$row->content_id] = true;
        }

        foreach (DB::table('content_version_concepts')->whereIn('content_version_id', $open->filter(fn (ContentVersion $version): bool => $version->anchor === ContentAnchor::Concept)->pluck('id')->all())->get() as $row) {
            $byConcept[$row->learning_concept_id][(string) $open->firstWhere('id', $row->content_version_id)?->content_id] = true;
        }

        $contentIds = array_keys(array_merge(...array_values($byTopic), ...array_values($openByLineage), ...array_values($byConcept)));
        $contents = Content::query()->whereKey($contentIds)->get()->keyBy('id');
        $latest = self::latestVersionIds($contents->keys()->all());
        $titles = ContentPresenter::titles(array_values($latest));
        $listed = [];

        foreach ($contents->keys() as $contentId) {
            foreach ([$published->get($contentId), $open->get($contentId)] as $version) {
                if ($version instanceof ContentVersion) {
                    $listed[] = $version->id;
                }
            }
        }

        $variants = ContentPresenter::variantsOf($listed);
        $lessons = fn (array $ids): array => self::lessons(array_keys($ids), $contents, $published, $open, $current->id, $latest, $titles, $variants);

        $topics = [];

        foreach ($outline['chapters'] as $chapter) {
            foreach ($chapter['topics'] as $topic) {
                $topics[] = [
                    'chapter_number' => $chapter['number'],
                    'chapter_title' => $chapter['title'],
                    'topic_id' => $topic['id'],
                    'lineage_id' => $topic['lineage_id'],
                    'title' => $topic['title'],
                    'page_start' => $topic['page_start'],
                    'page_end' => $topic['page_end'],
                    'lessons' => $lessons(($byTopic[$topic['id']] ?? []) + ($openByLineage[$topic['lineage_id']] ?? [])),
                ];
            }
        }

        return [
            'curriculum' => CurriculumPresenter::ref($curriculum),
            'curriculum_version' => ['id' => $current->id, 'version_number' => $current->version_number, 'textbook_edition' => $current->textbook_edition],
            'topics' => $topics,
            'concepts' => array_map(fn (array $concept): array => [
                'learning_concept_id' => $concept['learning_concept_id'],
                'key' => $concept['key'],
                'role' => $concept['role'],
                'name' => $concept['name'],
                'lessons' => $lessons($byConcept[$concept['learning_concept_id']] ?? []),
            ], $outline['concepts']),
        ];
    }

    /**
     * @param  list<string>  $contentIds
     * @param  Collection<string, Content>  $contents
     * @param  Collection<string, ContentVersion>  $published
     * @param  Collection<string, ContentVersion>  $open
     * @param  array<string, string>  $latest  latest version id by content id
     * @param  array<string, array{bn: string|null, en: string|null}>  $titles  by version id
     * @param  array<string, list<string>>  $variants  by version id
     * @return list<array<string, mixed>>
     */
    private static function lessons(array $contentIds, Collection $contents, Collection $published, Collection $open, string $currentId, array $latest, array $titles, array $variants): array
    {
        sort($contentIds, SORT_STRING);
        $rows = [];

        foreach ($contentIds as $id) {
            $content = $contents->get($id);

            if (! $content instanceof Content) {
                continue;
            }

            $live = $published->get($id);
            $draft = $open->get($id);

            $rows[] = [
                'content_id' => $id,
                'kind' => $content->kind->value,
                'title' => $titles[$latest[$id] ?? ''] ?? ['bn' => null, 'en' => null],
                'published' => $live === null ? null : [
                    'version_id' => $live->id,
                    'variants' => $variants[$live->id] ?? [],
                    'outdated' => $live->curriculum_version_id !== $currentId,
                ],
                'open' => $draft === null ? null : [
                    'version_id' => $draft->id,
                    'status' => $draft->status->value,
                    'variants' => $variants[$draft->id] ?? [],
                ],
            ];
        }

        return $rows;
    }

    /**
     * The latest version that is not discarded (the latest one if all are)
     * of each content, in one query.
     *
     * @param  list<string>  $contentIds
     * @return array<string, string> version id by content id
     */
    public static function latestVersionIds(array $contentIds): array
    {
        if ($contentIds === []) {
            return [];
        }

        $latest = [];
        $rows = ContentVersion::query()->whereIn('content_id', $contentIds)
            ->orderByRaw('status = ? asc', [ContentVersionStatus::Discarded->value])
            ->orderByDesc('version_number')
            ->toBase()
            ->get(['id', 'content_id']);

        foreach ($rows as $row) {
            $latest[(string) $row->content_id] ??= (string) $row->id;
        }

        return $latest;
    }
}
