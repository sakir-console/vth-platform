<?php

namespace App\Modules\IdentityAccess\Auth;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiException;

/**
 * An authenticated request that the account may not perform right now:
 * the account became pending or suspended, the password must be changed,
 * or the endpoint needs a specific authentication method.
 */
final class AccountAccessDenied extends ApiException
{
    public function __construct(private readonly ApiErrorCode $apiErrorCode, private readonly int $httpStatus = 403)
    {
        parent::__construct($apiErrorCode->value);
    }

    public function status(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): ApiErrorCode
    {
        return $this->apiErrorCode;
    }
}
