<?php

namespace App\Modules\Assessment\Http\Requests;

use Closure;

/**
 * S4: the child's one final answer to an item of their own attempt, by
 * shown keys only (spec §5.6, §7.4, the Phase 4 L9 rules): `request_key`,
 * `item_id` and exactly one of `option_key` (1–4, choice and blank),
 * `number` (a whole number, Bengali digits accepted) or `arrangement` (3–5
 * shown keys 1–5, match and order). Which field the item's type needs is
 * the Action's (422 at the field).
 */
final class AttemptAnswerRequest extends StudentAssessmentCommandRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'item_id' => ['required', 'string', 'ulid'],
            'option_key' => ['bail', 'required_without_all:number,arrangement', 'prohibits:number,arrangement', 'integer', 'between:1,4'],
            'number' => ['bail', 'required_without_all:option_key,arrangement', 'prohibits:arrangement', $this->numberRule()],
            'arrangement' => ['bail', 'required_without_all:option_key,number', $this->arrangementRule()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = parent::attributes();

        foreach (['item_id', 'option_key', 'number', 'arrangement'] as $key) {
            $attributes[$key] = (string) __('assessment.fields.'.$key);
        }

        return $attributes;
    }

    /**
     * @return list<string>
     */
    protected function bodyKeys(): array
    {
        return ['request_key', 'item_id', 'option_key', 'number', 'arrangement'];
    }

    public function itemId(): string
    {
        return strtolower((string) $this->validated('item_id'));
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
