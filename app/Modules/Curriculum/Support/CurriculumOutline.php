<?php

namespace App\Modules\Curriculum\Support;

use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Support\Facades\DB;

/**
 * Loads the whole stored document of a curriculum version in a fixed number
 * of queries, as plain arrays: the textbook title, chapters (by number) with
 * their topics (by position), exercises (by position) and concept links (by
 * key), the version concepts (by position) and the prerequisite edges (by
 * concept, then required concept). Texts are {bn, en} maps. The presenter,
 * the submit problems and the document hash all read this one shape.
 *
 * Phase 5 (spec §5.1, D-201): `misconceptions`, the version's catalogue in
 * position order with its concept key and its four texts, in two more
 * queries.
 */
final class CurriculumOutline
{
    /** The reviewed texts of a catalogued misconception (spec §3.3 C3). */
    public const MISCONCEPTION_TEXTS = ['title', 'learner_title', 'teacher_tip', 'guardian_tip'];

    /**
     * @return array{
     *     textbook_title: array{bn: string|null, en: string|null},
     *     chapters: list<array<string, mixed>>,
     *     concepts: list<array<string, mixed>>,
     *     prerequisites: list<array{concept: string, requires: string}>,
     *     misconceptions: list<array{id: string, learning_misconception_id: string, key: string, concept: string, learning_concept_id: string, position: int, title: array{bn: string|null, en: string|null}, learner_title: array{bn: string|null, en: string|null}, teacher_tip: array{bn: string|null, en: string|null}, guardian_tip: array{bn: string|null, en: string|null}}>
     * }
     */
    public static function load(CurriculumVersion $version): array
    {
        $id = $version->id;

        $titles = DB::table('curriculum_version_translations')->where('curriculum_version_id', $id)->pluck('textbook_title', 'locale');
        $chapterTitles = self::texts(DB::table('curriculum_chapter_translations as t')
            ->join('curriculum_chapters as c', 'c.id', '=', 't.curriculum_chapter_id')
            ->where('c.curriculum_version_id', $id)
            ->get(['t.curriculum_chapter_id as owner', 't.locale', 't.title as text']));
        $topicTitles = self::texts(DB::table('curriculum_topic_translations as t')
            ->join('curriculum_topics as c', 'c.id', '=', 't.curriculum_topic_id')
            ->where('c.curriculum_version_id', $id)
            ->get(['t.curriculum_topic_id as owner', 't.locale', 't.title as text']));
        $conceptTexts = DB::table('curriculum_version_concept_translations as t')
            ->join('curriculum_version_concepts as c', 'c.id', '=', 't.curriculum_version_concept_id')
            ->where('c.curriculum_version_id', $id)
            ->get(['t.curriculum_version_concept_id as owner', 't.locale', 't.name', 't.description']);

        $exercises = [];

        foreach (DB::table('curriculum_exercises')->where('curriculum_version_id', $id)->orderBy('position')->orderBy('id')->get() as $row) {
            $exercises[$row->curriculum_topic_id][] = [
                'id' => $row->id,
                'lineage_id' => $row->lineage_id,
                'page_number' => (int) $row->page_number,
                'label' => $row->label,
                'position' => (int) $row->position,
            ];
        }

        $links = [];

        foreach (DB::table('curriculum_topic_concepts as l')
            ->join('learning_concepts as c', 'c.id', '=', 'l.learning_concept_id')
            ->where('l.curriculum_version_id', $id)
            ->orderBy('c.key')
            ->get(['l.curriculum_topic_id', 'c.key', 'l.relation']) as $row) {
            $links[$row->curriculum_topic_id][] = ['key' => $row->key, 'relation' => $row->relation];
        }

        $topics = [];

        foreach (DB::table('curriculum_topics')->where('curriculum_version_id', $id)->orderBy('position')->orderBy('id')->get() as $row) {
            $topics[$row->curriculum_chapter_id][] = [
                'id' => $row->id,
                'lineage_id' => $row->lineage_id,
                'position' => (int) $row->position,
                'page_start' => self::int($row->page_start),
                'page_end' => self::int($row->page_end),
                'title' => $topicTitles[$row->id] ?? ['bn' => null, 'en' => null],
                'exercises' => $exercises[$row->id] ?? [],
                'concepts' => $links[$row->id] ?? [],
            ];
        }

        $chapters = [];

        foreach (DB::table('curriculum_chapters')->where('curriculum_version_id', $id)->orderBy('number')->orderBy('id')->get() as $row) {
            $chapters[] = [
                'id' => $row->id,
                'lineage_id' => $row->lineage_id,
                'number' => (int) $row->number,
                'page_start' => self::int($row->page_start),
                'page_end' => self::int($row->page_end),
                'title' => $chapterTitles[$row->id] ?? ['bn' => null, 'en' => null],
                'topics' => $topics[$row->id] ?? [],
            ];
        }

        $names = [];
        $descriptions = [];

        foreach ($conceptTexts as $row) {
            $names[$row->owner][$row->locale] = $row->name;
            $descriptions[$row->owner][$row->locale] = $row->description;
        }

        $concepts = [];

        foreach (DB::table('curriculum_version_concepts as v')
            ->join('learning_concepts as c', 'c.id', '=', 'v.learning_concept_id')
            ->where('v.curriculum_version_id', $id)
            ->orderBy('v.position')
            ->orderBy('c.key')
            ->get(['v.id', 'v.learning_concept_id', 'c.key', 'v.role', 'v.level_number', 'v.position']) as $row) {
            $concepts[] = [
                'id' => $row->id,
                'learning_concept_id' => $row->learning_concept_id,
                'key' => $row->key,
                'role' => $row->role,
                'level_number' => self::int($row->level_number),
                'position' => (int) $row->position,
                'name' => ['bn' => $names[$row->id]['bn'] ?? null, 'en' => $names[$row->id]['en'] ?? null],
                'description' => ['bn' => $descriptions[$row->id]['bn'] ?? null, 'en' => $descriptions[$row->id]['en'] ?? null],
            ];
        }

        $prerequisites = DB::table('curriculum_concept_prerequisites as e')
            ->join('learning_concepts as c', 'c.id', '=', 'e.learning_concept_id')
            ->join('learning_concepts as r', 'r.id', '=', 'e.prerequisite_concept_id')
            ->where('e.curriculum_version_id', $id)
            ->orderBy('c.key')
            ->orderBy('r.key')
            ->get(['c.key as concept', 'r.key as requires'])
            ->map(fn (object $row): array => ['concept' => $row->concept, 'requires' => $row->requires])
            ->all();

        return [
            'textbook_title' => ['bn' => $titles['bn'] ?? null, 'en' => $titles['en'] ?? null],
            'chapters' => $chapters,
            'concepts' => $concepts,
            'prerequisites' => array_values($prerequisites),
            'misconceptions' => self::misconceptions($id),
        ];
    }

    /**
     * The catalogue of a version in position order (spec §5.1).
     *
     * @return list<array<string, mixed>>
     */
    public static function misconceptions(string $versionId): array
    {
        $rows = DB::table('curriculum_version_misconceptions as v')
            ->join('learning_misconceptions as m', 'm.id', '=', 'v.learning_misconception_id')
            ->join('learning_concepts as c', 'c.id', '=', 'v.learning_concept_id')
            ->where('v.curriculum_version_id', $versionId)
            ->orderBy('v.position')
            ->orderBy('v.id')
            ->get(['v.id', 'v.learning_misconception_id', 'm.key', 'c.key as concept', 'v.learning_concept_id', 'v.position']);

        if ($rows->isEmpty()) {
            return [];
        }

        $texts = [];

        foreach (DB::table('curriculum_misconception_translations as t')
            ->join('curriculum_version_misconceptions as v', 'v.id', '=', 't.curriculum_version_misconception_id')
            ->where('v.curriculum_version_id', $versionId)
            ->get(['t.curriculum_version_misconception_id as owner', 't.locale', 't.title', 't.learner_title', 't.teacher_tip', 't.guardian_tip']) as $row) {
            foreach (self::MISCONCEPTION_TEXTS as $field) {
                $texts[$row->owner][$field][$row->locale] = $row->{$field};
            }
        }

        return $rows->map(function (object $row) use ($texts): array {
            $entry = [
                'id' => (string) $row->id,
                'learning_misconception_id' => (string) $row->learning_misconception_id,
                'key' => (string) $row->key,
                'concept' => (string) $row->concept,
                'learning_concept_id' => (string) $row->learning_concept_id,
                'position' => (int) $row->position,
            ];

            foreach (self::MISCONCEPTION_TEXTS as $field) {
                $entry[$field] = ['bn' => $texts[$row->id][$field]['bn'] ?? null, 'en' => $texts[$row->id][$field]['en'] ?? null];
            }

            return $entry;
        })->values()->all();
    }

    /**
     * @param  iterable<object{owner: string, locale: string, text: string}>  $rows
     * @return array<string, array{bn: string|null, en: string|null}>
     */
    private static function texts(iterable $rows): array
    {
        $texts = [];

        foreach ($rows as $row) {
            $texts[$row->owner] ??= ['bn' => null, 'en' => null];
            $texts[$row->owner][$row->locale] = $row->text;
        }

        return $texts;
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
