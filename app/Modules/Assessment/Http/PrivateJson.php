<?php

namespace App\Modules\Assessment\Http;

use Illuminate\Http\JsonResponse;

/**
 * Every Phase 5 JSON response of the Assessment and Analytics modules
 * (spec §4.2): `{data: …}`, never cached (`Cache-Control: no-store,
 * private`, `Pragma: no-cache`), and `Idempotent-Replayed: true|false` on
 * the writes that replay by key (the Phase 4 LearnerJson headers).
 * Paginated lists (T4, T5, O2) answer `{data: [...], meta: {...}}` plus any
 * pinned sibling keys, with the same headers.
 */
final class PrivateJson
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function respond(array $data, int $status = 200, ?bool $replayed = null): JsonResponse
    {
        return self::send(['data' => $data], $status, $replayed);
    }

    /**
     * A page of a list: `{data: [...], meta: {...}}`, and the extra top-level
     * keys a presenter pins beside them (T4: `curriculum_available`, `filters`).
     *
     * @param  list<mixed>  $data
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $extra
     */
    public static function page(array $data, array $meta, array $extra = []): JsonResponse
    {
        return self::send(['data' => $data, 'meta' => $meta, ...$extra], 200, null);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function send(array $body, int $status, ?bool $replayed): JsonResponse
    {
        $response = response()->json($body, $status, [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
        ]);

        if ($replayed !== null) {
            $response->header('Idempotent-Replayed', $replayed ? 'true' : 'false');
        }

        return $response;
    }
}
