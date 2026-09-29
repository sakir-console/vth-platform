<?php

namespace App\Modules\Learning\Support;

use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Throwable;

/**
 * "Commit, then refuse" (spec §4.5, §6.1, §6.8): a learner transaction that
 * must keep what it already wrote (a stale walk it ended, the open run it
 * expired) returns this value from its closure instead of throwing, so the
 * transaction commits; the caller throws the refusal after the commit.
 */
final readonly class LearnerRefusal
{
    public function __construct(public Throwable $refusal) {}

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function of(ApiErrorCode $code, int $status, array $extra = []): self
    {
        return new self(new RefusedRequest($code, $status, $extra));
    }

    /**
     * Throws the refusal when the transaction's result is one, otherwise
     * returns the result.
     *
     * @template T
     *
     * @param  T|self  $result
     * @return T
     */
    public static function unwrap(mixed $result): mixed
    {
        if ($result instanceof self) {
            throw $result->refusal;
        }

        return $result;
    }
}
