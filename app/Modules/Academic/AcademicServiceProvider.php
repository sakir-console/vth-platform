<?php

namespace App\Modules\Academic;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Academic sessions, classes, sections and subjects, student enrollments and
 * instructor assignments (Phase 2). Institute context, permissions and
 * features come from the Institute module; curriculum content is out of
 * scope.
 */
final class AcademicServiceProvider extends ServiceProvider
{
    private const ULID = '[0-7][0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{25}';

    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        foreach (['academicSession', 'sessionClass', 'classSection', 'classSubject', 'enrollment', 'instructorAssignment'] as $parameter) {
            Route::pattern($parameter, self::ULID);
        }

        Route::middleware('api')
            ->prefix('api/v1')
            ->name('api.v1.')
            ->group(__DIR__.'/routes/api_v1.php');
    }
}
