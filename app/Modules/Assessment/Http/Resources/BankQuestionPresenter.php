<?php

namespace App\Modules\Assessment\Http\Resources;

use App\Modules\Assessment\Support\PaperAnswer;
use App\Modules\Assessment\Support\QuestionBank;
use App\Modules\Content\Http\Resources\CheckQuestionPresenter;
use App\Modules\Content\Support\LocaleResolver;
use App\Modules\Learning\Support\VersionConcepts;

/**
 * A BankQuestion (spec §8.1): a question of a question set with its answer
 * key and its wrong-answer links, for the teacher only (staff data, D-227).
 * Options are lettered A–D in their authored order (the printed paper's
 * letters). Misconceptions are named from the class subject's **current**
 * curriculum version; a link whose misconception is missing from it shows
 * `misconception: null` on its option and its wrong number is left out
 * (D-226).
 */
final class BankQuestionPresenter
{
    /**
     * @param  array<string, mixed>  $row  a QuestionBank::load() row, with `topic` (or null)
     * @param  VersionConcepts|null  $pinned  the version to name a concept the current one lacks
     * @return array<string, mixed>
     */
    public static function present(array $row, VersionConcepts $current, ?VersionConcepts $pinned, int $used, string $requested): array
    {
        $lang = QuestionBank::lang($row, $requested);
        $type = (string) $row['type'];
        $prompt = QuestionBank::text($row, $lang, 'prompt') ?? '';
        $options = [];
        $wrongNumbers = [];

        foreach ($row['options'] as $index => $option) {
            $misconception = $option['learning_misconception_id'] === null ? null : $current->staffMisconception((string) $option['learning_misconception_id'], $requested);
            $options[] = [
                'letter' => PaperAnswer::letterOf((int) $option['position']) ?? PaperAnswer::letterOf($index + 1) ?? 'D',
                'text' => QuestionBank::text($option, $lang, 'text') ?? '',
                'is_correct' => (bool) $option['is_correct'],
                'misconception' => $misconception,
            ];
        }

        foreach ($row['wrong_numbers'] as $wrong) {
            $misconception = $current->staffMisconception((string) $wrong['learning_misconception_id'], $requested);

            if ($misconception !== null) {
                $wrongNumbers[] = ['value' => (int) $wrong['value'], 'misconception' => $misconception];
            }
        }

        return [
            'question_id' => $row['id'],
            'lineage_id' => $row['lineage_id'],
            'content_id' => $row['content_id'],
            'content_version_id' => $row['content_version_id'],
            'content_title' => LocaleResolver::pick($row['title'], $lang) ?? '',
            'lang' => $lang,
            'type' => $type,
            'prompt' => $prompt,
            'explanation' => QuestionBank::text($row, $lang, 'explanation') ?? '',
            'hint' => QuestionBank::text($row, $lang, 'hint'),
            'sentence' => $type === 'blank' ? CheckQuestionPresenter::sentence($prompt, (string) config('vth.content.checks.blank_marker')) : null,
            'concept' => self::concept((string) $row['learning_concept_id'], $current, $pinned, $requested),
            'topic' => self::topic($row['topic'] ?? null, $current, $requested),
            'options' => $options,
            'items' => array_map(fn (array $item): array => [
                'position' => (int) $item['position'],
                'text' => QuestionBank::text($item, $lang, 'text') ?? '',
                'match_text' => $type === 'match' ? (QuestionBank::text($item, $lang, 'match_text') ?? '') : null,
            ], $row['items']),
            'number_answer' => $type === 'number' ? $row['number_answer'] : null,
            'wrong_numbers' => $wrongNumbers,
            'markable_on_paper' => in_array($type, QuestionBank::PAPER_TYPES, true),
            'used_in_ended_checks' => $used,
        ];
    }

    /**
     * A ConceptRef from the current version, else the pinned one, else a
     * bare reference.
     *
     * @return array<string, mixed>
     */
    public static function concept(string $conceptId, VersionConcepts $current, ?VersionConcepts $pinned, string $requested): array
    {
        return $current->ref($conceptId, $requested)
            ?? $pinned?->ref($conceptId, $requested)
            ?? ['learning_concept_id' => $conceptId, 'key' => '', 'name' => '', 'lang' => 'bn', 'role' => 'taught', 'level_number' => null];
    }

    /**
     * A TopicRef in the curriculum's resolved language, or null.
     *
     * @param  array<string, mixed>|null  $topic
     * @return array{lineage_id: string, title: string, lang: string}|null
     */
    public static function topic(?array $topic, VersionConcepts $concepts, string $requested): ?array
    {
        if ($topic === null) {
            return null;
        }

        $locale = $concepts->locale($requested);

        return ['lineage_id' => (string) $topic['lineage_id'], 'title' => LocaleResolver::pick($topic['title'], $locale) ?? '', 'lang' => $locale];
    }
}
