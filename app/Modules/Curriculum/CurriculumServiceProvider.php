<?php

namespace App\Modules\Curriculum;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Curricula of catalog offerings, their versioned textbook editions
 * (chapters, topics, exercises, concepts and the prerequisite graph) and
 * their four-eyes review (Phase 3). Platform data, written only by content
 * staff. Curriculum never depends on Content: the only extension point is
 * the tagged Contracts\ReportsCurriculumUsage.
 */
final class CurriculumServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function boot(): void
    {
        // Shared by the curriculum and content Studio routes, per user.
        RateLimiter::for('content-documents', fn (Request $request) => Limit::perMinute((int) config('vth.studio.documents_per_minute'))
            ->by('content-documents:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('content-transitions', fn (Request $request) => Limit::perMinute((int) config('vth.studio.transitions_per_minute'))
            ->by('content-transitions:'.$request->user()?->getAuthIdentifier()));

        if ($this->app->routesAreCached()) {
            return;
        }

        // Global patterns are copied into a route when it is defined, so they come first.
        foreach (['curriculum', 'curriculumVersion'] as $parameter) {
            Route::pattern($parameter, self::ULID);
        }

        Route::middleware('api')
            ->prefix('api/v1')
            ->name('api.v1.')
            ->group(__DIR__.'/routes/api_v1.php');
    }
}
