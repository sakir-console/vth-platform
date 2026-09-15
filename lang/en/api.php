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
        'institute_feature_disabled' => 'This feature is turned off for this institute, so this action is paused for now.',
        'permission_grant_not_delegable' => 'This permission cannot be given to an instructor.',
        'permission_grant_target_ineligible' => 'Permissions can be given only to an active instructor of this institute.',
        'permission_grant_self_forbidden' => 'You cannot change your own permissions.',
        'instructor_application_invalid_transition' => 'This action is not possible in the application’s current status.',
        'instructor_application_limit_reached' => 'You have reached the limit of open instructor applications. You can apply again once an earlier application is decided or withdrawn.',
        'instructor_application_duplicate_open' => 'You already have an open application to this institute.',
        'instructor_application_already_instructor' => 'This account is already an instructor at this institute.',
        'instructor_application_membership_unavailable' => 'This account’s membership of the institute is suspended or revoked, so the Instructor role cannot be added.',
        'instructor_application_applicant_ineligible' => 'The applicant’s account is not active, so the application cannot be approved.',
        'instructor_application_self_review_forbidden' => 'You cannot review your own instructor application.',
        'instructor_application_institute_unavailable' => 'This institute is not active or has not completed setup, so instructors cannot be added.',
        'instructor_account_temporary_password_unavailable' => 'A new temporary password cannot be issued for this account. The person may already have chosen a password, or the account is linked elsewhere.',
        'student_application_invalid_transition' => 'This action is not possible in the application’s current status.',
        'student_application_limit_reached' => 'You have reached the limit of open student applications. You can apply again once an earlier application is decided or withdrawn.',
        'student_application_self_review_forbidden' => 'You cannot review an application you made yourself.',
        'student_application_applicant_ineligible' => 'The guardian’s account is not active, so the application cannot be approved.',
        'student_application_institute_unavailable' => 'This institute is not active or has not completed setup.',
        'student_account_password_unavailable' => 'The child’s first password has already been set and cannot be changed here.',
        'student_account_temporary_password_unavailable' => 'A new temporary password cannot be issued for this student account. It may already have been used, or the account is linked elsewhere.',
        'guardian_account_ineligible' => 'This account cannot be linked as a guardian.',
        'guardian_link_invalid_transition' => 'This action is not possible in the link’s current status.',
        'guardian_link_duplicate_request' => 'You already have a pending request for this institute and username.',
        'guardian_link_limit_reached' => 'You have reached the limit of pending link requests.',
        'guardian_link_guardian_limit_reached' => 'This student already has the maximum number of verified guardians.',
        'guardian_link_student_unavailable' => 'No active student at this institute matches these details.',
        'guardian_link_already_linked' => 'This guardian is already linked to this student or waiting to be linked.',
        'guardian_link_self_review_forbidden' => 'You cannot decide on your own guardian link.',
        'guardian_link_inactive' => 'The student’s account, membership or institute is not active.',
        'document_limit_reached' => 'No more files can be added to this application.',
        'document_storage_failed' => 'The file could not be saved. Please try again shortly.',
        'http_method_not_allowed' => 'This request is not supported here.',
        'http_rate_limited' => 'Too many requests. Please wait a moment and try again.',
        'http_error' => 'The request could not be completed.',
        'server_unavailable' => 'The service is temporarily unavailable. Please try again shortly.',
        'server_error' => 'Something went wrong on our side. Please try again shortly.',
    ],

];
