<?php

namespace App\Modules\Learning\Http\Requests;

/**
 * P1: start or resume the child's targeted practice of one misconception of
 * the class subject's current curriculum version (spec §5.5, §7.4). The body
 * is `request_key` and `learning_misconception_id` only: the Phase 4 and
 * Phase 5 prohibited lists, and every other key, answer 422 `prohibited`
 * at that key (D-224).
 */
final class StartPracticeRunRequest extends LearnerWriteRequest
{
    /** The write-body keys every Phase 5 write refuses (spec §7.4, D-224). */
    private const PHASE5_PROHIBITED = [
        'institute_id', 'class_section_id', 'class_subject_id', 'instructor_assignment_id', 'student_user_id', 'enrollment_id',
        'student_enrollment_id', 'status', 'is_correct', 'correct', 'item_count', 'curriculum_version_id', 'option_id', 'score',
        'rank', 'sort', 'order', 'note', 'comment', 'remark', 'reason',
    ];

    private const BODY = ['request_key', 'learning_misconception_id'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $prohibited = array_fill_keys(self::PHASE5_PROHIBITED, ['prohibited']);

        foreach (array_keys($this->all()) as $key) {
            if (! in_array($key, self::BODY, true)) {
                $prohibited[(string) $key] = ['prohibited'];
            }
        }

        return [
            ...parent::rules(),
            ...$prohibited,
            'learning_misconception_id' => ['required', 'string', 'ulid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'learning_misconception_id' => (string) __('learning.fields.learning_misconception_id'),
        ];
    }

    public function misconceptionId(): string
    {
        return strtolower((string) $this->validated('learning_misconception_id'));
    }
}
