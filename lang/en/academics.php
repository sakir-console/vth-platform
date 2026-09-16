<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Academic Structure, Enrollments and Instructor Assignments (Phase 2)
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'name' => 'name',
        'starts_on' => 'start date',
        'ends_on' => 'end date',
        'version' => 'version',
        'confirm' => 'confirmation',
        'academic_level_id' => 'class',
        'subject_id' => 'subject',
        'section_name' => 'section name',
        'membership_id' => 'member',
        'class_section_id' => 'section',
        'class_subject_id' => 'subject',
        'roll_number' => 'roll number',
        'status' => 'status',
        'reason' => 'reason',
        'q' => 'search',
    ],

    'validation' => [
        'session_too_long' => 'A session may last at most two years.',
        'roll_number_format' => 'A roll number may contain digits, English capital letters and hyphens (up to 16 characters).',
    ],

];
