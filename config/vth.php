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

];
