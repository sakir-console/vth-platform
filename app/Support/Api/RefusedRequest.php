<?php

namespace App\Support\Api;

/**
 * A request that is well-formed but cannot be carried out in the current
 * state: an invalid lifecycle transition, a stale version, a limit, or a
 * conflicting record. Rendered as the standard error envelope.
 */
final class RefusedRequest extends ApiException
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        private readonly ApiErrorCode $apiErrorCode,
        private readonly int $httpStatus,
        private readonly array $extra = [],
    ) {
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

    public function extra(): array
    {
        return $this->extra;
    }
}
