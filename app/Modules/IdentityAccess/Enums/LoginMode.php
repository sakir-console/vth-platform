<?php

namespace App\Modules\IdentityAccess\Enums;

/**
 * Input-format hint sent by a sign-in form. It only selects how the
 * identifier is parsed; it never identifies a role or grants access.
 */
enum LoginMode: string
{
    case Phone = 'phone';
    case Username = 'username';
    case PhoneOrEmail = 'phone_or_email';
}
