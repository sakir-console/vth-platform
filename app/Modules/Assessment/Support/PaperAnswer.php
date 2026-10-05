<?php

namespace App\Modules\Assessment\Support;

use App\Support\Localization\BengaliDigits;

/**
 * Grades one paper mark (spec §5.6 "Paper sheets", D-209), pure. The
 * printed paper letters a question's options A–D in their authored order,
 * so a letter is the option at authored position `ord(letter) − 64`, and
 * its correctness is that option's. A number (Latin or Bengali digits,
 * optional sign, −99 999…99 999) is right when it equals `number_answer`.
 * "No answer" is always wrong.
 *
 * A mark that does not fit its item (not exactly one answer, a letter on a
 * number item or beyond the item's options, a number on a choice or blank
 * item, a malformed number) grades to null; the writer refuses it at its
 * path. `refusal()` names which rule it broke.
 */
final class PaperAnswer
{
    public const LETTERS = ['A', 'B', 'C', 'D'];

    public const NUMBER_MIN = -99999;

    public const NUMBER_MAX = 99999;

    /**
     * @param  array{type: string, options?: list<array{id: string, position: int, is_correct: bool}>, number_answer?: int|null}  $item
     * @param  array{option_letter?: string|null, number?: int|string|null, no_answer?: bool|null}  $mark
     * @return array{option_id: string|null, number_value: int|null, no_answer: bool, is_correct: bool}|null
     */
    public static function grade(array $item, array $mark): ?array
    {
        if (self::refusal($item, $mark) !== null) {
            return null;
        }

        if (($mark['no_answer'] ?? null) === true) {
            return ['option_id' => null, 'number_value' => null, 'no_answer' => true, 'is_correct' => false];
        }

        if (($mark['option_letter'] ?? null) !== null) {
            $option = self::optionAt($item, self::positionOf((string) $mark['option_letter']));

            return ['option_id' => (string) $option['id'], 'number_value' => null, 'no_answer' => false, 'is_correct' => (bool) $option['is_correct']];
        }

        $number = self::number($mark['number']);
        $answer = $item['number_answer'] ?? null;

        return ['option_id' => null, 'number_value' => $number, 'no_answer' => false, 'is_correct' => $answer !== null && $number === (int) $answer];
    }

    /**
     * Why a mark does not fit its item, or null when it does:
     * `one_answer`, `letter` (unknown letter or beyond the options),
     * `type` (a letter on a number item, a number on a choice or blank
     * item) or `number_format`.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $mark
     */
    public static function refusal(array $item, array $mark): ?string
    {
        $letter = $mark['option_letter'] ?? null;
        $number = $mark['number'] ?? null;
        $noAnswer = ($mark['no_answer'] ?? null) === true;

        if ((int) ($letter !== null) + (int) ($number !== null) + (int) $noAnswer !== 1) {
            return 'one_answer';
        }

        $type = (string) $item['type'];

        if ($letter !== null) {
            if (! in_array($type, ['choice', 'blank'], true)) {
                return 'type';
            }

            $position = is_string($letter) ? self::positionOf($letter) : null;

            return $position === null || self::optionAt($item, $position) === null ? 'letter' : null;
        }

        if ($number !== null) {
            if ($type !== 'number') {
                return 'type';
            }

            return self::number($number) === null ? 'number_format' : null;
        }

        return null;
    }

    /**
     * The authored position of a letter (A = 1 … D = 4), or null.
     */
    public static function positionOf(string $letter): ?int
    {
        return in_array($letter, self::LETTERS, true) ? ord($letter) - 64 : null;
    }

    /**
     * The letter of an authored position (1 = A … 4 = D), or null.
     */
    public static function letterOf(int $position): ?string
    {
        return self::LETTERS[$position - 1] ?? null;
    }

    /**
     * A whole number from an int or a string of Latin or Bengali digits,
     * within −99 999…99 999; null when malformed or out of range.
     */
    public static function number(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim(BengaliDigits::toLatin($value));

            if (preg_match('/^[+-]?\d{1,6}$/', $value) !== 1) {
                return null;
            }

            $value = (int) $value;
        }

        if (! is_int($value) || $value < self::NUMBER_MIN || $value > self::NUMBER_MAX) {
            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{id: string, position: int, is_correct: bool}|null
     */
    private static function optionAt(array $item, ?int $position): ?array
    {
        if ($position === null) {
            return null;
        }

        foreach ((array) ($item['options'] ?? []) as $option) {
            if ((int) $option['position'] === $position) {
                return $option;
            }
        }

        return null;
    }
}
