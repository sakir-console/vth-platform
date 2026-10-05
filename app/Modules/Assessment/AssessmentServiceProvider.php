<?php

namespace App\Modules\Assessment;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Class checks (Phase 5, D-200): assessments built by assigned teachers
 * from the question bank, taken in the app or on paper, with results,
 * printable papers and practice sheets, and the child's own attempts.
 * Registered after LearningServiceProvider: attempts reuse the Learning
 * profile lock and graders, and route patterns are copied when a route is
 * defined. It registers both Phase 5 limiters, keyed by the user id,
 * because Assessment reads use `analytics-reads` too and Assessment never
 * depends on Analytics (§7.1).
 */
final class AssessmentServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function boot(): void
    {
        RateLimiter::for('assessment-writes', fn (Request $request): Limit => Limit::perMinute((int) config('vth.assessment.writes_per_minute'))
            ->by('assessment-writes:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('analytics-reads', fn (Request $request): Limit => Limit::perMinute((int) config('vth.analytics.reads_per_minute'))
            ->by('analytics-reads:'.$request->user()?->getAuthIdentifier()));

        if ($this->app->routesAreCached()) {
            return;
        }

        // `institute`, `instructorAssignment`, `enrollment` and `classSubject` are
        // already global patterns of the earlier modules.
        foreach (['assessment', 'learningMisconception'] as $parameter) {
            Route::pattern($parameter, self::ULID);
        }

        Route::middleware('api')
            ->prefix('api/v1')
            ->name('api.v1.')
            ->group(__DIR__.'/routes/api_v1.php');
    }
}
