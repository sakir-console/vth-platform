<?php

namespace App\Modules\Learning;

use App\Modules\Learning\Console\EraseDepartedLearners;
use App\Modules\Learning\Console\TestingLearningHistory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The student's own learning (Phase 4): lesson runs played as slide decks,
 * check rounds with mini-games, mastery, next-day refreshers, the
 * foundation walk, stars, badges and streaks, and the guardian's summary
 * card. Registered after ContentServiceProvider: learner delivery reuses
 * the Content presenters, and route patterns are copied when a route is
 * defined. Both limiters are keyed by the user id (§8.1).
 */
final class LearningServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function boot(): void
    {
        RateLimiter::for('learning-writes', fn (Request $request): array => [
            Limit::perMinute((int) config('vth.learning.writes_per_minute'))
                ->by('learning-writes:'.$request->user()?->getAuthIdentifier()),
            Limit::perDay((int) config('vth.learning.writes_per_day'))
                ->by('learning-writes-day:'.$request->user()?->getAuthIdentifier()),
        ]);
        RateLimiter::for('learning-reads', fn (Request $request): Limit => Limit::perMinute((int) config('vth.learning.reads_per_minute'))
            ->by('learning-reads:'.$request->user()?->getAuthIdentifier()));

        if ($this->app->runningInConsole()) {
            // D-230: the guarded browser-test history command (refuses outside testing).
            // O-12: the scheduled learner-history erasure (routes/console.php).
            $this->commands([TestingLearningHistory::class, EraseDepartedLearners::class]);
        }

        if ($this->app->routesAreCached()) {
            return;
        }

        // `institute`, `student`, `classSubject`, `content` and `mediaAsset` are
        // already global patterns of the earlier modules.
        foreach (['learningRun', 'learningRemediation'] as $parameter) {
            Route::pattern($parameter, self::ULID);
        }

        Route::middleware('api')
            ->prefix('api/v1')
            ->name('api.v1.')
            ->group(__DIR__.'/routes/api_v1.php');
    }
}
