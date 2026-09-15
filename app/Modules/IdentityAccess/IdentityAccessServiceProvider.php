<?php

namespace App\Modules\IdentityAccess;

use App\Modules\IdentityAccess\Auth\AuthenticationFailed;
use App\Modules\IdentityAccess\Console\CreateTestingAuthAccounts;
use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Http\Middleware\ApplyUserLocale;
use App\Modules\IdentityAccess\Http\Middleware\EnsureAccountIsActive;
use App\Modules\IdentityAccess\Http\Middleware\EnsurePasswordIsCurrent;
use App\Support\Api\ApiExceptionRenderer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identity and authentication: users, sign-in identifiers, password sessions,
 * API tokens and the current-user API (Phase 1C).
 */
final class IdentityAccessServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('account.active', EnsureAccountIsActive::class);
        $router->aliasMiddleware('account.locale', ApplyUserLocale::class);
        $router->aliasMiddleware('password.current', EnsurePasswordIsCurrent::class);
        $router->aliasMiddleware('ability', CheckForAnyAbility::class);

        $this->configureRateLimiting();

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(__DIR__.'/routes/api_v1.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CreateTestingAuthAccounts::class]);
        }
    }

    /**
     * Per-IP limits for sign-in. The 15-minute window is shared by both
     * channels; limits are generous because many mobile users share an IP.
     */
    private function configureRateLimiting(): void
    {
        $throttled = static fn (Request $request, array $headers): Response => (new ApiExceptionRenderer(false))->render(
            new AuthenticationFailed(LoginFailureReason::RateLimited, (int) ($headers['Retry-After'] ?? 60)),
            $request,
        ) ?? response()->noContent(429);

        RateLimiter::for('auth-session', fn (Request $request) => [
            Limit::perMinute(20)->by('session-burst:'.$request->ip())->response($throttled),
            Limit::perMinutes(15, 100)->by('sign-in:'.$request->ip())->response($throttled),
        ]);

        RateLimiter::for('auth-token', fn (Request $request) => [
            Limit::perMinute(10)->by('token-burst:'.$request->ip())->response($throttled),
            Limit::perMinutes(15, 100)->by('sign-in:'.$request->ip())->response($throttled),
        ]);
    }
}
