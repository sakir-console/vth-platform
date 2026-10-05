<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Assessment\Models\AssessmentItem;
use App\Modules\Content\Http\Resources\CheckQuestionPresenter;
use App\Modules\Learning\Support\ItemOrder;
use App\Modules\Learning\Support\OptionOrder;
use Illuminate\Support\Facades\DB;

/**
 * The child's view of an in-app attempt's questions (spec §5.6 In-app
 * attempts, D-208, D-227). Items in position order; the seed of an item is
 * "{attempt_id}|{item_id}", so options are shown in OptionOrder and order
 * items and the right-hand texts of pairs in ItemOrder per attempt, each
 * only as `{key, text}`. `given` is the child's own stored answer mapped
 * back to the shown keys. Never a correctness, an answer, a hint, a
 * feedback, an explanation, a misconception, a lineage or a content row id.
 * A voided item (its version withdrawn) is `unavailable` with an empty
 * prompt and no options.
 */
final class AttemptQuestions
{
    public static function seed(string $attemptId, string $itemId): string
    {
        return $attemptId.'|'.$itemId;
    }

    /**
     * Whether each item is voided: its pinned content version is withdrawn
     * (one query).
     *
     * @param  iterable<AssessmentItem>  $items
     * @return array<string, bool> item id => voided
     */
    public static function voided(iterable $items): array
    {
        $items = collect($items);

        if ($items->isEmpty()) {
            return [];
        }

        $statuses = DB::table('content_versions')->whereIn('id', $items->pluck('content_version_id')->unique()->values()->all())->pluck('status', 'id');

        return $items->mapWithKeys(fn (AssessmentItem $item): array => [$item->id => (string) ($statuses[$item->content_version_id] ?? 'withdrawn') === 'withdrawn'])->all();
    }

    /**
     * An AttemptQuestionView.
     *
     * @param  array<string, mixed>|null  $row  the item's QuestionBank::load() row
     * @return array<string, mixed>
     */
    public static function view(string $attemptId, AssessmentItem $item, ?array $row, bool $voided, ?object $answer, string $requested): array
    {
        $type = $item->question_type->value;
        $unavailable = $voided || $row === null;
        $lang = $row === null ? 'bn' : QuestionBank::lang($row, $requested);
        $seed = self::seed($attemptId, $item->id);
        $prompt = $unavailable ? '' : (QuestionBank::text($row, $lang, 'prompt') ?? '');
        $options = [];
        $items = [];
        $pairs = null;
        $sentence = null;

        if (! $unavailable) {
            if (in_array($type, ['choice', 'blank'], true)) {
                foreach (OptionOrder::order($seed, $row['options']) as $index => $option) {
                    $options[] = ['key' => $index + 1, 'text' => QuestionBank::text($option, $lang, 'text') ?? ''];
                }
            }

            if ($type === 'order') {
                foreach (ItemOrder::order($seed, $row['items']) as $index => $entry) {
                    $items[] = ['key' => $index + 1, 'text' => QuestionBank::text($entry, $lang, 'text') ?? ''];
                }
            }

            if ($type === 'match') {
                $left = [];
                $right = [];

                foreach ($row['items'] as $index => $entry) {
                    $left[] = ['key' => $index + 1, 'text' => QuestionBank::text($entry, $lang, 'text') ?? ''];
                }

                foreach (ItemOrder::order($seed, $row['items']) as $index => $entry) {
                    $right[] = ['key' => $index + 1, 'text' => QuestionBank::text($entry, $lang, 'match_text') ?? ''];
                }

                $pairs = ['left' => $left, 'right' => $right];
            }

            if ($type === 'blank') {
                $sentence = CheckQuestionPresenter::sentence($prompt, (string) config('vth.content.checks.blank_marker'));
            }
        }

        return [
            'item_id' => $item->id,
            'position' => $item->position,
            'type' => $type,
            'lang' => $lang,
            'prompt' => $prompt,
            'options' => $options,
            'items' => $items,
            'pairs' => $pairs,
            'sentence' => $sentence,
            'unavailable' => $unavailable,
            'answered' => $answer !== null,
            'given' => $answer === null || $unavailable ? null : self::given($seed, $row, $answer),
        ];
    }

    /**
     * The child's stored answer as shown keys.
     *
     * @param  array<string, mixed>  $row
     * @return array{option_key: int|null, number: int|null, arrangement: list<int>|null}
     */
    public static function given(string $seed, array $row, object $answer): array
    {
        return [
            'option_key' => $answer->option_id === null ? null : OptionOrder::keyOf($seed, $row['options'], (string) $answer->option_id),
            'number' => $answer->number_value === null ? null : (int) $answer->number_value,
            'arrangement' => $answer->arrangement === null
                ? null
                : ItemOrder::keysOf($seed, $row['items'], array_map('intval', explode(',', (string) $answer->arrangement))),
        ];
    }

    /**
     * The grading facts of a loaded question (GameGrader's $question).
     *
     * @param  array<string, mixed>  $row
     * @return array{options: list<array{id: string, position: int, is_correct: bool}>, number_answer: int|null, items: list<array{id: string, position: int}>}
     */
    public static function graderQuestion(array $row): array
    {
        return [
            'options' => array_map(fn (array $option): array => ['id' => $option['id'], 'position' => $option['position'], 'is_correct' => $option['is_correct']], $row['options']),
            'number_answer' => $row['number_answer'],
            'items' => array_map(fn (array $item): array => ['id' => $item['id'], 'position' => $item['position']], $row['items']),
        ];
    }

    /**
     * A ResultCount over the non-voided items: `total` non-voided items,
     * `answered` those with a stored answer, `correct` those answered right.
     *
     * @param  iterable<AssessmentItem>  $items
     * @param  array<string, bool>  $voided
     * @param  array<string, object>  $answers  stored answers by item id
     * @return array{correct: int, answered: int, total: int}
     */
    public static function result(iterable $items, array $voided, array $answers): array
    {
        $total = 0;
        $answered = 0;
        $correct = 0;

        foreach ($items as $item) {
            if ($voided[$item->id] ?? false) {
                continue;
            }

            $total++;
            $answer = $answers[$item->id] ?? null;

            if ($answer !== null) {
                $answered++;
                $correct += (bool) $answer->is_correct ? 1 : 0;
            }
        }

        return ['correct' => $correct, 'answered' => $answered, 'total' => $total];
    }
}
