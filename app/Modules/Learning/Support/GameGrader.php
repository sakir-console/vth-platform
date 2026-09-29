<?php

namespace App\Modules\Learning\Support;

use App\Support\Localization\BengaliDigits;
use InvalidArgumentException;

/**
 * Grades one answer to a drawn check question (D-191, spec §6.5, §6.13),
 * pure and all-or-nothing: one boolean per question, no partial credit.
 *
 * - choice, blank: `option_key` (1…n) names the option shown at that key
 *   under OptionOrder; right iff that option is correct.
 * - number: `number` (Bengali digits accepted) must be a whole number of
 *   at most five digits; right iff it equals the answer.
 * - order: `arrangement` lists the shown keys in the chosen order; each
 *   maps through ItemOrder to its item's position; right iff 1,2,…,n.
 * - match: entry i is the shown key of the right-hand text the child gave
 *   to left item i; it maps to that pair's position; right iff entry i is
 *   i for every i.
 *
 * An answer that does not fit the question throws InvalidArgumentException
 * whose message is the validation reason (option_not_in_question,
 * number_format or arrangement_invalid, spec §8.3); the Action turns it
 * into a 422 at the field.
 *
 * $question holds `options` (list of {id, position, is_correct}) for
 * choice and blank, `number_answer` for number, and `items` (list of {id,
 * position}) for match and order.
 */
final class GameGrader
{
    /**
     * @param  array<string, mixed>  $question
     * @param  array<string, mixed>  $answer
     */
    public static function grade(string $type, array $question, array $answer, string $runQuestionId): Graded
    {
        return match ($type) {
            'choice', 'blank' => self::option($question, $answer, $runQuestionId),
            'number' => self::number($question, $answer),
            'match', 'order' => self::arrangement($question, $answer, $runQuestionId),
            default => throw new InvalidArgumentException('question_type'),
        };
    }

    /**
     * The whole number of a `number` answer, after Bengali digits are
     * converted and the text trimmed, or null when it is not one.
     */
    public static function parseNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim(BengaliDigits::toLatin($value));

        return preg_match('/^-?[0-9]{1,5}$/', $value) === 1 ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  array<string, mixed>  $answer
     */
    private static function option(array $question, array $answer, string $runQuestionId): Graded
    {
        $key = $answer['option_key'] ?? null;
        $options = array_values($question['options'] ?? []);

        if (is_string($key) && preg_match('/^[0-9]{1,2}$/', $key) === 1) {
            $key = (int) $key;
        }

        $option = is_int($key) ? OptionOrder::at($runQuestionId, $options, $key) : null;

        if ($option === null) {
            throw new InvalidArgumentException('option_not_in_question');
        }

        return new Graded(
            correct: (bool) $option['is_correct'],
            optionId: (string) $option['id'],
            feedbackRef: 'option:'.$option['id'],
        );
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  array<string, mixed>  $answer
     */
    private static function number(array $question, array $answer): Graded
    {
        $value = self::parseNumber($answer['number'] ?? null);

        if ($value === null) {
            throw new InvalidArgumentException('number_format');
        }

        $correct = isset($question['number_answer']) && $value === (int) $question['number_answer'];

        return new Graded(correct: $correct, numberValue: $value, feedbackRef: $correct ? null : Graded::HINT);
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  array<string, mixed>  $answer
     */
    private static function arrangement(array $question, array $answer, string $runQuestionId): Graded
    {
        $items = array_values($question['items'] ?? []);
        $keys = $answer['arrangement'] ?? null;
        $positions = is_array($keys) && $items !== [] ? ItemOrder::positionsOf($runQuestionId, $items, $keys) : null;

        if ($positions === null) {
            throw new InvalidArgumentException('arrangement_invalid');
        }

        $correct = $positions === range(1, count($positions));

        return new Graded(correct: $correct, arrangement: implode(',', $positions), feedbackRef: $correct ? null : Graded::HINT);
    }
}
