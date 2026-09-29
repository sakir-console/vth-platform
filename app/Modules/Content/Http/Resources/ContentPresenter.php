<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The ContentListRow shape of the pinned contract (spec §7), and the small
 * shared pieces of the Studio content shapes: localized texts, the variants
 * a version fills, topic and concept references. The title, topic, exercise
 * and concepts of a row come from the content's latest version that is not
 * discarded (the latest one if all are), whose `updated_at` is the row's.
 */
final class ContentPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function row(Content $content, string $latestVersionId, User $viewer, ?string $currentCurriculumVersionId): array
    {
        $content->loadMissing('curriculum');
        $versions = ContentVersion::query()->where('content_id', $content->id)
            ->where(fn ($query) => $query->whereKey($latestVersionId)
                ->orWhereIn('status', [ContentVersionStatus::Published->value, ContentVersionStatus::Draft->value, ContentVersionStatus::InReview->value]))
            ->with('author')
            ->get()
            ->keyBy('id');
        $latest = $versions->get($latestVersionId) ?? ContentVersion::query()->findOrFail($latestVersionId);
        $published = $versions->first(fn (ContentVersion $version): bool => $version->status === ContentVersionStatus::Published);
        $open = $versions->first(fn (ContentVersion $version): bool => $version->status->isOpen());
        $topic = self::topic($latest->curriculum_topic_id);
        $exercise = $latest->curriculum_exercise_id === null ? null
            : DB::table('curriculum_exercises')->where('id', $latest->curriculum_exercise_id)->first(['page_number', 'label']);

        return [
            'id' => $content->id,
            'kind' => $content->kind->value,
            'anchor' => $content->anchor->value,
            'curriculum' => CurriculumPresenter::ref($content->curriculum),
            'title' => self::title($latest->id),
            'topic' => $topic === null ? null : [
                'lineage_id' => $topic['lineage_id'],
                'chapter_number' => $topic['chapter_number'],
                'title' => $topic['title'],
                'page_start' => $topic['page_start'],
                'page_end' => $topic['page_end'],
            ],
            'exercise' => $exercise === null ? null : ['page_number' => (int) $exercise->page_number, 'label' => $exercise->label],
            'concepts' => self::concepts(self::conceptIds($latest->id), $latest->curriculum_version_id),
            'published' => $published === null ? null : [
                'version_id' => $published->id,
                'version_number' => $published->version_number,
                'published_at' => $published->published_at?->toIso8601String(),
                'variants' => self::variants($published->id),
                'outdated' => $published->curriculum_version_id !== $currentCurriculumVersionId,
            ],
            'open' => $open === null ? null : [
                'version_id' => $open->id,
                'version_number' => $open->version_number,
                'status' => $open->status->value,
                'author' => CurriculumPresenter::staffRef($open->author),
                'is_own' => $open->author_user_id === $viewer->id,
                'submitted_at' => $open->submitted_at?->toIso8601String(),
                'variants' => self::variants($open->id),
            ],
            'latest_version_id' => $latest->id,
            'updated_at' => $latest->updated_at->toIso8601String(),
        ];
    }

    /**
     * The title of a version in both languages.
     *
     * @return array{bn: string|null, en: string|null}
     */
    public static function title(string $versionId): array
    {
        $titles = DB::table('content_version_translations')->where('content_version_id', $versionId)->pluck('title', 'locale');

        return ['bn' => $titles['bn'] ?? null, 'en' => $titles['en'] ?? null];
    }

    /**
     * The variants a version has blocks or pre-made slides in, in the fixed
     * order.
     *
     * @return list<string>
     */
    public static function variants(string $versionId): array
    {
        $used = DB::table('content_blocks')->where('content_version_id', $versionId)->distinct()->select('variant')
            ->union(DB::table('content_slides')->where('content_version_id', $versionId)->distinct()->select('variant'))
            ->pluck('variant')
            ->all();

        return array_values(array_filter(Variant::values(), fn (string $variant): bool => in_array($variant, $used, true)));
    }

    /**
     * The titles of many versions in one query, by version id (every given
     * id is present).
     *
     * @param  list<string>  $versionIds
     * @return array<string, array{bn: string|null, en: string|null}>
     */
    public static function titles(array $versionIds): array
    {
        $titles = array_fill_keys($versionIds, ['bn' => null, 'en' => null]);

        if ($versionIds === []) {
            return $titles;
        }

        foreach (DB::table('content_version_translations')->whereIn('content_version_id', array_values(array_unique($versionIds)))->get(['content_version_id', 'locale', 'title']) as $row) {
            if (in_array($row->locale, ['bn', 'en'], true)) {
                $titles[(string) $row->content_version_id][$row->locale] = $row->title;
            }
        }

        return $titles;
    }

    /**
     * The variants of many versions in one query, by version id (every given
     * id is present), each in the fixed order; blocks and pre-made slides
     * both count.
     *
     * @param  list<string>  $versionIds
     * @return array<string, list<string>>
     */
    public static function variantsOf(array $versionIds): array
    {
        $used = array_fill_keys($versionIds, []);

        if ($versionIds !== []) {
            $ids = array_values(array_unique($versionIds));
            $rows = DB::table('content_blocks')->whereIn('content_version_id', $ids)->distinct()->select(['content_version_id', 'variant'])
                ->union(DB::table('content_slides')->whereIn('content_version_id', $ids)->distinct()->select(['content_version_id', 'variant']))
                ->get();

            foreach ($rows as $row) {
                $used[(string) $row->content_version_id][] = (string) $row->variant;
            }
        }

        return array_map(
            fn (array $variants): array => array_values(array_filter(Variant::values(), fn (string $variant): bool => in_array($variant, $variants, true))),
            $used,
        );
    }

    /**
     * @return list<string>
     */
    public static function conceptIds(string $versionId): array
    {
        return DB::table('content_version_concepts')->where('content_version_id', $versionId)->orderBy('learning_concept_id')
            ->pluck('learning_concept_id')->map(fn (mixed $id): string => (string) $id)->all();
    }

    /**
     * Concept references with their names in the given curriculum version,
     * in that version's concept order.
     *
     * @param  list<string>  $ids
     * @return list<array{learning_concept_id: string, key: string, name: array{bn: string|null, en: string|null}}>
     */
    public static function concepts(array $ids, string $curriculumVersionId): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('curriculum_version_concepts as v')
            ->join('learning_concepts as c', 'c.id', '=', 'v.learning_concept_id')
            ->where('v.curriculum_version_id', $curriculumVersionId)
            ->whereIn('v.learning_concept_id', $ids)
            ->orderBy('v.position')
            ->orderBy('c.key')
            ->get(['v.id', 'v.learning_concept_id', 'c.key']);
        $names = [];

        foreach (DB::table('curriculum_version_concept_translations')->whereIn('curriculum_version_concept_id', $rows->pluck('id')->all())->get() as $row) {
            $names[$row->curriculum_version_concept_id][$row->locale] = $row->name;
        }

        return $rows->map(fn (object $row): array => [
            'learning_concept_id' => $row->learning_concept_id,
            'key' => $row->key,
            'name' => ['bn' => $names[$row->id]['bn'] ?? null, 'en' => $names[$row->id]['en'] ?? null],
        ])->values()->all();
    }

    /**
     * A topic with its chapter number and both titles, or null.
     *
     * @return array{id: string, lineage_id: string, chapter_id: string, chapter_number: int, title: array{bn: string|null, en: string|null}, page_start: int|null, page_end: int|null}|null
     */
    public static function topic(?string $topicId): ?array
    {
        if ($topicId === null) {
            return null;
        }

        $row = DB::table('curriculum_topics as t')
            ->join('curriculum_chapters as c', 'c.id', '=', 't.curriculum_chapter_id')
            ->where('t.id', $topicId)
            ->first(['t.id', 't.lineage_id', 't.curriculum_chapter_id', 'c.number', 't.page_start', 't.page_end']);

        if ($row === null) {
            return null;
        }

        $titles = DB::table('curriculum_topic_translations')->where('curriculum_topic_id', $topicId)->pluck('title', 'locale');

        return [
            'id' => $row->id,
            'lineage_id' => $row->lineage_id,
            'chapter_id' => $row->curriculum_chapter_id,
            'chapter_number' => (int) $row->number,
            'title' => ['bn' => $titles['bn'] ?? null, 'en' => $titles['en'] ?? null],
            'page_start' => $row->page_start === null ? null : (int) $row->page_start,
            'page_end' => $row->page_end === null ? null : (int) $row->page_end,
        ];
    }
}
