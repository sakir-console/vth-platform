<?php

namespace App\Modules\Analytics\Http\Resources;

/**
 * StudentInsight (spec §8.2, T2): one child of the section, named by the
 * enrolment id (D-213), with the concept and misconception states of this
 * class subject since `data_since`, the misconceptions shown in this
 * section's tests, 14 day squares of learning activity with the lessons
 * finished and the practice done, and the section's checks with the
 * child's status and result. Dates only, never a time of day; no reward,
 * answer or confusion detail (D-215).
 */
final class StudentInsightPresenter
{
    /**
     * @param  array<string, mixed>  $assignment  the AssignmentRef
     * @param  array<string, mixed>  $student  the StudentRef
     * @param  array<string, mixed>  $insight  StudentInsightQuery::forChild()
     * @return array<string, mixed>
     */
    public static function present(array $assignment, array $student, array $insight): array
    {
        return [
            'assignment' => $assignment,
            'student' => $student,
            'today' => $insight['today'],
            'data_since' => $insight['data_since'],
            'concepts' => $insight['concepts'],
            'misconceptions' => $insight['misconceptions'],
            'in_tests' => $insight['in_tests'],
            'activity' => [
                'days' => $insight['activity']['days'],
                'lessons_finished' => $insight['activity']['lessons_finished'],
                'practice_done' => $insight['activity']['practice_done'],
            ],
            'assessments' => $insight['assessments'],
        ];
    }
}
