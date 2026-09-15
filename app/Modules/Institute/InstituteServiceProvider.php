<?php

namespace App\Modules\Institute;

use App\Modules\IdentityAccess\Access\AccountAccess;
use App\Modules\Institute\Access\ApplicantContributor;
use App\Modules\Institute\Access\GuardianContributor;
use App\Modules\Institute\Access\InstituteMembershipContributor;
use App\Modules\Institute\Access\InstructorApplicantContributor;
use App\Modules\Institute\Console\CleanInstituteDocuments;
use App\Modules\Institute\Http\Middleware\ResolveGuardianChild;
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
 * (Phase 1D-A); instructor applications, instructor accounts and the
 * instructor workspace (Phase 1D-B).
 */
final class InstituteServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function register(): void
    {
        $this->app->tag([InstituteMembershipContributor::class, ApplicantContributor::class, InstructorApplicantContributor::class, GuardianContributor::class], AccountAccess::TAG);
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('institute.member', ResolveInstituteMembership::class);
        $router->aliasMiddleware('guardian.child', ResolveGuardianChild::class);

        Gate::policy(InstituteApplication::class, InstituteApplicationPolicy::class);

        $this->configureRateLimiting();

        if (! $this->app->routesAreCached()) {
            foreach (['application', 'document', 'institute', 'membership', 'link', 'student'] as $parameter) {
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

        RateLimiter::for('institute-directory', fn (Request $request) => Limit::perMinute(60)->by('institute-directory:'.$request->ip()));

        RateLimiter::for('instructor-registration', fn (Request $request) => Limit::perHour((int) config('vth.instructors.registrations_per_hour'))
            ->by('instructor-registration:'.$request->ip()));

        RateLimiter::for('instructor-applications', fn (Request $request) => Limit::perHour(10)->by('instructor-applications:'.$user($request)));

        RateLimiter::for('instructor-accounts', fn (Request $request) => Limit::perHour(20)->by('instructor-accounts:'.$user($request)));

        RateLimiter::for('instructor-credentials', fn (Request $request) => Limit::perHour(10)->by('instructor-credentials:'.$user($request)));

        RateLimiter::for('guardian-registration', fn (Request $request) => Limit::perHour((int) config('vth.guardians.registrations_per_hour'))
            ->by('guardian-registration:'.$request->ip()));

        RateLimiter::for('guardian-applications', fn (Request $request) => Limit::perHour(10)->by('guardian-applications:'.$user($request)));

        RateLimiter::for('guardian-link-requests', fn (Request $request) => Limit::perHour(10)->by('guardian-link-requests:'.$user($request)));

        RateLimiter::for('guardian-credentials', fn (Request $request) => Limit::perHour(10)->by('guardian-credentials:'.$user($request)));

        RateLimiter::for('student-accounts', fn (Request $request) => Limit::perHour(30)->by('student-accounts:'.$user($request)));
    }
}
