<?php

namespace App\Modules\Institute;

use App\Modules\IdentityAccess\Access\AccountAccess;
use App\Modules\Institute\Access\ApplicantContributor;
use App\Modules\Institute\Access\InstituteMembershipContributor;
use App\Modules\Institute\Console\CleanInstituteDocuments;
use App\Modules\Institute\Http\Middleware\ResolveInstituteMembership;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Policies\InstituteApplicationPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Institutes, memberships and institute registration applications
 * (Phase 1D-A).
 */
final class InstituteServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function register(): void
    {
        $this->app->tag([InstituteMembershipContributor::class, ApplicantContributor::class], AccountAccess::TAG);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('institute.member', ResolveInstituteMembership::class);

        Gate::policy(InstituteApplication::class, InstituteApplicationPolicy::class);

        $this->configureRateLimiting();

        if (! $this->app->routesAreCached()) {
            foreach (['application', 'document', 'institute'] as $parameter) {
                Route::pattern($parameter, self::ULID);
            }

            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(__DIR__.'/routes/api_v1.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CleanInstituteDocuments::class]);
        }
    }

    private function configureRateLimiting(): void
    {
        $user = static fn (Request $request): string => (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

        RateLimiter::for('institute-registration', fn (Request $request) => Limit::perHour((int) config('vth.institutes.registrations_per_hour'))
            ->by('institute-registration:'.$request->ip()));

        RateLimiter::for('institute-application-drafts', fn (Request $request) => Limit::perHour(10)->by('institute-drafts:'.$user($request)));

        RateLimiter::for('institute-application-uploads', fn (Request $request) => Limit::perHour(30)->by('institute-uploads:'.$user($request)));
    }
}
