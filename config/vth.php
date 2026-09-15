<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Locales
    |--------------------------------------------------------------------------
    |
    | Locales the API and web client can serve, in order of preference. The
    | first entry is the platform default. Adding a language means adding it
    | here and providing its translation files; missing keys fall back to
    | the application fallback locale (Bangla).
    |
    */

    'locales' => [
        'bn' => ['name' => 'Bangla', 'native' => 'বাংলা', 'dir' => 'ltr'],
        'en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr'],
    ],

    'default_locale' => env('APP_LOCALE', 'bn'),

    /*
    |--------------------------------------------------------------------------
    | API
    |--------------------------------------------------------------------------
    */

    'api' => [
        'version' => 'v1',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication (Phase 1C)
    |--------------------------------------------------------------------------
    |
    | bcrypt only uses the first 72 bytes of a password, so longer passwords
    | are rejected instead of being silently truncated.
    |
    */

    'auth' => [
        'password_min_length' => 8,
        'password_max_bytes' => 72,
        'token_ttl_days' => (int) env('VTH_TOKEN_TTL_DAYS', 90),
        'token_max_per_user' => (int) env('VTH_TOKEN_MAX_PER_USER', 10),
        'login_history_retention_days' => (int) env('VTH_LOGIN_HISTORY_RETENTION_DAYS', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | Platform administration (Phase 1D-A)
    |--------------------------------------------------------------------------
    |
    | The first Global Admin is created by a server console command with a
    | temporary password that must be changed within this many hours.
    |
    */

    'platform' => [
        'bootstrap_password_ttl_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Institute registration (Phase 1D-A)
    |--------------------------------------------------------------------------
    |
    | Documents: PDF, JPG/JPEG and PNG up to 5 MB each and 5 per application
    | (uploads in progress count). max_rows also bounds removed documents
    | that are kept for reviewers. Cleanup removes abandoned upload
    | reservations, unreferenced files and never-submitted files of
    | withdrawn drafts.
    |
    */

    'institutes' => [
        'max_open_applications' => 3,
        'registrations_per_hour' => (int) env('VTH_INSTITUTE_REGISTRATIONS_PER_HOUR', 5),
        'documents' => [
            'disk' => 'institute_documents',
            'max_files' => 5,
            'max_rows' => 15,
            'max_bytes' => 5 * 1024 * 1024,
            'stale_upload_minutes' => 60,
            'orphan_file_hours' => 24,
            'withdrawn_draft_retention_days' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Instructors (Phase 1D-B)
    |--------------------------------------------------------------------------
    |
    | A person may have a limited number of open instructor applications (one
    | per institute). Accounts created by an Institute Admin get a temporary
    | password that must be changed at first sign-in within this many hours.
    |
    */

    'instructors' => [
        'max_open_applications' => 3,
        'registrations_per_hour' => (int) env('VTH_INSTRUCTOR_REGISTRATIONS_PER_HOUR', 5),
        'temporary_password_ttl_hours' => 72,
        'directory_results' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Guardians and students (Phase 1D-C)
    |--------------------------------------------------------------------------
    |
    | Student accounts are created only through a guardian's approved
    | application or by an Institute Admin. A child has at most this many
    | verified guardians; limits apply to open applications and to unresolved
    | link requests per guardian.
    |
    */

    'guardians' => [
        'registrations_per_hour' => (int) env('VTH_GUARDIAN_REGISTRATIONS_PER_HOUR', 5),
        'max_open_student_applications' => 5,
        'max_open_link_requests' => 5,
        'max_verified_guardians_per_student' => 4,
        'temporary_password_ttl_hours' => 72,
    ],

];
