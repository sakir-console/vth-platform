<?php

namespace App\Modules\Content\Checks;

use App\Modules\Content\Models\ContentVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes the check questions of a draft (spec §5.4, steps 1a, 8b and 8c)
 * and copies them into a new version. Question → concept links (T3)
 * reference the version's concepts, which the save deletes and re-inserts,
 * so they are detached first and attached again only for concepts the
 * re-pinned version keeps. Questions, options and items are applied as a
 * diff keyed by id: removed rows are deleted children-first, kept rows are
 * updated in place (keeping their lineage), new rows get a server-issued id
 * and lineage. Kept options are all set to incorrect before any update, so
 * swapping the correct option never clashes with
 * `content_check_options_correct_unique`.
 */
final class CheckQuestionWriter
{
    private const CHUNK = 200;

    /**
     * Step 1a: the concept of each question of the version, then every T3
     * row of the version is deleted.
     *
     * @return array<string, string> learning concept id by question id
     */
    public function detachConcepts(ContentVersion $version): array
    {
        $links = DB::table('content_check_question_concepts')->where('content_version_id', $version->id)
            ->pluck('learning_concept_id', 'content_check_question_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        if ($links !== []) {
            DB::table('content_check_question_concepts')->where('content_version_id', $version->id)->delete();
        }

        return $links;
    }

    /**
     * Step 8b: applies the document's questions (the whole list) and
     * answers the concept each question names, by question id, and
     * (Phase 5, spec §5.2) the row id of every question and option path,
     * kept or new, so the misconception links can be re-attached.
     *
     * @param  list<array<string, mixed>>  $questions  CheckQuestionDocument entries
     * @return array{concepts: array<string, string|null>, questions: array<string, string>, options: array<string, string>}
     */
    public function apply(ContentVersion $version, array $questions, Carbon $now): array
    {
        $existing = DB::table('content_check_questions')->where('content_version_id', $version->id)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
        $kept = array_values(array_filter(array_column($questions, 'id')));
        $removed = array_values(array_diff($existing, $kept));

        // 8b.1 Removed questions, children-first.
        if ($removed !== []) {
            $this->deleteOptions(DB::table('content_check_options')->whereIn('content_check_question_id', $removed)->pluck('id')->all());
            $this->deleteItems(DB::table('content_check_items')->whereIn('content_check_question_id', $removed)->pluck('id')->all());
            DB::table('content_check_question_translations')->whereIn('content_check_question_id', $removed)->delete();
            DB::table('content_check_questions')->whereIn('id', $removed)->delete();
        }

        // 8b.2 Removed options and items of kept questions.
        if ($kept !== []) {
            $keptOptions = array_values(array_filter(array_merge(...array_map(fn (array $question): array => array_column($question['options'], 'id'), $questions))));
            $keptItems = array_values(array_filter(array_merge(...array_map(fn (array $question): array => array_column($question['items'], 'id'), $questions))));

            $this->deleteOptions(DB::table('content_check_options')->whereIn('content_check_question_id', $kept)->whereNotIn('id', $keptOptions)->pluck('id')->all());
            $this->deleteItems(DB::table('content_check_items')->whereIn('content_check_question_id', $kept)->whereNotIn('id', $keptItems)->pluck('id')->all());

            // 8b.3 Every remaining option of a kept question is now a kept option.
            DB::table('content_check_options')->whereIn('content_check_question_id', $kept)->where('is_correct', true)->update(['is_correct' => false]);
        }

        $concepts = [];
        $questionIds = [];
        $optionIds = [];
        $newQuestions = [];
        $newOptions = [];
        $newItems = [];
        $questionTexts = [];
        $optionTexts = [];
        $itemTexts = [];

        foreach ($questions as $question) {
            $type = $question['type']->value;

            if ($question['id'] !== null) {
                // 8b.4 Kept questions.
                $questionId = $question['id'];
                DB::table('content_check_questions')->where('id', $questionId)->update([
                    'position' => $question['position'], 'number_answer' => $question['number_answer'], 'updated_at' => $now,
                ]);
            } else {
                // 8b.5 New questions.
                $questionId = self::newId();
                $newQuestions[] = [
                    'id' => $questionId, 'content_version_id' => $version->id, 'lineage_id' => self::newId(), 'position' => $question['position'],
                    'type' => $type, 'number_answer' => $question['number_answer'], 'created_at' => $now, 'updated_at' => $now,
                ];
            }

            $concepts[$questionId] = $question['learning_concept_id'];
            $questionIds[$question['path']] = $questionId;
            $questionTexts[$questionId] = $question['translations'];

            foreach ($question['options'] as $option) {
                if ($option['id'] !== null) {
                    $optionId = $option['id'];
                    DB::table('content_check_options')->where('id', $optionId)->update([
                        'position' => $option['position'], 'is_correct' => $option['is_correct'], 'updated_at' => $now,
                    ]);
                } else {
                    $optionId = self::newId();
                    $newOptions[] = [
                        'id' => $optionId, 'content_check_question_id' => $questionId, 'question_type' => $type, 'lineage_id' => self::newId(),
                        'position' => $option['position'], 'is_correct' => $option['is_correct'], 'created_at' => $now, 'updated_at' => $now,
                    ];
                }

                $optionTexts[$optionId] = $option['translations'];
                $optionIds[$option['path']] = $optionId;
            }

            foreach ($question['items'] as $item) {
                if ($item['id'] !== null) {
                    $itemId = $item['id'];
                    DB::table('content_check_items')->where('id', $itemId)->update(['position' => $item['position'], 'updated_at' => $now]);
                } else {
                    $itemId = self::newId();
                    $newItems[] = [
                        'id' => $itemId, 'content_check_question_id' => $questionId, 'question_type' => $type, 'lineage_id' => self::newId(),
                        'position' => $item['position'], 'created_at' => $now, 'updated_at' => $now,
                    ];
                }

                $itemTexts[$itemId] = $item['translations'];
            }
        }

        foreach ([['content_check_questions', $newQuestions], ['content_check_options', $newOptions], ['content_check_items', $newItems]] as [$table, $rows]) {
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }

        // 8b.6 and 8b.7 Translations per language: upserted, or deleted when null.
        $this->texts('content_check_question_translations', 'content_check_question_id', ['prompt', 'explanation', 'hint'], $questionTexts, $now);
        $this->texts('content_check_option_translations', 'content_check_option_id', ['text', 'feedback'], $optionTexts, $now);
        $this->texts('content_check_item_translations', 'content_check_item_id', ['text', 'match_text', 'feedback'], $itemTexts, $now);

        return ['concepts' => $concepts, 'questions' => $questionIds, 'options' => $optionIds];
    }

    /**
     * Step 8c: one T3 row per question whose concept the re-pinned version
     * keeps; other questions keep no link (submit reports
     * `check_concept_missing`).
     *
     * @param  array<string, string|null>  $conceptByQuestion
     * @param  list<string>  $keptConcepts
     */
    public function attachConcepts(ContentVersion $version, array $conceptByQuestion, array $keptConcepts, Carbon $now): void
    {
        $kept = array_flip($keptConcepts);
        $rows = [];

        foreach ($conceptByQuestion as $questionId => $conceptId) {
            if ($conceptId !== null && isset($kept[$conceptId])) {
                $rows[] = ['content_check_question_id' => (string) $questionId, 'content_version_id' => $version->id, 'learning_concept_id' => $conceptId, 'created_at' => $now];
            }
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('content_check_question_concepts')->insert($chunk);
        }
    }

    /**
     * Copies the questions of a version into a new draft: new ids, the same
     * lineages, every translation; concept links only for concepts the new
     * draft keeps.
     *
     * @param  list<string>  $keptConcepts
     */
    public function copy(ContentVersion $from, ContentVersion $to, array $keptConcepts, Carbon $now): void
    {
        $questions = DB::table('content_check_questions')->where('content_version_id', $from->id)->orderBy('position')->orderBy('id')->get();

        if ($questions->isEmpty()) {
            return;
        }

        $questionIds = [];

        foreach ($questions as $question) {
            $questionIds[$question->id] = self::newId();
        }

        $this->insert('content_check_questions', $questions->map(fn (object $row): array => [
            'id' => $questionIds[$row->id], 'content_version_id' => $to->id, 'lineage_id' => $row->lineage_id, 'position' => $row->position,
            'type' => $row->type, 'number_answer' => $row->number_answer, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        $this->insert('content_check_question_translations', DB::table('content_check_question_translations')->whereIn('content_check_question_id', array_keys($questionIds))->get()
            ->map(fn (object $row): array => [
                'content_check_question_id' => $questionIds[$row->content_check_question_id], 'locale' => $row->locale, 'prompt' => $row->prompt,
                'explanation' => $row->explanation, 'hint' => $row->hint, 'created_at' => $now, 'updated_at' => $now,
            ])->all());

        $options = DB::table('content_check_options')->whereIn('content_check_question_id', array_keys($questionIds))->orderBy('id')->get();
        $optionIds = [];

        foreach ($options as $option) {
            $optionIds[$option->id] = self::newId();
        }

        $this->insert('content_check_options', $options->map(fn (object $row): array => [
            'id' => $optionIds[$row->id], 'content_check_question_id' => $questionIds[$row->content_check_question_id], 'question_type' => $row->question_type,
            'lineage_id' => $row->lineage_id, 'position' => $row->position, 'is_correct' => (bool) $row->is_correct, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        $this->insert('content_check_option_translations', $optionIds === [] ? [] : DB::table('content_check_option_translations')->whereIn('content_check_option_id', array_keys($optionIds))->get()
            ->map(fn (object $row): array => [
                'content_check_option_id' => $optionIds[$row->content_check_option_id], 'locale' => $row->locale, 'text' => $row->text,
                'feedback' => $row->feedback, 'created_at' => $now, 'updated_at' => $now,
            ])->all());

        $items = DB::table('content_check_items')->whereIn('content_check_question_id', array_keys($questionIds))->orderBy('id')->get();
        $itemIds = [];

        foreach ($items as $item) {
            $itemIds[$item->id] = self::newId();
        }

        $this->insert('content_check_items', $items->map(fn (object $row): array => [
            'id' => $itemIds[$row->id], 'content_check_question_id' => $questionIds[$row->content_check_question_id], 'question_type' => $row->question_type,
            'lineage_id' => $row->lineage_id, 'position' => $row->position, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
        $this->insert('content_check_item_translations', $itemIds === [] ? [] : DB::table('content_check_item_translations')->whereIn('content_check_item_id', array_keys($itemIds))->get()
            ->map(fn (object $row): array => [
                'content_check_item_id' => $itemIds[$row->content_check_item_id], 'locale' => $row->locale, 'text' => $row->text,
                'match_text' => $row->match_text, 'feedback' => $row->feedback, 'created_at' => $now, 'updated_at' => $now,
            ])->all());

        $links = [];

        foreach (DB::table('content_check_question_concepts')->where('content_version_id', $from->id)->get() as $link) {
            if (isset($questionIds[$link->content_check_question_id])) {
                $links[$questionIds[$link->content_check_question_id]] = (string) $link->learning_concept_id;
            }
        }

        $this->attachConcepts($to, $links, $keptConcepts, $now);
    }

    /**
     * @param  list<mixed>  $ids
     */
    private function deleteOptions(array $ids): void
    {
        if ($ids !== []) {
            DB::table('content_check_option_translations')->whereIn('content_check_option_id', $ids)->delete();
            DB::table('content_check_options')->whereIn('id', $ids)->delete();
        }
    }

    /**
     * @param  list<mixed>  $ids
     */
    private function deleteItems(array $ids): void
    {
        if ($ids !== []) {
            DB::table('content_check_item_translations')->whereIn('content_check_item_id', $ids)->delete();
            DB::table('content_check_items')->whereIn('id', $ids)->delete();
        }
    }

    /**
     * Upserts the translation rows of each owner, deleting a language that
     * is null.
     *
     * @param  list<string>  $columns
     * @param  array<string, array{bn: array<string, string|null>|null, en: array<string, string|null>|null}>  $textsByOwner
     */
    private function texts(string $table, string $owner, array $columns, array $textsByOwner, Carbon $now): void
    {
        $upserts = [];
        $deletes = ['bn' => [], 'en' => []];

        foreach ($textsByOwner as $id => $translations) {
            foreach (['bn', 'en'] as $locale) {
                $texts = $translations[$locale];

                if ($texts === null) {
                    $deletes[$locale][] = (string) $id;

                    continue;
                }

                $upserts[] = [$owner => (string) $id, 'locale' => $locale, ...array_intersect_key($texts, array_flip($columns)), 'created_at' => $now, 'updated_at' => $now];
            }
        }

        foreach ($deletes as $locale => $ids) {
            if ($ids !== []) {
                DB::table($table)->whereIn($owner, $ids)->where('locale', $locale)->delete();
            }
        }

        foreach (array_chunk($upserts, self::CHUNK) as $chunk) {
            DB::table($table)->upsert($chunk, [$owner, 'locale'], [...$columns, 'updated_at']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    private static function newId(): string
    {
        return strtolower((string) Str::ulid());
    }
}
