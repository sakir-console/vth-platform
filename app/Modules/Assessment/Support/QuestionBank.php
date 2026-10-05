<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Support\Facades\DB;

/**
 * The teacher's question bank (spec §5.6, D-203, D-207, D-227): the
 * questions of the question sets (BANK_KINDS) placed under the class
 * subject's current curriculum version V whose concept V declares, loaded
 * in a fixed number of queries whatever the number of sets:
 *
 * - placedSets(): the placed question-set versions and their placed topic
 *   (two placement queries);
 * - load(): the questions of given versions or given question ids with
 *   their concept, texts, options, items, wrong-answer links and the set's
 *   title (six queries);
 * - topics(): the placed topics' order and texts (one query);
 * - usedInEndedChecks(): per lineage, how many of this institute's in-app
 *   checks that have ended (or were closed) contain it (one grouped query;
 *   no child data), so the builder can warn (R13).
 *
 * Filters: the set's topic, the question's concept, a linked misconception,
 * the type and `paper_only` (choice, blank, number). Order: topic, set
 * title, question position, id. Answer keys and links are staff data.
 */
final class QuestionBank
{
    public const PAPER_TYPES = ['choice', 'blank', 'number'];

    public const TYPES = ['choice', 'number', 'match', 'order', 'blank'];

    public function __construct(
        private readonly LessonPlacement $placement,
        private readonly TeachingScope $scope,
    ) {}

    /**
     * One page of the bank.
     *
     * @param  array{topic_lineage_id?: string|null, learning_concept_id?: string|null, learning_misconception_id?: string|null, type?: string|null, paper_only?: bool}  $filters
     * @return array{curriculum_available: bool, concepts: VersionConcepts|null, rows: list<array<string, mixed>>, used: array<string, int>, total: int, filters: array{topics: list<array<string, mixed>>, concept_ids: list<string>, misconception_ids: list<string>}}
     */
    public function page(InstructorAssignment $assignment, array $filters, int $page, int $perPage): array
    {
        ['curriculum' => $curriculum, 'version' => $version, 'concepts' => $concepts] = $this->scope->curriculum($assignment);

        if ($curriculum === null || $version === null || $concepts === null) {
            return ['curriculum_available' => false, 'concepts' => null, 'rows' => [], 'used' => [], 'total' => 0, 'filters' => ['topics' => [], 'concept_ids' => [], 'misconception_ids' => []]];
        }

        $bank = $this->bank($curriculum->id, $version->id, $concepts);
        $topics = [];
        $conceptIds = [];
        $misconceptionIds = [];

        foreach ($bank as $row) {
            if ($row['topic'] !== null) {
                $topics[$row['topic']['lineage_id']] = $row['topic'];
            }

            $conceptIds[] = (string) $row['learning_concept_id'];

            foreach (self::linkedMisconceptions($row) as $misconceptionId) {
                $misconceptionIds[$misconceptionId] = true;
            }
        }

        uasort($topics, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        $filtered = array_values(array_filter($bank, fn (array $row): bool => self::matches($row, $filters)));
        $total = count($filtered);
        $rows = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        return [
            'curriculum_available' => true,
            'concepts' => $concepts,
            'rows' => $rows,
            'used' => self::usedInEndedChecks($assignment->institute_id, array_column($rows, 'lineage_id')),
            'total' => $total,
            'filters' => [
                'topics' => array_values($topics),
                'concept_ids' => $concepts->sort($conceptIds),
                'misconception_ids' => array_values(array_filter($concepts->misconceptionIds(), fn (string $id): bool => isset($misconceptionIds[$id]))),
            ],
        ];
    }

    /**
     * Every bank question under V, in bank order, each with its placed
     * topic (`topic`: TopicRef data and sort key, or null).
     *
     * @return list<array<string, mixed>>
     */
    public function bank(string $curriculumId, string $versionId, VersionConcepts $concepts): array
    {
        $sets = $this->placedSets($curriculumId, $versionId);

        if ($sets === []) {
            return [];
        }

        $topics = $this->topics($concepts, array_values(array_filter(array_column($sets, 'topic_id'))));
        $bank = [];

        foreach (self::load([], array_column($sets, 'content_version_id')) as $row) {
            if ($row['learning_concept_id'] === null || ! $concepts->has((string) $row['learning_concept_id'])) {
                continue;
            }

            $topicId = $sets[$row['content_id']]['topic_id'] ?? null;
            $row['topic'] = $topicId === null ? null : ($topics[$topicId] ?? null);
            $bank[] = $row;
        }

        usort($bank, fn (array $a, array $b): int => [
            $a['topic']['sort'] ?? [PHP_INT_MAX, PHP_INT_MAX], self::title($a), $a['position'], $a['id'],
        ] <=> [
            $b['topic']['sort'] ?? [PHP_INT_MAX, PHP_INT_MAX], self::title($b), $b['position'], $b['id'],
        ]);

        return $bank;
    }

    /**
     * The question-set versions placed under V, by content id, with the
     * topic of V they are placed under (null for a concept anchor).
     *
     * @return array<string, array{content_version_id: string, topic_id: string|null}>
     */
    public function placedSets(string $curriculumId, string $versionId): array
    {
        $sets = [];

        foreach ($this->placement->topicPlacements($curriculumId, $versionId, null, LessonPlacement::BANK_KINDS) as $row) {
            $sets[(string) $row->content_id] ??= ['content_version_id' => (string) $row->content_version_id, 'topic_id' => (string) $row->topic_id];
        }

        foreach ($this->placement->conceptPlacements($curriculumId, $versionId, null, LessonPlacement::BANK_KINDS) as $row) {
            $sets[(string) $row->content_id] ??= ['content_version_id' => (string) $row->content_version_id, 'topic_id' => null];
        }

        return $sets;
    }

    /**
     * Topics of V by id: TopicRef texts ({bn, en}) and the sort key
     * (chapter number, topic position).
     *
     * @param  list<string>  $topicIds
     * @return array<string, array{lineage_id: string, title: array{bn: string|null, en: string|null}, sort: list<int>}>
     */
    public function topics(VersionConcepts $concepts, array $topicIds): array
    {
        if ($topicIds === []) {
            return [];
        }

        $topics = [];

        foreach (DB::table('curriculum_topics as t')
            ->join('curriculum_chapters as ch', 'ch.id', '=', 't.curriculum_chapter_id')
            ->whereIn('t.id', array_values(array_unique($topicIds)))
            ->get(['t.id', 't.lineage_id', 't.position', 'ch.number']) as $row) {
            $topic = $concepts->topicByLineage((string) $row->lineage_id);
            $topics[(string) $row->id] = [
                'lineage_id' => (string) $row->lineage_id,
                'title' => $topic['title'] ?? ['bn' => null, 'en' => null],
                'sort' => [(int) $row->number, (int) $row->position],
            ];
        }

        return $topics;
    }

    /**
     * The questions of the given versions (or the given question ids), in
     * position order, keyed by question id. Each row: id, lineage_id,
     * position, type, number_answer, learning_concept_id, content_version_id,
     * content_id, content_anchor, content_kind, version_status, title
     * ({bn, en}), translations ({bn, en} of prompt, explanation, hint),
     * options (by position: id, position, is_correct, translations of text
     * and feedback, learning_misconception_id), items (by position: id,
     * position, translations of text and match_text) and wrong_numbers
     * ({value, learning_misconception_id} by value).
     *
     * @param  list<string>  $questionIds
     * @param  list<string>  $versionIds
     * @return array<string, array<string, mixed>>
     */
    public static function load(array $questionIds, array $versionIds = []): array
    {
        $questionIds = array_values(array_unique($questionIds));
        $versionIds = array_values(array_unique($versionIds));

        if ($questionIds === [] && $versionIds === []) {
            return [];
        }

        $rows = DB::table('content_check_questions as q')
            ->join('content_versions as v', 'v.id', '=', 'q.content_version_id')
            ->join('contents as c', 'c.id', '=', 'v.content_id')
            ->leftJoin('content_check_question_concepts as qc', 'qc.content_check_question_id', '=', 'q.id')
            ->when($questionIds !== [], fn ($query) => $query->whereIn('q.id', $questionIds))
            ->when($questionIds === [], fn ($query) => $query->whereIn('q.content_version_id', $versionIds))
            ->orderBy('q.position')
            ->orderBy('q.id')
            ->get([
                'q.id', 'q.lineage_id', 'q.position', 'q.type', 'q.number_answer', 'q.content_version_id', 'qc.learning_concept_id',
                'v.content_id', 'v.status as version_status', 'c.anchor as content_anchor', 'c.kind as content_kind',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
        $texts = [];

        foreach (DB::table('content_check_question_translations')->whereIn('content_check_question_id', $ids)
            ->get(['content_check_question_id', 'locale', 'prompt', 'explanation', 'hint']) as $row) {
            $texts[$row->content_check_question_id][$row->locale] = ['prompt' => $row->prompt, 'explanation' => $row->explanation, 'hint' => $row->hint];
        }

        $options = [];

        foreach (DB::table('content_check_options as o')
            ->leftJoin('content_check_option_translations as t', 't.content_check_option_id', '=', 'o.id')
            ->whereIn('o.content_check_question_id', $ids)
            ->orderBy('o.position')
            ->orderBy('o.id')
            ->get(['o.id', 'o.content_check_question_id', 'o.position', 'o.is_correct', 't.locale', 't.text', 't.feedback']) as $row) {
            $options[$row->content_check_question_id][$row->id] ??= [
                'id' => (string) $row->id,
                'position' => (int) $row->position,
                'is_correct' => (bool) $row->is_correct,
                'translations' => ['bn' => null, 'en' => null],
                'learning_misconception_id' => null,
            ];

            if (in_array($row->locale, ['bn', 'en'], true)) {
                $options[$row->content_check_question_id][$row->id]['translations'][$row->locale] = ['text' => $row->text, 'feedback' => $row->feedback];
            }
        }

        $items = [];

        foreach (DB::table('content_check_items as i')
            ->leftJoin('content_check_item_translations as t', 't.content_check_item_id', '=', 'i.id')
            ->whereIn('i.content_check_question_id', $ids)
            ->orderBy('i.position')
            ->orderBy('i.id')
            ->get(['i.id', 'i.content_check_question_id', 'i.position', 't.locale', 't.text', 't.match_text']) as $row) {
            $items[$row->content_check_question_id][$row->id] ??= [
                'id' => (string) $row->id,
                'position' => (int) $row->position,
                'translations' => ['bn' => null, 'en' => null],
            ];

            if (in_array($row->locale, ['bn', 'en'], true)) {
                $items[$row->content_check_question_id][$row->id]['translations'][$row->locale] = ['text' => $row->text, 'match_text' => $row->match_text];
            }
        }

        $wrongNumbers = [];

        foreach (DB::table('content_check_misconception_links')->whereIn('content_check_question_id', $ids)
            ->orderBy('number_value')
            ->orderBy('id')
            ->get(['content_check_question_id', 'content_check_option_id', 'number_value', 'learning_misconception_id']) as $link) {
            if ($link->content_check_option_id !== null) {
                if (isset($options[$link->content_check_question_id][$link->content_check_option_id])) {
                    $options[$link->content_check_question_id][$link->content_check_option_id]['learning_misconception_id'] = (string) $link->learning_misconception_id;
                }
            } else {
                $wrongNumbers[$link->content_check_question_id][] = ['value' => (int) $link->number_value, 'learning_misconception_id' => (string) $link->learning_misconception_id];
            }
        }

        $titles = [];

        foreach (DB::table('content_version_translations')->whereIn('content_version_id', $rows->pluck('content_version_id')->unique()->values()->all())
            ->get(['content_version_id', 'locale', 'title']) as $row) {
            $titles[$row->content_version_id][$row->locale] = $row->title;
        }

        $loaded = [];

        foreach ($rows as $row) {
            $id = (string) $row->id;
            $loaded[$id] = [
                'id' => $id,
                'lineage_id' => (string) $row->lineage_id,
                'position' => (int) $row->position,
                'type' => (string) $row->type,
                'number_answer' => $row->number_answer === null ? null : (int) $row->number_answer,
                'learning_concept_id' => $row->learning_concept_id === null ? null : (string) $row->learning_concept_id,
                'content_version_id' => (string) $row->content_version_id,
                'content_id' => (string) $row->content_id,
                'content_anchor' => (string) $row->content_anchor,
                'content_kind' => (string) $row->content_kind,
                'version_status' => (string) $row->version_status,
                'title' => ['bn' => $titles[$row->content_version_id]['bn'] ?? null, 'en' => $titles[$row->content_version_id]['en'] ?? null],
                'translations' => ['bn' => $texts[$id]['bn'] ?? null, 'en' => $texts[$id]['en'] ?? null],
                'options' => array_values($options[$id] ?? []),
                'items' => array_values($items[$id] ?? []),
                'wrong_numbers' => $wrongNumbers[$id] ?? [],
            ];
        }

        return $loaded;
    }

    /**
     * Per lineage, the number of this institute's in-app checks that have
     * ended (published and past `closes_on`) or were closed and contain it.
     *
     * @param  list<string>  $lineages
     * @return array<string, int>
     */
    public static function usedInEndedChecks(string $instituteId, array $lineages): array
    {
        $lineages = array_values(array_unique($lineages));

        if ($lineages === []) {
            return [];
        }

        $today = LearnerClock::today();

        return DB::table('assessment_items as i')
            ->join('assessments as a', 'a.id', '=', 'i.assessment_id')
            ->where('a.institute_id', $instituteId)
            ->where('a.delivery', 'in_app')
            ->where(fn ($query) => $query->where('a.status', 'closed')
                ->orWhere(fn ($ended) => $ended->where('a.status', 'published')->where('a.closes_on', '<', $today)))
            ->whereIn('i.question_lineage_id', $lineages)
            ->groupBy('i.question_lineage_id')
            ->selectRaw('i.question_lineage_id as lineage, count(distinct a.id) as total')
            ->pluck('total', 'lineage')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * The language of one question (D-137): English only when asked for and
     * every text of the question and its set's title exists in English.
     *
     * @param  array<string, mixed>  $row
     */
    public static function lang(array $row, string $requested): string
    {
        if ($requested !== 'en' || ($row['title']['en'] ?? null) === null) {
            return 'bn';
        }

        $texts = $row['translations']['en'] ?? null;

        if (($texts['prompt'] ?? null) === null || ($texts['explanation'] ?? null) === null) {
            return 'bn';
        }

        foreach ($row['options'] as $option) {
            if (($option['translations']['en']['text'] ?? null) === null) {
                return 'bn';
            }
        }

        foreach ($row['items'] as $item) {
            if (($item['translations']['en']['text'] ?? null) === null
                || ($row['type'] === 'match' && ($item['translations']['en']['match_text'] ?? null) === null)) {
                return 'bn';
            }
        }

        return 'en';
    }

    /**
     * A text of a loaded question, option or item in a language, or null.
     *
     * @param  array<string, mixed>  $entry
     */
    public static function text(array $entry, string $locale, string $key): ?string
    {
        $value = $entry['translations'][$locale][$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The registry ids a question links (options and wrong numbers).
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    public static function linkedMisconceptions(array $row): array
    {
        $ids = [];

        foreach ($row['options'] as $option) {
            if ($option['learning_misconception_id'] !== null) {
                $ids[] = (string) $option['learning_misconception_id'];
            }
        }

        foreach ($row['wrong_numbers'] as $wrong) {
            $ids[] = (string) $wrong['learning_misconception_id'];
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     */
    private static function matches(array $row, array $filters): bool
    {
        $topic = $filters['topic_lineage_id'] ?? null;
        $concept = $filters['learning_concept_id'] ?? null;
        $misconception = $filters['learning_misconception_id'] ?? null;
        $type = $filters['type'] ?? null;

        return ($topic === null || ($row['topic']['lineage_id'] ?? null) === $topic)
            && ($concept === null || $row['learning_concept_id'] === $concept)
            && ($misconception === null || in_array($misconception, self::linkedMisconceptions($row), true))
            && ($type === null || $row['type'] === $type)
            && (! ($filters['paper_only'] ?? false) || in_array($row['type'], self::PAPER_TYPES, true));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function title(array $row): string
    {
        return (string) ($row['title']['bn'] ?? $row['title']['en'] ?? '');
    }
}
