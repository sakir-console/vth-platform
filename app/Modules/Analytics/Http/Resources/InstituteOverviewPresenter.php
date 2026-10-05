<?php

namespace App\Modules\Analytics\Http\Resources;

/**
 * InstituteLearningOverview (spec §8.2, O1): the active session, the day,
 * `data_since` (D-235), the suppression threshold, the `learning` state and
 * the classes in level order with their CountBands and listable entries.
 * Never a child id or name (D-214).
 */
final class InstituteOverviewPresenter
{
    /**
     * @param  array<string, mixed>  $overview  InstituteOverviewQuery::forInstitute()
     * @return array<string, mixed>
     */
    public static function present(array $overview): array
    {
        return [
            'session' => $overview['session'],
            'today' => $overview['today'],
            'data_since' => $overview['data_since'],
            'min_group_size' => $overview['min_group_size'],
            'learning_paused' => $overview['learning_paused'],
            'classes' => $overview['classes'],
        ];
    }
}
