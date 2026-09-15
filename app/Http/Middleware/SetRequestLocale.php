<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Selects the response language for API requests from Accept-Language.
 *
 * Registered as global middleware so that routing failures (404/405) are
 * localized too; web requests are left alone because the SPA shell is
 * Bangla-first and the client chooses its own display language.
 *
 * Bangla is returned when the header is absent or names no supported
 * language. A stored per-user preference takes precedence once accounts
 * exist (Phase 1C).
 */
final class SetRequestLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api', 'api/*')) {
            return $next($request);
        }

        $locale = $this->negotiate($request);

        App::setLocale($locale);

        $response = $next($request);

        // An authenticated user's stored preference may have replaced the
        // negotiated locale further down the stack.
        $response->headers->set('Content-Language', App::getLocale());
        $response->setVary(array_values(array_unique([...$response->getVary(), 'Accept-Language'])));

        return $response;
    }

    private function negotiate(Request $request): string
    {
        /** @var list<string> $supported */
        $supported = array_keys(config('vth.locales'));
        $default = (string) config('vth.default_locale');

        if (! $request->headers->has('Accept-Language')) {
            return $default;
        }

        // The default goes first: Symfony returns the first entry when no
        // preferred language matches.
        $preferred = $request->getPreferredLanguage(array_values(array_unique([$default, ...$supported])));

        return in_array($preferred, $supported, true) ? $preferred : $default;
    }
}
