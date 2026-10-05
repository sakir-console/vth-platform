<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Enums\CheckQuestionType;
use App\Modules\Content\Support\LocaleResolver;

/**
 * Staff shapes of check questions (spec §5.5, §9.2). Both are shown only
 * behind `platform.content.view` and carry the answers:
 *
 * - editor(): an EditorCheckQuestion, both languages, correctness, the
 *   number answer, the concept and the items in their correct order;
 * - preview(): PreviewCheckQuestion entries in the lesson's resolved
 *   language, as the reviewer checks them. An incomplete draft gives '' for
 *   missing required text, as the delivery does.
 *
 * Learners never see these shapes: learner presenters emit their own,
 * answer-free keys.
 *
 * Phase 5 (spec §8.4): editor options carry `learning_misconception_id`
 * and editor questions `wrong_numbers`; preview options carry the linked
 * `misconception` (key and staff title in the preview's language) and
 * preview questions `wrong_numbers` with theirs.
 */
final class CheckQuestionPresenter
{
    /**
     * @param  array<string, mixed>  $question  a CheckQuestionSnapshot entry
     * @return array<string, mixed>
     */
    public static function editor(array $question): array
    {
        return [
            'id' => $question['id'],
            'lineage_id' => $question['lineage_id'],
            'position' => $question['position'],
            'type' => $question['type'],
            'learning_concept_id' => $question['learning_concept_id'],
            'number_answer' => $question['number_answer'],
            'translations' => self::both($question['translations'], ['prompt', 'explanation', 'hint']),
            'options' => array_map(fn (array $option): array => [
                'id' => $option['id'],
                'lineage_id' => $option['lineage_id'],
                'position' => $option['position'],
                'is_correct' => $option['is_correct'],
                'translations' => self::both($option['translations'], ['text', 'feedback']),
                'learning_misconception_id' => $option['learning_misconception_id'] ?? null,
            ], $question['options']),
            'items' => array_map(fn (array $item): array => [
                'id' => $item['id'],
                'lineage_id' => $item['lineage_id'],
                'position' => $item['position'],
                'translations' => self::both($item['translations'], ['text', 'match_text', 'feedback']),
            ], $question['items']),
            'wrong_numbers' => array_map(fn (array $wrong): array => [
                'value' => (int) $wrong['value'],
                'learning_misconception_id' => $wrong['learning_misconception_id'],
            ], $question['wrong_numbers'] ?? []),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $questions  CheckQuestionSnapshot entries
     * @param  list<array{learning_concept_id: string, key: string, name: array{bn: string|null, en: string|null}}>  $concepts  ContentPresenter::concepts() of the version
     * @param  array<string, array<string, mixed>>  $misconceptions  the pinned catalogue by registry id (CurriculumOutline::misconceptions())
     * @return list<array<string, mixed>>
     */
    public static function preview(array $questions, string $locale, array $concepts, array $misconceptions = []): array
    {
        $byId = [];

        foreach ($concepts as $concept) {
            $byId[$concept['learning_concept_id']] = $concept;
        }

        $marker = (string) config('vth.content.checks.blank_marker');

        $misconception = fn (?string $id): ?array => $id === null || ! isset($misconceptions[$id]) ? null : self::misconceptionRef($misconceptions[$id], $locale);

        return array_map(function (array $question) use ($locale, $byId, $marker, $misconception): array {
            $type = CheckQuestionType::from($question['type']);
            $texts = $question['translations'][$locale] ?? null;
            $prompt = self::string($texts['prompt'] ?? null);
            $concept = $question['learning_concept_id'] === null ? null : ($byId[$question['learning_concept_id']] ?? null);
            $hinted = in_array($type, [CheckQuestionType::Number, CheckQuestionType::Match, CheckQuestionType::Order], true);

            return [
                'id' => $question['id'],
                'position' => $question['position'],
                'type' => $question['type'],
                'concept' => $concept === null ? null : [
                    'learning_concept_id' => $concept['learning_concept_id'],
                    'key' => $concept['key'],
                    'name' => LocaleResolver::pick($concept['name'], $locale) ?? '',
                ],
                'prompt' => $prompt,
                'explanation' => self::string($texts['explanation'] ?? null),
                'hint' => $hinted ? self::string($texts['hint'] ?? null) : null,
                'number_answer' => $question['number_answer'],
                'options' => array_map(fn (array $option): array => [
                    'id' => $option['id'],
                    'text' => self::string($option['translations'][$locale]['text'] ?? null),
                    'feedback' => $option['translations'][$locale]['feedback'] ?? null,
                    'is_correct' => $option['is_correct'],
                    'misconception' => $misconception($option['learning_misconception_id'] ?? null),
                ], $question['options']),
                'items' => array_map(fn (array $item): array => [
                    'id' => $item['id'],
                    'text' => self::string($item['translations'][$locale]['text'] ?? null),
                    'match_text' => $type === CheckQuestionType::Match ? self::string($item['translations'][$locale]['match_text'] ?? null) : null,
                    'feedback' => $item['translations'][$locale]['feedback'] ?? null,
                ], $question['items']),
                'sentence' => $type === CheckQuestionType::Blank ? self::sentence($prompt, $marker) : null,
                'wrong_numbers' => array_values(array_filter(array_map(fn (array $wrong): ?array => ($ref = $misconception($wrong['learning_misconception_id'])) === null ? null : [
                    'value' => (int) $wrong['value'],
                    'misconception' => $ref,
                ], $question['wrong_numbers'] ?? []))),
            ];
        }, $questions);
    }

    /**
     * A staff reference to a catalogued misconception in the language of
     * the preview, falling back to Bangla.
     *
     * @param  array<string, mixed>  $misconception  a CurriculumOutline::misconceptions() entry
     * @return array{learning_misconception_id: string, key: string, title: string}
     */
    public static function misconceptionRef(array $misconception, string $locale): array
    {
        return [
            'learning_misconception_id' => (string) $misconception['learning_misconception_id'],
            'key' => (string) $misconception['key'],
            'title' => LocaleResolver::pick($misconception['title'], $locale) ?? '',
        ];
    }

    /**
     * A blank prompt split at its gap (the first marker).
     *
     * @return array{before: string, after: string}
     */
    public static function sentence(string $prompt, string $marker): array
    {
        $at = strpos($prompt, $marker);

        return $at === false
            ? ['before' => $prompt, 'after' => '']
            : ['before' => substr($prompt, 0, $at), 'after' => substr($prompt, $at + strlen($marker))];
    }

    /**
     * @param  array{bn: array<string, mixed>|null, en: array<string, mixed>|null}  $translations
     * @param  list<string>  $keys
     * @return array{bn: array<string, mixed>|null, en: array<string, mixed>|null}
     */
    private static function both(array $translations, array $keys): array
    {
        $pick = fn (?array $texts): ?array => $texts === null ? null
            : array_combine($keys, array_map(fn (string $key): mixed => $texts[$key] ?? null, $keys));

        return ['bn' => $pick($translations['bn'] ?? null), 'en' => $pick($translations['en'] ?? null)];
    }

    private static function string(mixed $text): string
    {
        return is_string($text) ? $text : '';
    }
}
