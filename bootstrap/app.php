<?php

use App\Http\Middleware\SetRequestLocale;
use App\Support\Api\ApiException;
use App\Support\Api\ApiExceptionRenderer;
use App\Support\Api\EncodeUnescapedUnicode;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First-party SPA requests from stateful domains get session + CSRF
        // protection on /api; token clients (Flutter) are unaffected.
        $middleware->statefulApi();

        // Bangla in API JSON is sent as UTF-8, not \uXXXX escapes.
        $middleware->api(append: [EncodeUnescapedUnicode::class]);

        // API clients get a JSON 401 instead of a redirect to a login page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api', 'api/*') ? null : '/login');

        // Global so routing failures (404/405) are localized as well; the
        // middleware itself only acts on /api requests.
        $middleware->append(SetRequestLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Expected API outcomes (wrong password, rate limit, account status) are not errors to log.
        $exceptions->dontReport([ApiException::class]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );

        $exceptions->render(
            fn (Throwable $exception, Request $request) => (new ApiExceptionRenderer((bool) config('app.debug')))
                ->render($exception, $request),
        );
    })->create();
