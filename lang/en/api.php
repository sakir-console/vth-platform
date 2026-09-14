<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API Error Messages
    |--------------------------------------------------------------------------
    |
    | One message per App\Support\Api\ApiErrorCode. Clients must branch on the
    | "code" field, never on these texts.
    |
    */

    'errors' => [
        'validation_failed' => 'The submitted information is not valid. Please check it and try again.',
        'auth_unauthenticated' => 'Please sign in to continue.',
        'auth_forbidden' => 'You do not have permission to do this.',
        'auth_csrf_token_mismatch' => 'Your session has expired. Please refresh the page and try again.',
        'resource_not_found' => 'We could not find what you were looking for.',
        'http_method_not_allowed' => 'This request is not supported here.',
        'http_rate_limited' => 'Too many requests. Please wait a moment and try again.',
        'http_error' => 'The request could not be completed.',
        'server_unavailable' => 'The service is temporarily unavailable. Please try again shortly.',
        'server_error' => 'Something went wrong on our side. Please try again shortly.',
    ],

];
