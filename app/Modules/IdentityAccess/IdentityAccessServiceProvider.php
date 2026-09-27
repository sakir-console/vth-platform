<?php

namespace App\Modules\IdentityAccess;

use App\Modules\IdentityAccess\Access\AccountAccess;
use App\Modules\IdentityAccess\Access\AccountRoleAccess;
use App\Modules\IdentityAccess\Access\AccountRoleContributor;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAccess;
use App\Modules\IdentityAccess\Access\PlatformAccessContributor;
use App\Modules\IdentityAccess\Auth\AuthenticationFailed;
use App\Modules\IdentityAccess\Console\BootstrapGlobalAdmin;
use App\Modules\IdentityAccess\Console\CreateTestingAuthAccounts;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Enums\LoginFailureReason;
use App\Modules\IdentityAccess\Http\Middleware\ApplyUserLocale;
use App\Modules\IdentityAccess\Http\Middleware\EnsureAccountIsActive;
use App\Modules\IdentityAccess\Http\Middleware\EnsurePasswordIsCurrent;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiExceptionRenderer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identity and authentication: users, sign-in identifiers, password sessions,
 * API tokens and the current-user API (Phase 1C); platform roles, permission
 * catalog and account access description (Phase 1D-A); content-staff
 * accounts (Phase 3).
 */
final class IdentityAccessServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function register(): void
    {
        $this->app->tag([PlatformAccessContributor::class], AccountAccess::TAG);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('account.active', EnsureAccountIsActive::class);
        $router->aliasMiddleware('account.locale', ApplyUserLocale::class);
        $router->aliasMiddleware('password.current', EnsurePasswordIsCurrent::class);
        $router->aliasMiddleware('ability', CheckForAnyAbility::class);

        // Tagged in boot so account roles follow platform and institute contexts in /me.
        $this->app->tag([AccountRoleContributor::class], AccountAccess::TAG);

        $this->definePlatformGates();
        $this->defineAccountGates();
        $this->configureRateLimiting();

        if (! $this->app->routesAreCached()) {
            // Global patterns are copied into a route when it is defined, so they come first.
            Route::pattern('staffUser', self::ULID);

            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(__DIR__.'/routes/api_v1.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CreateTestingAuthAccounts::class, BootstrapGlobalAdmin::class]);
        }
    }

    /**
     * One gate per platform permission, named by its key. There is no
     * Gate::before bypass.
     */
    private function definePlatformGates(): void
    {
        foreach (PermissionKey::cases() as $permission) {
            if ($permission->scope() === AccessScope::Platform) {
                Gate::define($permission->value, fn (User $user): bool => $this->app->make(PlatformAccess::class)->has($user, $permission));
            }
        }
    }

    /**
     * One gate per account-scoped permission (Guardian). A gate proves the role
     * only; child access additionally needs a verified guardian link.
     */
    private function defineAccountGates(): void
    {
        foreach (PermissionKey::cases() as $permission) {
            if ($permission->scope() === AccessScope::Account) {
                Gate::define($permission->value, fn (User $user): bool => $this->app->make(AccountRoleAccess::class)->has($user, $permission));
            }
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

        // Content-staff account creation (Phase 3), per Global Admin.
        RateLimiter::for('content-staff-accounts', fn (Request $request) => Limit::perHour((int) config('vth.content_staff.accounts_per_hour'))
            ->by('content-staff-accounts:'.$request->user()?->getAuthIdentifier()));
    }
}
