<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Assessment\Models\Assessment;
use App\Modules\Content\Http\Resources\CheckQuestionPresenter;
use App\Modules\Learning\Support\ItemOrder;

/**
 * The printable question paper and answer key of a class check (T16, spec
 * §5.6 Print, D-209), and the PrintItem shape shared with the practice
 * sheet (T3). No child data. Items in position order, voided ones left out;
 * options lettered A–D in their authored order (the letters the teacher
 * enters on paper); order items and the right-hand texts of pairs shuffled
 * by ItemOrder seeded with the item (never already solved). `answer` only on
 * the `key` copy (and always on a practice sheet): the correct letter, the
 * number, the correct order of the texts or the pairs.
 */
final class PrintableAssessment
{
    /**
     * The PrintItems of a check (voided items left out).
     *
     * @return list<array<string, mixed>>
     */
    public static function items(Assessment $assessment, bool $withAnswers, string $locale): array
    {
        $items = $assessment->items()->get();
        $voided = AttemptQuestions::voided($items);
        $rows = QuestionBank::load($items->pluck('content_check_question_id')->all());
        $printed = [];

        foreach ($items as $item) {
            $row = $rows[$item->content_check_question_id] ?? null;

            if (($voided[$item->id] ?? false) || $row === null) {
                continue;
            }

            $printed[] = self::item($row, $item->position, $item->id, $withAnswers, $locale);
        }

        return $printed;
    }

    /**
     * One PrintItem of a loaded question.
     *
     * @param  array<string, mixed>  $row  a QuestionBank::load() row
     * @return array<string, mixed>
     */
    public static function item(array $row, int $position, string $seed, bool $withAnswer, string $locale): array
    {
        $type = (string) $row['type'];
        $lang = QuestionBank::lang($row, $locale);
        $prompt = QuestionBank::text($row, $lang, 'prompt') ?? '';
        $options = [];
        $letter = null;

        if (in_array($type, ['choice', 'blank'], true)) {
            foreach ($row['options'] as $option) {
                $optionLetter = PaperAnswer::letterOf((int) $option['position']);

                if ($optionLetter === null) {
                    continue;
                }

                $options[] = ['letter' => $optionLetter, 'text' => QuestionBank::text($option, $lang, 'text') ?? ''];
                $letter ??= (bool) $option['is_correct'] ? $optionLetter : null;
            }
        }

        $text = fn (array $entry, string $key): string => QuestionBank::text($entry, $lang, $key) ?? '';
        $orderItems = $type === 'order' ? array_map(fn (array $entry): string => $text($entry, 'text'), ItemOrder::order($seed, $row['items'])) : [];
        $pairs = $type === 'match' ? [
            'left' => array_map(fn (array $entry): string => $text($entry, 'text'), $row['items']),
            'right' => array_map(fn (array $entry): string => $text($entry, 'match_text'), ItemOrder::order($seed, $row['items'])),
        ] : null;

        return [
            'position' => $position,
            'type' => $type,
            'prompt' => $prompt,
            'lang' => $lang,
            'sentence' => $type === 'blank' ? CheckQuestionPresenter::sentence($prompt, (string) config('vth.content.checks.blank_marker')) : null,
            'options' => $options,
            'order_items' => $orderItems,
            'pairs' => $pairs,
            'answer' => $withAnswer ? [
                'letter' => $letter,
                'number' => $type === 'number' ? $row['number_answer'] : null,
                'order' => $type === 'order' ? array_map(fn (array $entry): string => $text($entry, 'text'), $row['items']) : null,
                'pairs' => $type === 'match' ? array_map(fn (array $entry): array => ['left' => $text($entry, 'text'), 'right' => $text($entry, 'match_text')], $row['items']) : null,
            ] : null,
        ];
    }
}
