<?php

namespace App\Modules\Analytics;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Read models of learning and class checks (Phase 5, D-200): the teacher's
 * class and child insights, the Institute Admin's learning overview and
 * class-check oversight, and the guardian's weekly summary. Computed on
 * read (D-218); it writes nothing except audit rows. Registered after
 * AssessmentServiceProvider, which registers the `analytics-reads` limiter
 * and the route patterns these routes use.
 */
final class AnalyticsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('api')
            ->prefix('api/v1')
            ->name('api.v1.')
            ->group(__DIR__.'/routes/api_v1.php');
    }
}
