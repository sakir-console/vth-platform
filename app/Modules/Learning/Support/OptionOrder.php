<?php

namespace App\Modules\Learning\Support;

/**
 * The shown order of a drawn question's options and word tiles (D-154,
 * spec §6.5), pure: sorted by sha256(run_question_id|option_id), ties by
 * position. A learner sees each option only as its shown position key
 * 1…n, never by a row id, so the order differs per drawn question and
 * cannot be undone by sorting ids (option ids never reach a learner, so
 * the hash needs no secret).
 */
final class OptionOrder
{
    /**
     * @template T of array{id: string, position: int}
     *
     * @param  list<T>  $options
     * @return list<T> in shown order; the key of entry i is i + 1
     */
    public static function order(string $runQuestionId, array $options): array
    {
        $keyed = array_map(fn (array $option): array => [
            'hash' => hash('sha256', $runQuestionId.'|'.$option['id']),
            'position' => (int) $option['position'],
            'option' => $option,
        ], $options);

        usort($keyed, fn (array $a, array $b): int => [$a['hash'], $a['position']] <=> [$b['hash'], $b['position']]);

        return array_map(fn (array $entry): array => $entry['option'], $keyed);
    }

    /**
     * The option shown at $key (1…n), or null when no option has that key.
     *
     * @template T of array{id: string, position: int}
     *
     * @param  list<T>  $options
     * @return T|null
     */
    public static function at(string $runQuestionId, array $options, int $key): ?array
    {
        return self::order($runQuestionId, $options)[$key - 1] ?? null;
    }

    /**
     * The shown key of an option id, or null when it is not an option of
     * the question.
     *
     * @param  list<array{id: string, position: int}>  $options
     */
    public static function keyOf(string $runQuestionId, array $options, string $optionId): ?int
    {
        foreach (self::order($runQuestionId, $options) as $index => $option) {
            if ($option['id'] === $optionId) {
                return $index + 1;
            }
        }

        return null;
    }
}
