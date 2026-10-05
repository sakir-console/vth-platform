<?php

namespace App\Modules\Assessment\Http\Requests\Concerns;

/**
 * The write-body rule of every Phase 5 write (spec §7.4, D-075, D-212,
 * D-224): no body names an institute, a child, an enrolment, a section, a
 * class subject, a status, a correctness, a count, a version of the
 * curriculum or an option row, and no body carries a score, a rank, a sort,
 * an order or staff free text about a child (`note`, `comment`, `remark`,
 * `reason`). Those keys, and every key the endpoint does not list, answer
 * 422 validation.failed with the `prohibited` message at the key.
 */
trait ProhibitsWriteKeys
{
    /** @var list<string> */
    public const PHASE5_PROHIBITED = [
        'institute_id', 'class_section_id', 'class_subject_id', 'instructor_assignment_id', 'student_user_id', 'enrollment_id',
        'student_enrollment_id', 'status', 'is_correct', 'correct', 'item_count', 'curriculum_version_id', 'option_id', 'score',
        'rank', 'sort', 'order', 'note', 'comment', 'remark', 'reason',
    ];

    /**
     * The body keys this write accepts.
     *
     * @return list<string>
     */
    abstract protected function bodyKeys(): array;

    /**
     * `prohibited` for the Phase 5 list and for every unlisted top-level key.
     *
     * @return array<string, list<string>>
     */
    protected function prohibitedKeys(): array
    {
        $rules = array_fill_keys(self::PHASE5_PROHIBITED, ['prohibited']);

        foreach (array_keys($this->all()) as $key) {
            if (! in_array((string) $key, $this->bodyKeys(), true)) {
                $rules[(string) $key] = ['prohibited'];
            }
        }

        return $rules;
    }
}
