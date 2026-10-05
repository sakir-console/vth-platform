<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Learning insights and weekly summaries (Phase 5)
    |--------------------------------------------------------------------------
    |
    | Field names and validation messages of the guardian weekly summary and
    | the teacher and institute learning views.
    |
    */

    'fields' => [
        'week' => 'week',
        'page' => 'page',
        'per_page' => 'per page',
    ],

    'validation' => [
        'week_unavailable' => 'The summary of this week is not available. Choose a week from the list.',
    ],

];
