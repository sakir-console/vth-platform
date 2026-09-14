<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Web Shell Lines
    |--------------------------------------------------------------------------
    |
    | Text rendered by the Blade shell (resources/views/app.blade.php). The
    | "meta" group must match resources/js/i18n/locales/en/meta.json exactly
    | (MetadataParityTest). Everything else lives in resources/js/i18n.
    |
    */

    'noscript' => 'Please enable JavaScript in your browser to use VTH.',

    'site_name' => 'VTH',

    'og_locale' => 'en_GB',

    'meta' => [
        'home' => [
            'title' => 'VTH — A virtual tutor so children can learn at home',
            'description' => 'Virtual Tutorial Home (VTH) for Class 3 students. It works from the NCTB textbook page by page, explains, asks questions, spots mistakes — and explains again more simply when a child says “I didn\'t understand”.',
        ],
        'login' => [
            'title' => 'Log in — VTH',
            'description' => 'Sign in to VTH with your mobile number. No password to remember — separate profiles for siblings on one phone.',
        ],
        'notFound' => [
            'title' => 'Page not found — VTH',
            'description' => 'The page you are looking for does not exist or has been moved.',
        ],
    ],

];
