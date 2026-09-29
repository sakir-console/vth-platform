<?php

namespace App\Modules\Learning\Http\Requests;

use Closure;

/**
 * L9: one answer to a drawn question, by shown keys only (D-154, D-191):
 * exactly one of `option_key` (choice, blank), `number` (a whole number,
 * Bengali digits accepted) or `arrangement` (match, order: 3–5 shown keys).
 * Which field the question's type needs, and the ranges that depend on the
 * question, are checked by AnswerQuestion (spec §6.5 step 5).
 */
final class AnswerRequest extends LearnerWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'run_question_id' => ['required', 'string', 'ulid'],
            'option_key' => ['bail', 'required_without_all:number,arrangement', 'prohibits:number,arrangement', 'integer', 'between:1,4'],
            'number' => ['bail', 'required_without_all:option_key,arrangement', 'prohibits:arrangement', $this->numberRule()],
            'arrangement' => ['bail', 'required_without_all:option_key,number', $this->arrangementRule()],
        ];
    }

    public function runQuestionId(): string
    {
        return strtolower((string) $this->validated('run_question_id'));
    }

    /**
     * The answer fields the child sent.
     *
     * @return array{option_key?: int, number?: int|string, arrangement?: list<int>}
     */
    public function answer(): array
    {
        $validated = $this->validated();
        $answer = [];

        if (isset($validated['option_key'])) {
            $answer['option_key'] = (int) $validated['option_key'];
        }

        if (isset($validated['number'])) {
            $answer['number'] = $validated['number'];
        }

        if (isset($validated['arrangement']) && is_array($validated['arrangement'])) {
            $answer['arrangement'] = array_values(array_map('intval', $validated['arrangement']));
        }

        return $answer;
    }

    private function numberRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && ! (is_string($value) && mb_strlen($value) <= 7)) {
                $fail((string) __('learning.validation.number_format'));
            }
        };
    }

    private function arrangementRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $valid = is_array($value) && array_is_list($value) && count($value) >= 3 && count($value) <= 5;

            foreach ($valid ? $value : [] as $key) {
                if (! is_int($key) || $key < 1 || $key > 5) {
                    $valid = false;
                }
            }

            if (! $valid) {
                $fail((string) __('learning.validation.arrangement_invalid'));
            }
        };
    }
}
