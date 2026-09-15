<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Guardians, students and links
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'requested_institute_id' => 'institute',
        'student_display_name' => 'child’s name',
        'relationship' => 'relationship',
        'applicant_message' => 'message to the institute',
        'declaration_accepted' => 'declaration',
        'submission_key' => 'submission key',
        'response_note' => 'your response',
        'student_username' => 'student username',
        'current_password' => 'your password',
        'password' => 'child’s password',
        'password_confirmation' => 'child’s password confirmation',
        'display_name' => 'name',
        'phone' => 'mobile number',
        'email' => 'email',
        'guardian' => 'guardian',
        'guardian_display_name' => 'guardian’s name',
        'guardian_phone' => 'guardian’s mobile number',
        'guardian_email' => 'guardian’s email',
        'guardian_relationship' => 'guardian’s relationship',
        'version' => 'version',
        'reason' => 'reason',
        'message' => 'message',
        'internal_note' => 'internal note',
        'applicant_note' => 'message to the guardian',
        'status' => 'status',
        'q' => 'search text',
        'locale' => 'language',
    ],

    'validation' => [
        'institute_unavailable' => 'This institute is not accepting student applications. Choose an institute from the search results.',
        'username_format' => 'Enter the student’s username exactly as the institute or the student gave it.',
    ],

    'accounts' => [
        'identifier_conflict' => 'A guardian account cannot be created or invited with these details. Use only new details for a new guardian, or only details that all belong to the same existing account.',
    ],

];
