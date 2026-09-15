<?php

namespace App\Support\Api;

use RuntimeException;

/**
 * An expected API failure with a stable error code. ApiExceptionRenderer
 * turns it into the standard error envelope, adding extra() fields.
 */
abstract class ApiException extends RuntimeException
{
    abstract public function status(): int;

    abstract public function errorCode(): ApiErrorCode;

    /**
     * Additional machine-readable fields merged into the error envelope.
     *
     * @return array<string, mixed>
     */
    public function extra(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [];
    }
}
