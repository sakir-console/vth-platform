<?php

namespace App\Modules\Learning\Http\Requests;

/**
 * Every learner write (spec §4.5, §8.3): the permission check of
 * LearnerReadRequest, then `request_key` (a UUID, lower-cased before
 * validation) and the prohibited set: nothing a client sends can name a
 * student, an institute, an enrolment, a version, a state, an outcome, a
 * correctness, an option or item row, a reward or, where the path already
 * carries it, the class subject. Learners answer by shown keys only (D-154).
 */
class LearnerWriteRequest extends LearnerReadRequest
{
    private const PROHIBITED = [
        'student_user_id', 'user_id', 'institute_id', 'student_enrollment_id', 'enrollment_id', 'content_version_id',
        'curriculum_version_id', 'status', 'outcome', 'is_correct', 'is_evidence', 'state', 'kind', 'mode', 'version',
        'option_id', 'item_id', 'positions', 'reason', 'amount', 'badge_key', 'stars',
    ];

    private const FIELDS = [
        'request_key', 'round_number', 'from_variant', 'block_lineage_id', 'run_question_id', 'option_key', 'number',
        'arrangement', 'learning_concept_id',
    ];

    protected function prepareForValidation(): void
    {
        $key = $this->input('request_key');

        if (is_string($key)) {
            $this->merge(['request_key' => strtolower(trim($key))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->prohibitedFields(),
            'request_key' => ['required', 'string', 'uuid'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function prohibitedFields(): array
    {
        $fields = self::PROHIBITED;

        if ($this->route('classSubject') !== null) {
            $fields[] = 'class_subject_id';
        }

        return array_fill_keys($fields, ['prohibited']);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (self::FIELDS as $field) {
            $attributes[$field] = (string) __('learning.fields.'.$field);
        }

        return $attributes;
    }

    public function requestKey(): string
    {
        return strtolower((string) $this->validated('request_key'));
    }
}
