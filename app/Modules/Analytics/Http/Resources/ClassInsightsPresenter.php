<?php

namespace App\Modules\Analytics\Http\Resources;

/**
 * ClassInsights (spec §8.2, T1): the assignment, the day, `data_since`
 * (D-235), the `learning` state, the windows, the section's children now
 * in roll order, the concept states, the misconceptions and the stuck
 * spots. Children are named by enrolment id only (D-213); no rank, average,
 * share, star, badge, streak or time of day (D-215).
 */
final class ClassInsightsPresenter
{
    /**
     * @param  array<string, mixed>  $assignment  the AssignmentRef
     * @param  array<string, mixed>  $insights  ClassInsightsQuery::forAssignment()
     * @return array<string, mixed>
     */
    public static function present(array $assignment, array $insights): array
    {
        return [
            'assignment' => $assignment,
            'today' => $insights['today'],
            'data_since' => $insights['data_since'],
            'learning_paused' => $insights['learning_paused'],
            'curriculum_available' => $insights['curriculum_available'],
            'windows' => $insights['windows'],
            // The configured minimum of children behind a stuck spot, so the page states the rule the server applied.
            'stuck_spot_min_students' => $insights['stuck_spot_min_students'],
            'students' => $insights['students'],
            'concepts' => $insights['concepts'],
            'misconceptions' => $insights['misconceptions'],
            'stuck_spots' => $insights['stuck_spots'],
        ];
    }
}
