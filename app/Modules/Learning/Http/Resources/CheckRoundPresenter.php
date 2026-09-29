<?php

namespace App\Modules\Learning\Http\Resources;

use App\Modules\Content\Http\Resources\CheckQuestionPresenter;
use App\Modules\Learning\Support\ItemOrder;
use App\Modules\Learning\Support\OptionOrder;
use App\Modules\Learning\Support\RoundScorer;
use App\Modules\Learning\Support\RunContent;

/**
 * The learner shapes of a check round (spec §6.5, §6.13, §9.1): CheckRound,
 * CheckQuestionView, GivenAnswer and ReviewedQuestion.
 *
 * Before an answer a question carries no correctness, answer, hint,
 * feedback or explanation. Options and word tiles are shown in OptionOrder
 * and order items and the right-hand texts of pairs in ItemOrder, each only
 * as `{key, text}`: no row id, lineage or stored position ever reaches a
 * learner. After an answer only the child's own answer, whether it was
 * right and its gentle reason appear (the chosen option's feedback, or the
 * question's hint for a wrong number, match or order answer); never the
 * right answer. The answers and explanations appear only in the end-of-run
 * review (reviewed()), which the run presenter shows under D-154's rules. A
 * withdrawn pinned version sends none of its texts (§8.1).
 */
final class CheckRoundPresenter
{
    /**
     * A CheckRound.
     *
     * @param  list<object>  $drawn  the round's L4 rows, by position
     * @param  array<string, object>  $responses  L5 rows by run question id
     * @return array<string, mixed>
     */
    public function round(int $number, array $drawn, array $responses, RunContent $content): array
    {
        $answers = [];
        $questions = [];

        foreach ($drawn as $row) {
            $response = $responses[$row->id] ?? null;
            $questions[] = $this->question($row, $response, $content);

            if ($response !== null) {
                $answers[] = ['concept' => (string) $row->learning_concept_id, 'correct' => (bool) $response->is_correct, 'evidence' => (bool) $response->is_evidence];
            }
        }

        $status = 'open';

        if ($drawn !== [] && count($answers) === count($drawn)) {
            $scored = RoundScorer::score($answers, (int) config('vth.learning.pass_numerator'), (int) config('vth.learning.pass_denominator'));
            $status = $scored['passed'] ? 'passed' : 'not_yet';
        }

        return ['number' => $number, 'status' => $status, 'questions' => $questions];
    }

    /**
     * A CheckQuestionView of a drawn question, with the child's answer once
     * given.
     *
     * @return array<string, mixed>
     */
    public function question(object $drawn, ?object $response, RunContent $content): array
    {
        $question = $content->question((string) $drawn->content_check_question_id) ?? [];
        $type = (string) $drawn->question_type;
        $withdrawn = $content->withdrawn();
        $locale = $content->locale;
        $prompt = $withdrawn ? '' : (RunContent::text($question, $locale, 'prompt') ?? '');
        $runQuestionId = (string) $drawn->id;
        $options = [];
        $items = [];
        $pairs = null;
        $sentence = null;

        if (! $withdrawn) {
            if (in_array($type, ['choice', 'blank'], true)) {
                foreach (OptionOrder::order($runQuestionId, $question['options'] ?? []) as $index => $option) {
                    $options[] = ['key' => $index + 1, 'text' => RunContent::text($option, $locale, 'text') ?? ''];
                }
            }

            if ($type === 'order') {
                foreach (ItemOrder::order($runQuestionId, $question['items'] ?? []) as $index => $item) {
                    $items[] = ['key' => $index + 1, 'text' => RunContent::text($item, $locale, 'text') ?? ''];
                }
            }

            if ($type === 'match') {
                $left = [];
                $right = [];

                foreach ($question['items'] ?? [] as $index => $item) {
                    $left[] = ['key' => $index + 1, 'text' => RunContent::text($item, $locale, 'text') ?? ''];
                }

                foreach (ItemOrder::order($runQuestionId, $question['items'] ?? []) as $index => $item) {
                    $right[] = ['key' => $index + 1, 'text' => RunContent::text($item, $locale, 'match_text') ?? ''];
                }

                $pairs = ['left' => $left, 'right' => $right];
            }

            if ($type === 'blank') {
                $sentence = CheckQuestionPresenter::sentence($prompt, (string) config('vth.content.checks.blank_marker'));
            }
        }

        return [
            'id' => $runQuestionId,
            'position' => (int) $drawn->position,
            'type' => $type,
            'lang' => $locale,
            'prompt' => $prompt,
            'options' => $options,
            'items' => $items,
            'pairs' => $pairs,
            'sentence' => $sentence,
            'answer' => $response === null ? null : $this->given($drawn, $response, $question, $content),
        ];
    }

    /**
     * A GivenAnswer: the child's answer as they gave it (shown keys),
     * whether it was right and its gentle reason.
     *
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>
     */
    public function given(object $drawn, object $response, array $question, RunContent $content): array
    {
        $type = (string) $drawn->question_type;
        $correct = (bool) $response->is_correct;
        $feedback = null;

        if (! $content->withdrawn()) {
            if (in_array($type, ['choice', 'blank'], true)) {
                foreach ($question['options'] ?? [] as $option) {
                    if ($option['id'] === $response->option_id) {
                        $feedback = RunContent::text($option, $content->locale, 'feedback');
                    }
                }
            } elseif (! $correct) {
                $feedback = RunContent::text($question, $content->locale, 'hint');
            }
        }

        return [
            'option_key' => $this->optionKey($drawn, $response, $question),
            'number' => $response->number_value === null ? null : (int) $response->number_value,
            'arrangement' => $response->arrangement === null
                ? null
                : ItemOrder::keysOf((string) $drawn->id, self::items($question), self::positions((string) $response->arrangement)),
            'correct' => $correct,
            'feedback' => $feedback,
        ];
    }

    /**
     * A ReviewedQuestion of the end-of-run review, with the answers.
     *
     * @return array<string, mixed>
     */
    public function reviewed(object $drawn, ?object $response, RunContent $content): array
    {
        $question = $content->question((string) $drawn->content_check_question_id) ?? [];
        $type = (string) $drawn->question_type;
        $locale = $content->locale;
        $runQuestionId = (string) $drawn->id;
        $options = [];
        $correctItems = [];
        $itemTexts = null;

        if (in_array($type, ['choice', 'blank'], true)) {
            foreach (OptionOrder::order($runQuestionId, $question['options'] ?? []) as $index => $option) {
                $options[] = ['key' => $index + 1, 'text' => RunContent::text($option, $locale, 'text') ?? '', 'is_correct' => (bool) $option['is_correct']];
            }
        }

        if (in_array($type, ['match', 'order'], true)) {
            $byPosition = [];

            foreach ($question['items'] ?? [] as $item) {
                $byPosition[(int) $item['position']] = $item;
                $correctItems[] = [
                    'text' => RunContent::text($item, $locale, 'text') ?? '',
                    'match_text' => $type === 'match' ? (RunContent::text($item, $locale, 'match_text') ?? '') : null,
                    'feedback' => $type === 'match' ? RunContent::text($item, $locale, 'feedback') : null,
                ];
            }

            if ($response?->arrangement !== null) {
                $itemTexts = array_map(
                    fn (int $position): string => isset($byPosition[$position])
                        ? (RunContent::text($byPosition[$position], $locale, $type === 'match' ? 'match_text' : 'text') ?? '')
                        : '',
                    self::positions((string) $response->arrangement),
                );
            }
        }

        return [
            'run_question_id' => $runQuestionId,
            'round' => (int) $drawn->round_number,
            'type' => $type,
            'lang' => $locale,
            'prompt' => RunContent::text($question, $locale, 'prompt') ?? '',
            'options' => $options,
            'correct_items' => $correctItems,
            'given' => [
                'option_key' => $response === null ? null : $this->optionKey($drawn, $response, $question),
                'number' => $response?->number_value === null ? null : (int) $response->number_value,
                'item_texts' => $itemTexts,
                'correct' => (bool) ($response?->is_correct ?? false),
            ],
            'correct_number' => $type === 'number' ? $question['number_answer'] ?? null : null,
            'explanation' => RunContent::text($question, $locale, 'explanation') ?? '',
        ];
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private function optionKey(object $drawn, object $response, array $question): ?int
    {
        if ($response->option_id === null) {
            return null;
        }

        $options = array_map(fn (array $option): array => ['id' => $option['id'], 'position' => $option['position']], $question['options'] ?? []);

        return OptionOrder::keyOf((string) $drawn->id, $options, (string) $response->option_id);
    }

    /**
     * @param  array<string, mixed>  $question
     * @return list<array{id: string, position: int}>
     */
    private static function items(array $question): array
    {
        return array_map(fn (array $item): array => ['id' => $item['id'], 'position' => $item['position']], $question['items'] ?? []);
    }

    /**
     * @return list<int>
     */
    private static function positions(string $arrangement): array
    {
        return array_map('intval', explode(',', $arrangement));
    }
}
