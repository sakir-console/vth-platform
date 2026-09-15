<?php

namespace App\Support\Api;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bangla text in API JSON is sent as UTF-8 instead of six-character \uXXXX
 * escapes, roughly halving the size of Bangla payloads.
 */
final class EncodeUnescapedUnicode
{
    public const FLAGS = JSON_UNESCAPED_UNICODE;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $response->setEncodingOptions($response->getEncodingOptions() | self::FLAGS);
        }

        return $response;
    }
}
