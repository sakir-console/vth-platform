<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiException;

/**
 * A sign-in attempt was refused. Unknown identifiers, wrong passwords,
 * inactive accounts and accounts without a password all use
 * InvalidCredentials, so responses never reveal whether an account exists.
 */
final class AuthenticationFailed extends ApiException
{
    public function __construct(
        public readonly LoginFailureReason $reason,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($reason->value);
    }

    public function status(): int
    {
        return $this->reason->status();
    }

    public function errorCode(): ApiErrorCode
    {
        return $this->reason->errorCode();
    }

    public function extra(): array
    {
        return $this->retryAfter === null ? [] : ['retry_after' => $this->retryAfter];
    }

    public function headers(): array
    {
        return $this->retryAfter === null ? [] : ['Retry-After' => (string) $this->retryAfter];
    }
}
