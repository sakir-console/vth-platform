<?php

namespace App\Modules\Content\Checks;

use App\Modules\Content\Enums\CheckQuestionType;
use App\Modules\Content\Enums\ContentKind;

/**
 * What keeps the check questions of a version from being submitted (spec
 * §5.3, D-150, D-152, D-191), from the stored snapshot. Counts depend on
 * the content kind; texts are required in Bangla and, once the version has
 * any English, in English too (all-or-nothing). Wrong-option feedback is
 * required, feedback on the correct option and a pair's feedback are not.
 */
final class CheckQuestionProblems
{
    /**
     * The number of questions of a lesson or refresher.
     *
     * @param  array<string, mixed>  $state  ContentProblems::state()
     * @param  callable(string, array<string, string>=): void  $add
     */
    public static function counts(array $state, callable $add): void
    {
        $limits = (array) config('vth.content.checks');
        $count = count($state['check_questions'] ?? []);

        if ($state['kind'] === ContentKind::Refresher->value) {
            if ($count > (int) $limits['refresher_max']) {
                $add('checks_too_many');
            }

            return;
        }

        if ($count === 0 && (bool) $limits['required_for_lessons']) {
            $add('checks_required');
        } elseif ($count > 0 && $count < (int) $limits['lesson_min_when_present']) {
            $add('checks_too_few');
        }
    }

    /**
     * Problems of each question that do not depend on a language.
     *
     * @param  array<string, mixed>  $state
     * @param  callable(string, array<string, string>=): void  $add
     */
    public static function structure(array $state, callable $add): void
    {
        $limits = (array) config('vth.content.checks');

        foreach ($state['check_questions'] ?? [] as $question) {
            $type = CheckQuestionType::from($question['type']);
            $ids = ['check_question_id' => $question['id']];

            if ($type->hasOptions()) {
                if (count($question['options']) < (int) $limits['options_min']) {
                    $add('check_options_too_few', $ids);
                }

                if (! in_array(true, array_column($question['options'], 'is_correct'), true)) {
                    $add('check_answer_missing', $ids);
                }
            }

            if ($type === CheckQuestionType::Number && $question['number_answer'] === null) {
                $add('check_answer_missing', $ids);
            }

            if ($type->hasItems()) {
                $min = (int) ($type === CheckQuestionType::Match ? $limits['match_pairs_min'] : $limits['order_items_min']);

                if (count($question['items']) < $min) {
                    $add('check_items_too_few', $ids);
                }
            }

            if ($question['learning_concept_id'] === null) {
                $add('check_concept_missing', $ids);
            }
        }
    }

    /**
     * Text problems of every question in the required locales. A question
     * without an English row is `english_incomplete`; its options and items
     * are then not checked in English.
     *
     * @param  array<string, mixed>  $state
     * @param  list<string>  $locales
     * @param  callable(string, array<string, string>=): void  $add
     */
    public static function text(array $state, array $locales, callable $add): void
    {
        $marker = (string) config('vth.content.checks.blank_marker');

        foreach ($state['check_questions'] ?? [] as $question) {
            $type = CheckQuestionType::from($question['type']);
            $id = $question['id'];

            foreach ($locales as $locale) {
                $texts = $question['translations'][$locale];

                if ($texts === null && $locale === 'en') {
                    $add('english_incomplete', ['check_question_id' => $id]);

                    continue;
                }

                $ids = ['check_question_id' => $id, 'locale' => $locale];
                $prompt = self::filled($texts['prompt'] ?? null);

                if ($prompt === null) {
                    $add('check_prompt_missing', $ids);
                } elseif ($type === CheckQuestionType::Blank && ! self::oneMarker($prompt, $marker)) {
                    $add('check_blank_marker', $ids);
                }

                if (self::filled($texts['explanation'] ?? null) === null) {
                    $add('check_explanation_missing', $ids);
                }

                if (in_array($type, [CheckQuestionType::Number, CheckQuestionType::Match, CheckQuestionType::Order], true)
                    && self::filled($texts['hint'] ?? null) === null) {
                    $add('check_hint_missing', $ids);
                }

                self::optionTexts($question, $locale, $add);
                self::itemTexts($question, $type, $locale, $add);
            }
        }
    }

    /**
     * Whether any question, option or item has an English row.
     *
     * @param  array<string, mixed>  $state
     */
    public static function hasEnglish(array $state): bool
    {
        foreach ($state['check_questions'] ?? [] as $question) {
            if ($question['translations']['en'] !== null) {
                return true;
            }

            foreach ([...$question['options'], ...$question['items']] as $child) {
                if ($child['translations']['en'] !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  callable(string, array<string, string>=): void  $add
     */
    private static function optionTexts(array $question, string $locale, callable $add): void
    {
        $seen = [];
        $duplicate = false;

        foreach ($question['options'] as $option) {
            $ids = ['check_question_id' => $question['id'], 'check_option_id' => $option['id'], 'locale' => $locale];
            $text = self::filled($option['translations'][$locale]['text'] ?? null);

            if ($text === null) {
                $add('check_option_text_missing', $ids);
            } else {
                $duplicate = $duplicate || isset($seen[$text]);
                $seen[$text] = true;
            }

            if (! $option['is_correct'] && self::filled($option['translations'][$locale]['feedback'] ?? null) === null) {
                $add('check_feedback_missing', $ids);
            }
        }

        if ($duplicate) {
            $add('check_texts_duplicate', ['check_question_id' => $question['id'], 'locale' => $locale]);
        }
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  callable(string, array<string, string>=): void  $add
     */
    private static function itemTexts(array $question, CheckQuestionType $type, string $locale, callable $add): void
    {
        $left = [];
        $right = [];
        $duplicate = false;

        foreach ($question['items'] as $item) {
            $texts = $item['translations'][$locale] ?? null;
            $text = self::filled($texts['text'] ?? null);
            $match = self::filled($texts['match_text'] ?? null);

            if ($text === null || ($type === CheckQuestionType::Match && $match === null)) {
                $add('check_item_text_missing', ['check_question_id' => $question['id'], 'check_item_id' => $item['id'], 'locale' => $locale]);
            }

            if ($text !== null) {
                $duplicate = $duplicate || isset($left[$text]);
                $left[$text] = true;
            }

            if ($type === CheckQuestionType::Match && $match !== null) {
                $duplicate = $duplicate || isset($right[$match]);
                $right[$match] = true;
            }
        }

        if ($duplicate) {
            $add('check_texts_duplicate', ['check_question_id' => $question['id'], 'locale' => $locale]);
        }
    }

    /**
     * Exactly one gap: the marker once and no other underscore.
     */
    private static function oneMarker(string $prompt, string $marker): bool
    {
        return substr_count($prompt, $marker) === 1 && substr_count($prompt, '_') === strlen($marker);
    }

    private static function filled(mixed $text): ?string
    {
        return is_string($text) && $text !== '' ? $text : null;
    }
}
