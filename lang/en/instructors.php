<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Instructor applications and accounts
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'requested_institute_id' => 'institute',
        'designation' => 'designation',
        'applicant_message' => 'message to the institute',
        'declaration_accepted' => 'declaration',
        'response_note' => 'your response',
        'reason' => 'reason',
        'message' => 'message',
        'internal_note' => 'internal note',
        'applicant_note' => 'message to the applicant',
        'version' => 'version',
        'current_password' => 'your password',
        'display_name' => 'instructor’s name',
        'phone' => 'mobile number',
        'email' => 'email',
        'status' => 'status',
        'q' => 'search text',
        'purpose' => 'search purpose',
        'locale' => 'language',
    ],

    'validation' => [
        'institute_unavailable' => 'This institute is not accepting instructor applications. Choose an institute from the search results.',
        'search_too_short' => 'Enter at least 2 characters of the institute name, or its EIIN.',
    ],

    'accounts' => [
        'identifier_unavailable' => 'An account cannot be created with this mobile number or email. If the person already has a VTH account, ask them to sign in and apply to your institute.',
    ],

];
