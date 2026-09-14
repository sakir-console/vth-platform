<?php

use App\Http\Middleware\SetRequestLocale;
use App\Support\Api\ApiExceptionRenderer;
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

        // Global so routing failures (404/405) are localized as well; the
        // middleware itself only acts on /api requests.
        $middleware->append(SetRequestLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );

        $exceptions->render(
            fn (Throwable $exception, Request $request) => (new ApiExceptionRenderer((bool) config('app.debug')))
                ->render($exception, $request),
        );
    })->create();
