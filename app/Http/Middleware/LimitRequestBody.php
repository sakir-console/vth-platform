<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request body larger than the limit held by a config key, before
 * the Form Request runs. Attached by class name with the config key as its
 * parameter, for example `LimitRequestBody::class.':vth.curriculum.max_document_bytes'`.
 *
 * A missing Content-Length is refused too, so a chunked body cannot bypass
 * the limit. The refusal is 413 with the standard `http.error` code. The raw
 * body has already been read by PHP by then, so PHP's post_max_size and the
 * web server bound it first.
 */
final class LimitRequestBody
{
    public function handle(Request $request, Closure $next, string $configKey): Response
    {
        $limit = (int) config($configKey);
        $length = $request->headers->get('Content-Length');

        if ($limit < 1 || $length === null || preg_match('/^\d+$/', $length) !== 1 || (int) $length > $limit) {
            throw new PostTooLargeException;
        }

        return $next($request);
    }
}
