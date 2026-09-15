<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    'identifier' => [
        'invalid_phone' => 'Enter a valid 11-digit Bangladeshi mobile number.',
        'invalid_email' => 'Enter a valid email address.',
        'invalid_username' => 'Usernames have 4–32 English letters, digits or . _ - and must start with a letter.',
        'invalid_any' => 'Enter a valid mobile number, email address or username.',
    ],

    'fields' => [
        'identifier' => 'sign-in ID',
        'password' => 'password',
        'password_confirmation' => 'password confirmation',
        'current_password' => 'current password',
        'device_name' => 'device name',
        'login_mode' => 'sign-in type',
        'locale' => 'language',
    ],

    'password_rules' => [
        'too_long' => 'The password may be at most :max bytes. Please choose a slightly shorter one.',
        'too_common' => 'This password is too easy to guess. Please choose another.',
        'matches_identifier' => 'The password cannot be your mobile number, email address or username.',
    ],

];
