<?php

use App\Http\Middleware\LimitRequestBody;
use App\Modules\Content\Http\Controllers\AssignedContentController;
use App\Modules\Content\Http\Controllers\ContentController;
use App\Modules\Content\Http\Controllers\ContentLibraryController;
use App\Modules\Content\Http\Controllers\ContentVersionController;
use App\Modules\Content\Http\Controllers\CoverageController;
use App\Modules\Content\Http\Controllers\MediaAssetController;
use App\Modules\Content\Http\Controllers\MisconceptionCatalogueController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Content API v1 (Phase 3, routes 16–38)
|--------------------------------------------------------------------------
|
| Platform Studio routes for content staff (16–31): Form Requests check the
| explicit platform permission and every writer re-checks it inside its
| transaction. The read-only institute library (32–38) resolves the user's
| own membership of the institute in the path; the academics permission
| is checked before the content permission, and records outside the
| caller's scope answer 404. Media are streamed only after authorization.
|
*/

Route::middleware(['auth:sanctum', 'account.active', 'account.locale', 'password.current'])->group(function (): void {
    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::middleware('ability:platform:read')->group(function (): void {
            Route::get('curricula/{curriculum}/coverage', [CoverageController::class, 'show'])->name('curricula.coverage');
            Route::get('contents', [ContentController::class, 'index'])->name('contents.index');
            Route::get('content-versions/{contentVersion}', [ContentVersionController::class, 'show'])->name('content-versions.show');
            Route::get('content-versions/{contentVersion}/events', [ContentVersionController::class, 'events'])->name('content-versions.events.index');
            Route::get('content-versions/{contentVersion}/preview', [ContentVersionController::class, 'preview'])->name('content-versions.preview');
            Route::get('media', [MediaAssetController::class, 'index'])->name('media.index');
            // Phase 5 (C1): the misconception catalogue with usage counts; no learner data.
            Route::get('misconceptions', [MisconceptionCatalogueController::class, 'index'])->name('misconceptions.index');
            Route::get('media/{mediaAsset}/file', [MediaAssetController::class, 'file'])
                ->middleware('throttle:content-media-streams')
                ->name('media.file');
        });

        Route::middleware('ability:platform:write')->group(function (): void {
            Route::post('contents', [ContentController::class, 'store'])->name('contents.store');
            Route::post('contents/{content}/versions', [ContentController::class, 'storeVersion'])->name('contents.versions.store');

            Route::put('content-versions/{contentVersion}/document', [ContentVersionController::class, 'document'])
                ->middleware(['throttle:content-documents', LimitRequestBody::class.':vth.content.max_document_bytes'])
                ->name('content-versions.document');

            Route::middleware('throttle:content-transitions')->group(function (): void {
                Route::post('content-versions/{contentVersion}/submit', [ContentVersionController::class, 'submit'])->name('content-versions.submit');
                Route::post('content-versions/{contentVersion}/request-changes', [ContentVersionController::class, 'requestChanges'])->name('content-versions.request-changes');
                Route::post('content-versions/{contentVersion}/publish', [ContentVersionController::class, 'publish'])->name('content-versions.publish');
                Route::post('content-versions/{contentVersion}/withdraw', [ContentVersionController::class, 'withdraw'])->name('content-versions.withdraw');
                Route::post('content-versions/{contentVersion}/discard', [ContentVersionController::class, 'discard'])->name('content-versions.discard');
            });

            Route::post('media', [MediaAssetController::class, 'store'])
                ->middleware('throttle:content-media-uploads')
                ->name('media.store');
        });
    });

    Route::prefix('institutes/{institute}')
        ->name('institutes.')
        ->middleware(['institute.member', 'ability:institute:read'])
        ->group(function (): void {
            Route::get('content-library', [ContentLibraryController::class, 'index'])->name('content-library.index');
            Route::get('content-library/class-subjects/{classSubject}', [ContentLibraryController::class, 'subject'])->name('content-library.subjects.show');
            Route::get('content-library/class-subjects/{classSubject}/lessons/{content}', [ContentLibraryController::class, 'lesson'])->name('content-library.lessons.show');
            Route::get('content-library/class-subjects/{classSubject}/lessons/{content}/media/{mediaAsset}', [ContentLibraryController::class, 'media'])
                ->middleware('throttle:content-media-streams')
                ->name('content-library.lessons.media');

            Route::get('my-classes/{instructorAssignment}/curriculum', [AssignedContentController::class, 'curriculum'])->name('my-classes.curriculum.show');
            Route::get('my-classes/{instructorAssignment}/lessons/{content}', [AssignedContentController::class, 'lesson'])->name('my-classes.lessons.show');
            Route::get('my-classes/{instructorAssignment}/lessons/{content}/media/{mediaAsset}', [AssignedContentController::class, 'media'])
                ->middleware('throttle:content-media-streams')
                ->name('my-classes.lessons.media');
        });
});
