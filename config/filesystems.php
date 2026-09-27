<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // Not served: Laravel's signed /storage/{path} GET and PUT routes stay
        // unregistered. Private files are only delivered by authorised controllers.
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Institute application documents (Phase 1D-A): private, never served
        // by URL, paths built from server ULIDs only.
        'institute_documents' => [
            'driver' => 'local',
            // Browser tests point this at storage/playwright; never public.
            'root' => env('VTH_INSTITUTE_DOCUMENTS_ROOT', storage_path('app/private/institute-documents')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Curriculum and content media (Phase 3): a private image and audio
        // library, never served by URL, paths built from server ULIDs only.
        // Symbolic links are skipped when listing, never followed. Each
        // environment needs its own root; browser tests point it at
        // storage/playwright.
        'content_media' => [
            'driver' => 'local',
            'root' => env('VTH_CONTENT_MEDIA_ROOT', storage_path('app/private/content-media')),
            'visibility' => 'private',
            'serve' => false,
            'throw' => true,
            'report' => false,
            'links' => 'skip',
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
