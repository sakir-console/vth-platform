<?php

use App\Modules\Analytics\Http\Controllers\AssessmentOversightController;
use App\Modules\Analytics\Http\Controllers\ClassInsightsController;
use App\Modules\Analytics\Http\Controllers\GuardianWeeklyController;
use App\Modules\Analytics\Http\Controllers\InstituteOverviewController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Analytics API v1 (Phase 5, routes T1, T2, O1, O2 and G1)
|--------------------------------------------------------------------------
|
| Read models computed on read. The teacher's class and child insights of
| one active assignment (T1, T2; browser sessions only, audited) and the
| Institute Admin's aggregated overview and class-check oversight (O1, O2)
| resolve the membership first, then the token ability, and share the
| `analytics-reads` limiter that AssessmentServiceProvider registers. The
| guardian's weekly summary (G1) goes through the verified link of
| `guardian.child` and is not feature-gated.
|
*/

Route::middleware(['auth:sanctum', 'account.active', 'account.locale', 'password.current'])->group(function (): void {
    Route::get('guardian/children/{student}/weekly-summary', [GuardianWeeklyController::class, 'show'])
        ->middleware(['ability:guardian:read', 'guardian.child', 'throttle:learning-reads'])
        ->name('guardian.children.weekly-summary.show');

    Route::prefix('institutes/{institute}')
        ->name('institutes.')
        ->middleware(['institute.member', 'ability:institute:read', 'throttle:analytics-reads'])
        ->group(function (): void {
            Route::get('my-classes/{instructorAssignment}/insights', [ClassInsightsController::class, 'show'])->name('my-classes.insights.show');
            Route::get('my-classes/{instructorAssignment}/insights/students/{enrollment}', [ClassInsightsController::class, 'student'])->name('my-classes.insights.students.show');
            Route::get('oversight/learning', [InstituteOverviewController::class, 'show'])->name('oversight.learning.show');
            Route::get('oversight/assessments', [AssessmentOversightController::class, 'index'])->name('oversight.assessments.index');
        });
});
