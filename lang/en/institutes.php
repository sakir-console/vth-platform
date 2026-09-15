<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Institute Registration and Applications
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'institute_name' => 'institute name',
        'institute_name_en' => 'institute name in English',
        'has_eiin' => 'whether the institute has an EIIN',
        'eiin' => 'EIIN',
        'institute_type' => 'institute type',
        'address_line' => 'address',
        'division' => 'division',
        'district' => 'district',
        'upazila' => 'upazila',
        'union_name' => 'union',
        'contact_phone' => 'institute phone number',
        'contact_email' => 'institute email',
        'head_name' => 'name of the head of the institute',
        'head_designation' => 'designation of the head of the institute',
        'display_name' => 'your name',
        'phone' => 'your mobile number',
        'email' => 'your email',
        'version' => 'version',
        'declaration_accepted' => 'declaration that the information is correct',
        'response_note' => 'your response',
        'reason' => 'reason',
        'message' => 'message',
        'internal_note' => 'internal note',
        'applicant_note' => 'message to the applicant',
        'file' => 'file',
    ],

    'validation' => [
        'eiin_format' => 'An EIIN may contain digits only (up to 16). This checks the format only; it is not an official verification.',
        'eiin_required' => 'You said the institute has an EIIN. Please enter it.',
        'contact_phone' => 'Enter a Bangladesh mobile or landline number starting with 0 or +880.',
        'contact_email' => 'Enter a valid email address.',
        'district_division' => 'The selected district is not in this division.',
        'required_for_submission' => 'Please provide the :attribute before submitting.',
        'documents_required' => 'Please add at least one supporting document before submitting.',
    ],

    'registration' => [
        'identifier_unavailable' => 'A new account cannot be created with this mobile number or email. If you already have an account, sign in and apply from there.',
    ],

    'documents' => [
        'invalid_type' => 'Only PDF, JPG, JPEG or PNG files are accepted, and the file content must match its name.',
    ],

    'features' => [
        'fields' => [
            'enabled' => 'Enabled',
            'version' => 'Version',
            'reason' => 'Reason',
        ],
    ],

    'permissions' => [
        'fields' => [
            'revision' => 'Revision',
            'changes' => 'Permission changes',
        ],
        'not_delegable' => 'Only the listed instructor permissions can be changed.',
    ],

];
