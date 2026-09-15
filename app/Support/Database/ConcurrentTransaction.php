<?php

namespace App\Support\Database;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Runs a callback in a database transaction, retrying a bounded number of
 * times when MySQL reports a deadlock or lock-wait timeout. When retries are
 * exhausted the client receives 409 resource.conflict and may try again.
 *
 * Callbacks must be safe to re-run: they re-read and lock their rows and
 * perform no filesystem or other external side effects.
 *
 * Lock order used by every writer (see docs/architecture.md):
 * users → institute_applications → institute_application_documents →
 * institutes → institute_memberships.
 */
final class ConcurrentTransaction
{
    use DetectsConcurrencyErrors;

    public const ATTEMPTS = 3;

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public function run(callable $callback, int $attempts = self::ATTEMPTS): mixed
    {
        try {
            return DB::transaction($callback(...), $attempts);
        } catch (QueryException $exception) {
            if ($this->causedByConcurrencyError($exception)) {
                throw new RefusedRequest(ApiErrorCode::Conflict, 409);
            }

            throw $exception;
        }
    }
}
