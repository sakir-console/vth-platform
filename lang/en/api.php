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
        'auth_already_authenticated' => 'You are already signed in.',
        'resource_not_found' => 'We could not find what you were looking for.',
        'resource_conflict' => 'This information changed in the meantime. Please reload and try again.',
        'institute_application_invalid_transition' => 'This action is not possible in the application’s current status.',
        'institute_application_limit_reached' => 'You have reached the limit of open applications. You can apply again once an earlier application is decided or withdrawn.',
        'institute_application_duplicate_open' => 'You already have another application under review for this EIIN.',
        'institute_application_applicant_ineligible' => 'The applicant’s account is not active, so the application cannot be approved.',
        'institute_application_self_review_forbidden' => 'You cannot review an application you submitted yourself.',
        'institute_application_upload_in_progress' => 'A file is still uploading. Please try again when the upload has finished.',
        'institute_eiin_unavailable' => 'An institute with this EIIN is already registered.',
        'institute_membership_inactive' => 'Your membership of this institute, or the institute itself, is not active.',
        'document_limit_reached' => 'No more files can be added to this application.',
        'document_storage_failed' => 'The file could not be saved. Please try again shortly.',
        'http_method_not_allowed' => 'This request is not supported here.',
        'http_rate_limited' => 'Too many requests. Please wait a moment and try again.',
        'http_error' => 'The request could not be completed.',
        'server_unavailable' => 'The service is temporarily unavailable. Please try again shortly.',
        'server_error' => 'Something went wrong on our side. Please try again shortly.',
    ],

];
