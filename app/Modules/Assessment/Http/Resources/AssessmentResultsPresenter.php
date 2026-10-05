<?php

namespace App\Modules\Assessment\Http\Resources;

use App\Modules\Assessment\Support\TeachingScope;

/**
 * AssessmentResults (spec §8.1, T12): the check's row, the roster count,
 * the participation per status, the per-item counts with letters and wrong
 * numbers and their misconceptions, the children per misconception
 * (enrolment ids in roll order) and every roster child in roll order with
 * their status and ResultCount. Children are named by the enrolment id and
 * never sorted by a result (D-213).
 */
final class AssessmentResultsPresenter
{
    /**
     * @param  array<string, mixed>  $row  the TeacherAssessmentRow
     * @param  array{roster_count: int, participation: array<string, int>, items: list<array<string, mixed>>, misconceptions: list<array<string, mixed>>, children: list<array<string, mixed>>}  $results
     * @return array<string, mixed>
     */
    public static function present(array $row, array $results): array
    {
        return [
            'assessment' => $row,
            'roster_count' => $results['roster_count'],
            'participation' => $results['participation'],
            'items' => $results['items'],
            'misconceptions' => $results['misconceptions'],
            'children' => array_map(fn (array $child): array => [
                'student' => TeachingScope::studentRef($child['enrollment']),
                'status' => $child['status'],
                'result' => $child['result'],
            ], $results['children']),
        ];
    }
}
