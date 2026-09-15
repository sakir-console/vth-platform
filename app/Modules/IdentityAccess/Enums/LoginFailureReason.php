<?php

namespace App\Modules\IdentityAccess\Enums;

use App\Support\Api\ApiErrorCode;

enum LoginFailureReason: string
{
    case InvalidCredentials = 'invalid_credentials';
    case AccountPending = 'account_pending';
    case AccountSuspended = 'account_suspended';
    case TemporaryPasswordExpired = 'temporary_password_expired';
    case RateLimited = 'rate_limited';

    public function errorCode(): ApiErrorCode
    {
        return match ($this) {
            self::InvalidCredentials => ApiErrorCode::InvalidCredentials,
            self::AccountPending => ApiErrorCode::AccountPending,
            self::AccountSuspended => ApiErrorCode::AccountSuspended,
            self::TemporaryPasswordExpired => ApiErrorCode::TemporaryPasswordExpired,
            self::RateLimited => ApiErrorCode::TooManyAttempts,
        };
    }

    public function status(): int
    {
        return match ($this) {
            self::InvalidCredentials => 422,
            self::RateLimited => 429,
            default => 403,
        };
    }
}
