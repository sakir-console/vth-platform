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

];
