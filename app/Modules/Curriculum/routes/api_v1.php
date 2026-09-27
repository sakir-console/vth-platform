<?php

use App\Http\Middleware\LimitRequestBody;
use App\Modules\Curriculum\Http\Controllers\CurriculumController;
use App\Modules\Curriculum\Http\Controllers\CurriculumVersionController;
use App\Modules\Curriculum\Http\Controllers\LearningConceptController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Curriculum API v1 (Phase 3, routes 4–15)
|--------------------------------------------------------------------------
|
| Platform Studio routes for content staff. Form Requests check the
| explicit platform permission; every writer re-checks it inside its
| transaction (PlatformAuthority). Reads need platform:read, writes
| platform:write. Records that do not exist answer 404.
|
*/

Route::middleware(['auth:sanctum', 'account.active', 'account.locale', 'password.current'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::middleware('ability:platform:read')->group(function (): void {
            Route::get('curricula', [CurriculumController::class, 'index'])->name('curricula.index');
            Route::get('curricula/{curriculum}', [CurriculumController::class, 'show'])->name('curricula.show');
            Route::get('curriculum-versions/{curriculumVersion}', [CurriculumVersionController::class, 'show'])->name('curriculum-versions.show');
            Route::get('curriculum-versions/{curriculumVersion}/events', [CurriculumVersionController::class, 'events'])->name('curriculum-versions.events.index');
            Route::get('learning-concepts', [LearningConceptController::class, 'index'])->name('learning-concepts.index');
        });

        Route::middleware('ability:platform:write')->group(function (): void {
            Route::post('curricula', [CurriculumController::class, 'store'])->name('curricula.store');
            Route::post('curricula/{curriculum}/versions', [CurriculumVersionController::class, 'store'])->name('curricula.versions.store');

            Route::put('curriculum-versions/{curriculumVersion}/document', [CurriculumVersionController::class, 'document'])
                ->middleware(['throttle:content-documents', LimitRequestBody::class.':vth.curriculum.max_document_bytes'])
                ->name('curriculum-versions.document');

            Route::middleware('throttle:content-transitions')->group(function (): void {
                Route::post('curriculum-versions/{curriculumVersion}/submit', [CurriculumVersionController::class, 'submit'])->name('curriculum-versions.submit');
                Route::post('curriculum-versions/{curriculumVersion}/request-changes', [CurriculumVersionController::class, 'requestChanges'])->name('curriculum-versions.request-changes');
                Route::post('curriculum-versions/{curriculumVersion}/publish', [CurriculumVersionController::class, 'publish'])->name('curriculum-versions.publish');
                Route::post('curriculum-versions/{curriculumVersion}/discard', [CurriculumVersionController::class, 'discard'])->name('curriculum-versions.discard');
            });
        });
    });
