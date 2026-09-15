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
        'auth_invalid_credentials' => 'The sign-in details are incorrect. Please try again.',
        'auth_too_many_attempts' => 'Too many unsuccessful attempts. Please wait a moment and try again.',
        'auth_account_pending' => 'Your account is still waiting for approval.',
        'auth_account_suspended' => 'Your account is temporarily suspended. Please contact your institute.',
        'auth_temporary_password_expired' => 'Your temporary password has expired. Please contact your institute for a new one.',
        'auth_password_change_required' => 'Please change your password before continuing.',
        'auth_current_password_incorrect' => 'The current password is incorrect.',
        'auth_token_required' => 'This action is only available to app tokens.',
        'auth_session_required' => 'This action is only available from a website session.',
        'resource_not_found' => 'We could not find what you were looking for.',
        'http_method_not_allowed' => 'This request is not supported here.',
        'http_rate_limited' => 'Too many requests. Please wait a moment and try again.',
        'http_error' => 'The request could not be completed.',
        'server_unavailable' => 'The service is temporarily unavailable. Please try again shortly.',
        'server_error' => 'Something went wrong on our side. Please try again shortly.',
    ],

];
