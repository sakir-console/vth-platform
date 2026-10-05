<?php

namespace App\Modules\Content\Checks;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Enums\CheckQuestionType;
use App\Support\Localization\BengaliDigits;
use App\Support\Text\PlainText;

/**
 * The check questions of a document input (`ContentDocumentInput.check_questions`,
 * spec §5.1) after the rules that need no database. Every question, option
 * and item is checked and cleaned; errors are collected at their paths.
 * Texts are cleaned before the length rules, and a language whose texts
 * are all empty after cleaning is normalised to null, so the save deletes
 * that translation row instead of violating a `not_empty` CHECK.
 *
 * Phase 5 (spec §5.2, D-202): a wrong option of a choice or blank question
 * may name a `learning_misconception_id` (never the correct option), and a
 * number question may list up to `wrong_numbers_max` distinct
 * `wrong_numbers` `{value, learning_misconception_id}`. Whether a
 * misconception is declared in the catalogue is checked against the
 * database by SaveContentDocument. The number of questions is capped by
 * the caller (20 for a question set, 8 otherwise).
 */
final class CheckQuestionDocument
{
    /** Server-owned fields of questions, options, items and slides. */
    public const PROHIBITED = [
        'lineage_id', 'position', 'content_version_id', 'correct_question_id',
        'question_type', 'slide_type', 'visual_media_kind', 'audio_media_kind',
    ];

    public const QUESTION_KEYS = ['id', 'type', 'learning_concept_id', 'number_answer', 'translations', 'options', 'items', 'wrong_numbers'];

    public const OPTION_KEYS = ['id', 'is_correct', 'translations', 'learning_misconception_id'];

    private const WRONG_NUMBER_KEYS = ['value', 'learning_misconception_id'];

    private const ITEM_KEYS = ['id', 'translations'];

    /**
     * @param  list<string>  $conceptIds  the document's own concepts
     * @param  array<string, list<string>>  $errors
     * @param  int|null  $max  the most questions the version's kind allows (default `vth.content.checks.max_per_version`)
     * @return list<array<string, mixed>> the parsed questions in position order
     */
    public static function parse(mixed $input, array $conceptIds, array &$errors, ?int $max = null): array
    {
        if (! is_array($input) || ! array_is_list($input)) {
            $errors['check_questions'][] = BlockSchema::message('list', 'check_questions');

            return [];
        }

        $max ??= (int) config('vth.content.checks.max_per_version');

        if (count($input) > $max) {
            $errors['check_questions'][] = BlockSchema::message('max.array', 'check_questions', ['max' => $max]);

            return [];
        }

        $questions = [];
        $seen = ['question' => [], 'option' => [], 'item' => []];

        foreach ($input as $index => $question) {
            $parsed = self::question($question, "check_questions.{$index}", $conceptIds, $seen, $errors);

            if ($parsed !== null) {
                $questions[] = [...$parsed, 'position' => $index + 1];
            }
        }

        return $questions;
    }

    /**
     * @param  list<string>  $conceptIds
     * @param  array<string, array<string, true>>  $seen
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>|null
     */
    private static function question(mixed $question, string $path, array $conceptIds, array &$seen, array &$errors): ?array
    {
        if (! self::isObject($question)) {
            $errors[$path][] = BlockSchema::message('array', 'check_questions');

            return null;
        }

        self::keys($question, self::QUESTION_KEYS, $path, $errors);
        $id = self::id($question, $path, 'question', $seen, $errors);
        $type = is_string($question['type'] ?? null) ? CheckQuestionType::tryFrom($question['type']) : null;

        if ($type === null) {
            $errors[$path.'.type'][] = BlockSchema::message(array_key_exists('type', $question) ? 'in' : 'required', 'type');

            return null;
        }

        $concept = $question['learning_concept_id'] ?? null;

        if ($concept !== null) {
            if (! is_string($concept) || ! self::isUlid($concept)) {
                $errors[$path.'.learning_concept_id'][] = BlockSchema::message('ulid', 'learning_concept_id');
                $concept = null;
            } else {
                $concept = strtolower($concept);

                if (! in_array($concept, $conceptIds, true)) {
                    $errors[$path.'.learning_concept_id'][] = (string) __('content.validation.check_concept_not_in_lesson');
                    $concept = null;
                }
            }
        }

        $answer = self::numberAnswer($question, $type, $path, $errors);
        $translations = self::translations($question, $path, $errors, function (mixed $body, string $localePath) use ($type, &$errors): ?array {
            return self::questionTexts($body, $type, $localePath, $errors);
        });

        return [
            'id' => $id,
            'type' => $type,
            'learning_concept_id' => $concept,
            'number_answer' => $answer,
            'translations' => $translations,
            'options' => self::options($question['options'] ?? [], $type, $path, $seen, $errors),
            'items' => self::items($question['items'] ?? [], $type, $path, $seen, $errors),
            'wrong_numbers' => self::wrongNumbers($question, $type, $path, $errors),
            'path' => $path,
        ];
    }

    /**
     * Phase 5: the expected wrong numbers of a number question, each linked
     * to a misconception; absent or null means none.
     *
     * @param  array<string, mixed>  $question
     * @param  array<string, list<string>>  $errors
     * @return list<array{value: int, learning_misconception_id: string, path: string}>
     */
    private static function wrongNumbers(array $question, CheckQuestionType $type, string $path, array &$errors): array
    {
        $path .= '.wrong_numbers';
        $input = $question['wrong_numbers'] ?? null;

        if ($input === null || $input === []) {
            return [];
        }

        if ($type !== CheckQuestionType::Number) {
            $errors[$path][] = BlockSchema::message('prohibited', 'wrong_numbers');

            return [];
        }

        if (! is_array($input) || ! array_is_list($input)) {
            $errors[$path][] = BlockSchema::message('list', 'wrong_numbers');

            return [];
        }

        $max = (int) config('vth.misconceptions.wrong_numbers_max');

        if (count($input) > $max) {
            $errors[$path][] = BlockSchema::message('max.array', 'wrong_numbers', ['max' => $max]);

            return [];
        }

        $parsed = [];
        $seen = [];

        foreach ($input as $index => $entry) {
            $entryPath = "{$path}.{$index}";

            if (! self::isObject($entry)) {
                $errors[$entryPath][] = BlockSchema::message('array', 'wrong_numbers');

                continue;
            }

            self::keys($entry, self::WRONG_NUMBER_KEYS, $entryPath, $errors);
            $value = self::number($entry['value'] ?? null);

            if ($value === null) {
                $errors[$entryPath.'.value'][] = (string) __('content.validation.wrong_number_format');
            } elseif (isset($seen[$value])) {
                $errors[$entryPath.'.value'][] = (string) __('content.validation.wrong_number_duplicate');
                $value = null;
            } else {
                $seen[$value] = true;
            }

            $misconception = self::misconception($entry, $entryPath, true, $errors);

            if ($value !== null && $misconception !== null) {
                $parsed[] = ['value' => $value, 'learning_misconception_id' => $misconception, 'path' => $entryPath];
            }
        }

        return $parsed;
    }

    /**
     * A whole number within the check number range, from an int or a
     * string of Latin or Bengali digits; null otherwise.
     */
    private static function number(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim(BengaliDigits::toLatin($value));
            $value = preg_match('/^[+-]?\d{1,6}$/', $value) === 1 ? (int) $value : null;
        } elseif (! is_int($value)) {
            return null;
        }

        return $value === null || $value < (int) config('vth.content.checks.number_min') || $value > (int) config('vth.content.checks.number_max') ? null : $value;
    }

    /**
     * The `learning_misconception_id` of a node: a lower-cased ULID, or null
     * when absent (and not required).
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, list<string>>  $errors
     */
    private static function misconception(array $node, string $path, bool $required, array &$errors): ?string
    {
        $id = $node['learning_misconception_id'] ?? null;

        if ($id === null) {
            if ($required) {
                $errors[$path.'.learning_misconception_id'][] = BlockSchema::message('required', 'learning_misconception_id');
            }

            return null;
        }

        if (! is_string($id) || ! self::isUlid($id)) {
            $errors[$path.'.learning_misconception_id'][] = BlockSchema::message('ulid', 'learning_misconception_id');

            return null;
        }

        return strtolower($id);
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  array<string, list<string>>  $errors
     */
    private static function numberAnswer(array $question, CheckQuestionType $type, string $path, array &$errors): ?int
    {
        $value = $question['number_answer'] ?? null;

        if ($value === null) {
            return null;
        }

        if ($type !== CheckQuestionType::Number) {
            $errors[$path.'.number_answer'][] = BlockSchema::message('prohibited', 'number_answer');

            return null;
        }

        if (is_string($value)) {
            $value = trim(BengaliDigits::toLatin($value));
            $value = preg_match('/^[+-]?\d{1,6}$/', $value) === 1 ? (int) $value : null;
        } elseif (! is_int($value)) {
            $value = null;
        }

        $min = (int) config('vth.content.checks.number_min');
        $max = (int) config('vth.content.checks.number_max');

        if ($value === null || $value < $min || $value > $max) {
            $errors[$path.'.number_answer'][] = (string) __('content.validation.check_number_answer');

            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @return array{prompt: string|null, explanation: string|null, hint: string|null}|null
     */
    private static function questionTexts(mixed $body, CheckQuestionType $type, string $path, array &$errors): ?array
    {
        if (! self::isObject($body)) {
            $errors[$path][] = BlockSchema::message('array', 'translations');

            return null;
        }

        self::keys($body, ['prompt', 'explanation', 'hint'], $path, $errors);
        $limits = (array) config('vth.content.checks');
        $texts = [
            'prompt' => self::text($body, 'prompt', (int) $limits['prompt_max'], $path, $errors),
            'explanation' => self::text($body, 'explanation', (int) $limits['explanation_max'], $path, $errors),
            'hint' => self::text($body, 'hint', (int) $limits['hint_max'], $path, $errors),
        ];

        if ($texts['hint'] !== null && ! in_array($type, [CheckQuestionType::Number, CheckQuestionType::Match, CheckQuestionType::Order], true)) {
            $errors[$path.'.hint'][] = BlockSchema::message('prohibited', 'hint');
            $texts['hint'] = null;
        }

        return self::orNull($texts);
    }

    /**
     * @param  array<string, array<string, true>>  $seen
     * @param  array<string, list<string>>  $errors
     * @return list<array<string, mixed>>
     */
    private static function options(mixed $options, CheckQuestionType $type, string $path, array &$seen, array &$errors): array
    {
        $path .= '.options';

        if (! is_array($options) || ! array_is_list($options)) {
            $errors[$path][] = BlockSchema::message('list', 'options');

            return [];
        }

        if (! $type->hasOptions()) {
            if ($options !== []) {
                $errors[$path][] = (string) __($type === CheckQuestionType::Number ? 'content.validation.check_options_number' : 'content.validation.check_options_not_allowed');
            }

            return [];
        }

        $max = (int) config('vth.content.checks.options_max');

        if (count($options) > $max) {
            $errors[$path][] = BlockSchema::message('max.array', 'options', ['max' => $max]);

            return [];
        }

        $parsed = [];
        $correct = 0;
        $limits = (array) config('vth.content.checks');

        foreach ($options as $index => $option) {
            $optionPath = "{$path}.{$index}";

            if (! self::isObject($option)) {
                $errors[$optionPath][] = BlockSchema::message('array', 'options');

                continue;
            }

            self::keys($option, self::OPTION_KEYS, $optionPath, $errors);
            $id = self::id($option, $optionPath, 'option', $seen, $errors);
            $isCorrect = $option['is_correct'] ?? null;

            if (! is_bool($isCorrect)) {
                $errors[$optionPath.'.is_correct'][] = BlockSchema::message(array_key_exists('is_correct', $option) ? 'boolean' : 'required', 'is_correct');
                $isCorrect = false;
            }

            $correct += $isCorrect ? 1 : 0;
            $translations = self::translations($option, $optionPath, $errors, function (mixed $body, string $localePath) use ($limits, &$errors): ?array {
                if (! self::isObject($body)) {
                    $errors[$localePath][] = BlockSchema::message('array', 'translations');

                    return null;
                }

                self::keys($body, ['text', 'feedback'], $localePath, $errors);

                return self::orNull([
                    'text' => self::text($body, 'text', (int) $limits['option_text_max'], $localePath, $errors),
                    'feedback' => self::text($body, 'feedback', (int) $limits['feedback_max'], $localePath, $errors),
                ]);
            });

            // Phase 5: only a wrong option carries a misconception.
            $misconception = self::misconception($option, $optionPath, false, $errors);

            if ($misconception !== null && $isCorrect) {
                $errors[$optionPath.'.learning_misconception_id'][] = (string) __('content.validation.misconception_on_correct');
                $misconception = null;
            }

            $parsed[] = ['id' => $id, 'is_correct' => $isCorrect, 'translations' => $translations, 'learning_misconception_id' => $misconception, 'position' => $index + 1, 'path' => $optionPath];
        }

        if ($correct > 1) {
            $errors[$path][] = (string) __('content.validation.check_one_correct');
        }

        return $parsed;
    }

    /**
     * @param  array<string, array<string, true>>  $seen
     * @param  array<string, list<string>>  $errors
     * @return list<array<string, mixed>>
     */
    private static function items(mixed $items, CheckQuestionType $type, string $path, array &$seen, array &$errors): array
    {
        $path .= '.items';

        if (! is_array($items) || ! array_is_list($items)) {
            $errors[$path][] = BlockSchema::message('list', 'items');

            return [];
        }

        if (! $type->hasItems()) {
            if ($items !== []) {
                $errors[$path][] = (string) __('content.validation.check_items_not_allowed');
            }

            return [];
        }

        $limits = (array) config('vth.content.checks');

        if ($type === CheckQuestionType::Match && count($items) > (int) $limits['match_pairs_max']) {
            $errors[$path][] = (string) __('content.validation.check_items_too_many');

            return [];
        }

        if (count($items) > (int) $limits['order_items_max']) {
            $errors[$path][] = BlockSchema::message('max.array', 'items', ['max' => (int) $limits['order_items_max']]);

            return [];
        }

        $parsed = [];

        foreach ($items as $index => $item) {
            $itemPath = "{$path}.{$index}";

            if (! self::isObject($item)) {
                $errors[$itemPath][] = BlockSchema::message('array', 'items');

                continue;
            }

            self::keys($item, self::ITEM_KEYS, $itemPath, $errors);
            $id = self::id($item, $itemPath, 'item', $seen, $errors);
            $translations = self::translations($item, $itemPath, $errors, function (mixed $body, string $localePath) use ($type, $limits, &$errors): ?array {
                if (! self::isObject($body)) {
                    $errors[$localePath][] = BlockSchema::message('array', 'translations');

                    return null;
                }

                self::keys($body, ['text', 'match_text', 'feedback'], $localePath, $errors);
                $texts = [
                    'text' => self::text($body, 'text', (int) $limits['item_text_max'], $localePath, $errors),
                    'match_text' => self::text($body, 'match_text', (int) $limits['item_text_max'], $localePath, $errors),
                    'feedback' => self::text($body, 'feedback', (int) $limits['item_feedback_max'], $localePath, $errors),
                ];

                if ($type === CheckQuestionType::Order) {
                    foreach (['match_text', 'feedback'] as $key) {
                        if ($texts[$key] !== null) {
                            $errors[$localePath.'.'.$key][] = BlockSchema::message('prohibited', $key);
                            $texts[$key] = null;
                        }
                    }
                }

                return self::orNull($texts);
            });

            $parsed[] = ['id' => $id, 'translations' => $translations, 'position' => $index + 1, 'path' => $itemPath];
        }

        return $parsed;
    }

    /**
     * The `translations` map of a question, option or item: `{bn, en}`, each
     * null or an object that `$body` parses.
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, list<string>>  $errors
     * @param  callable(mixed, string): (array<string, mixed>|null)  $body
     * @return array{bn: array<string, mixed>|null, en: array<string, mixed>|null}
     */
    public static function translations(array $node, string $path, array &$errors, callable $body): array
    {
        $translations = $node['translations'] ?? null;
        $parsed = ['bn' => null, 'en' => null];

        if (! is_array($translations) || ($translations !== [] && array_is_list($translations))) {
            $errors[$path.'.translations'][] = BlockSchema::message(array_key_exists('translations', $node) ? 'array' : 'present', 'translations');

            return $parsed;
        }

        foreach (array_keys($translations) as $locale) {
            if (! in_array($locale, ['bn', 'en'], true)) {
                $errors[$path.'.translations.'.$locale][] = (string) __('content.validation.unknown_key');
            }
        }

        foreach (['bn', 'en'] as $locale) {
            if (($translations[$locale] ?? null) !== null) {
                $parsed[$locale] = $body($translations[$locale], "{$path}.translations.{$locale}");
            }
        }

        return $parsed;
    }

    /**
     * A cleaned text of a map; null when absent or empty after cleaning.
     *
     * @param  array<string, mixed>  $map
     * @param  array<string, list<string>>  $errors
     */
    public static function text(array $map, string $key, int $max, string $path, array &$errors): ?string
    {
        $value = $map[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            $errors[$path.'.'.$key][] = BlockSchema::message('string', $key);

            return null;
        }

        $clean = PlainText::cleanOrNull($value);

        if ($clean !== null && mb_strlen($clean) > $max) {
            $errors[$path.'.'.$key][] = BlockSchema::message('max.string', $key, ['max' => $max]);
        }

        return $clean;
    }

    /**
     * Unknown keys are refused as unknown, server-owned keys as prohibited.
     *
     * @param  array<array-key, mixed>  $map
     * @param  list<string>  $allowed
     * @param  array<string, list<string>>  $errors
     */
    public static function keys(array $map, array $allowed, string $path, array &$errors): void
    {
        foreach (array_keys($map) as $key) {
            if (in_array($key, self::PROHIBITED, true)) {
                $errors[$path.'.'.$key][] = BlockSchema::message('prohibited', (string) $key);
            } elseif (! in_array($key, $allowed, true)) {
                $errors[$path.'.'.$key][] = (string) __('content.validation.unknown_key');
            }
        }
    }

    /**
     * The id of a node: null or a ULID, distinct among nodes of its kind.
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, array<string, true>>  $seen
     * @param  array<string, list<string>>  $errors
     */
    public static function id(array $node, string $path, string $kind, array &$seen, array &$errors): ?string
    {
        $id = $node['id'] ?? null;

        if ($id === null) {
            return null;
        }

        if (! is_string($id) || ! self::isUlid($id)) {
            $errors[$path.'.id'][] = BlockSchema::message('ulid', 'id');

            return null;
        }

        $id = strtolower($id);

        if (isset($seen[$kind][$id])) {
            $errors[$path.'.id'][] = BlockSchema::message('distinct', 'id');

            return null;
        }

        $seen[$kind][$id] = true;

        return $id;
    }

    public static function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    public static function isUlid(string $value): bool
    {
        return preg_match('/^[0-7][0-9a-hjkmnp-tv-z]{25}$/i', $value) === 1;
    }

    /**
     * @template T of array<string, string|null>
     *
     * @param  T  $texts
     * @return T|null
     */
    private static function orNull(array $texts): ?array
    {
        foreach ($texts as $text) {
            if ($text !== null) {
                return $texts;
            }
        }

        return null;
    }
}
