<?php

namespace App\Modules\Learning\Http;

use Illuminate\Http\JsonResponse;

/**
 * Every learner and guardian learning response (spec §8.1): `{data: …}`,
 * never cached (`Cache-Control: no-store, private`, `Pragma: no-cache`),
 * and `Idempotent-Replayed: true|false` on the writes that replay by key.
 */
final class LearnerJson
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function respond(array $data, int $status = 200, ?bool $replayed = null): JsonResponse
    {
        $response = response()->json(['data' => $data], $status, [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
        ]);

        if ($replayed !== null) {
            $response->header('Idempotent-Replayed', $replayed ? 'true' : 'false');
        }

        return $response;
    }
}
