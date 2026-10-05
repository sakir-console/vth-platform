<?php

namespace App\Modules\Content\Checks;

use Illuminate\Support\Facades\DB;

/**
 * The stored check questions of a version as plain arrays (spec §5.3), in
 * four queries whatever their number: the questions with their concept
 * link (T3), their translations, the options with their translations and
 * the items with their translations. Questions, options and items are
 * ordered by position (then id); `learning_concept_id` is null when the
 * question has no link row.
 *
 * Phase 5 (spec §5.2): one more query adds the misconception links: every
 * option carries `learning_misconception_id` (null when not linked) and
 * every question `wrong_numbers` (`{value, learning_misconception_id}` by
 * value, [] when none). Learner presenters never emit either key.
 */
final class CheckQuestionSnapshot
{
    /**
     * @return list<array{
     *     id: string, lineage_id: string, position: int, type: string, number_answer: int|null, learning_concept_id: string|null,
     *     translations: array{bn: array{prompt: string|null, explanation: string|null, hint: string|null}|null, en: array{prompt: string|null, explanation: string|null, hint: string|null}|null},
     *     options: list<array{id: string, lineage_id: string, position: int, is_correct: bool, translations: array{bn: array{text: string|null, feedback: string|null}|null, en: array{text: string|null, feedback: string|null}|null}}>,
     *     items: list<array{id: string, lineage_id: string, position: int, translations: array{bn: array{text: string|null, match_text: string|null, feedback: string|null}|null, en: array{text: string|null, match_text: string|null, feedback: string|null}|null}}>
     * }>
     */
    public static function load(string $versionId): array
    {
        $rows = DB::table('content_check_questions as q')
            ->leftJoin('content_check_question_concepts as c', 'c.content_check_question_id', '=', 'q.id')
            ->where('q.content_version_id', $versionId)
            ->orderBy('q.position')
            ->orderBy('q.id')
            ->get(['q.id', 'q.lineage_id', 'q.position', 'q.type', 'q.number_answer', 'c.learning_concept_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $texts = [];

        foreach (DB::table('content_check_question_translations as t')
            ->join('content_check_questions as q', 'q.id', '=', 't.content_check_question_id')
            ->where('q.content_version_id', $versionId)
            ->get(['t.content_check_question_id', 't.locale', 't.prompt', 't.explanation', 't.hint']) as $row) {
            $texts[$row->content_check_question_id][$row->locale] = ['prompt' => $row->prompt, 'explanation' => $row->explanation, 'hint' => $row->hint];
        }

        $options = [];

        foreach (DB::table('content_check_options as o')
            ->join('content_check_questions as q', 'q.id', '=', 'o.content_check_question_id')
            ->leftJoin('content_check_option_translations as t', 't.content_check_option_id', '=', 'o.id')
            ->where('q.content_version_id', $versionId)
            ->orderBy('o.position')
            ->orderBy('o.id')
            ->get(['o.id', 'o.content_check_question_id', 'o.lineage_id', 'o.position', 'o.is_correct', 't.locale', 't.text', 't.feedback']) as $row) {
            $options[$row->content_check_question_id][$row->id] ??= [
                'id' => $row->id,
                'lineage_id' => $row->lineage_id,
                'position' => (int) $row->position,
                'is_correct' => (bool) $row->is_correct,
                'translations' => ['bn' => null, 'en' => null],
            ];

            if (in_array($row->locale, ['bn', 'en'], true)) {
                $options[$row->content_check_question_id][$row->id]['translations'][$row->locale] = ['text' => $row->text, 'feedback' => $row->feedback];
            }
        }

        $items = [];

        foreach (DB::table('content_check_items as i')
            ->join('content_check_questions as q', 'q.id', '=', 'i.content_check_question_id')
            ->leftJoin('content_check_item_translations as t', 't.content_check_item_id', '=', 'i.id')
            ->where('q.content_version_id', $versionId)
            ->orderBy('i.position')
            ->orderBy('i.id')
            ->get(['i.id', 'i.content_check_question_id', 'i.lineage_id', 'i.position', 't.locale', 't.text', 't.match_text', 't.feedback']) as $row) {
            $items[$row->content_check_question_id][$row->id] ??= [
                'id' => $row->id,
                'lineage_id' => $row->lineage_id,
                'position' => (int) $row->position,
                'translations' => ['bn' => null, 'en' => null],
            ];

            if (in_array($row->locale, ['bn', 'en'], true)) {
                $items[$row->content_check_question_id][$row->id]['translations'][$row->locale] = ['text' => $row->text, 'match_text' => $row->match_text, 'feedback' => $row->feedback];
            }
        }

        $optionLinks = [];
        $wrongNumbers = [];

        foreach (DB::table('content_check_misconception_links')->where('content_version_id', $versionId)->orderBy('number_value')->orderBy('id')
            ->get(['content_check_question_id', 'content_check_option_id', 'number_value', 'learning_misconception_id']) as $link) {
            if ($link->content_check_option_id !== null) {
                $optionLinks[$link->content_check_option_id] = (string) $link->learning_misconception_id;
            } else {
                $wrongNumbers[$link->content_check_question_id][] = ['value' => (int) $link->number_value, 'learning_misconception_id' => (string) $link->learning_misconception_id];
            }
        }

        foreach ($options as $questionId => $byId) {
            foreach ($byId as $optionId => $option) {
                $options[$questionId][$optionId]['learning_misconception_id'] = $optionLinks[$optionId] ?? null;
            }
        }

        return $rows->map(fn (object $row): array => [
            'id' => (string) $row->id,
            'lineage_id' => (string) $row->lineage_id,
            'position' => (int) $row->position,
            'type' => (string) $row->type,
            'number_answer' => $row->number_answer === null ? null : (int) $row->number_answer,
            'learning_concept_id' => $row->learning_concept_id === null ? null : (string) $row->learning_concept_id,
            'translations' => ['bn' => $texts[$row->id]['bn'] ?? null, 'en' => $texts[$row->id]['en'] ?? null],
            'options' => array_values($options[$row->id] ?? []),
            'items' => array_values($items[$row->id] ?? []),
            'wrong_numbers' => $wrongNumbers[$row->id] ?? [],
        ])->values()->all();
    }
}
