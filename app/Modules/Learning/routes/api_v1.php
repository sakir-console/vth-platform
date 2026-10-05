<?php

use App\Modules\Learning\Http\Controllers\GuardianChildLearningController;
use App\Modules\Learning\Http\Controllers\LearnerMediaController;
use App\Modules\Learning\Http\Controllers\LearnerRewardsController;
use App\Modules\Learning\Http\Controllers\LearnerSubjectController;
use App\Modules\Learning\Http\Controllers\LearningHomeController;
use App\Modules\Learning\Http\Controllers\LearningProgressController;
use App\Modules\Learning\Http\Controllers\LearningRunController;
use App\Modules\Learning\Http\Controllers\PracticeController;
use App\Modules\Learning\Http\Controllers\RemediationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Learning API v1 (Phase 4, routes L1–L16)
|--------------------------------------------------------------------------
|
| The signed-in student's own learning at the institute in the path
| (L1–L14, L16): the membership is resolved first, then the token ability;
| every Form Request checks `institute.learning.use` (403, or 403
| institute.feature_disabled while `learning` is paused) and every record
| outside the student's current enrolment answers 404. Writes are capped
| per minute and per day, reads per minute, both by user. The guardian's
| card (L15) goes through the verified link of `guardian.child` and is not
| feature-gated. Learner media (L10) are streamed only from the run's
| pinned content version, after authorization.
|
*/

Route::middleware(['auth:sanctum', 'account.active', 'account.locale', 'password.current'])->group(function (): void {
    Route::get('guardian/children/{student}/learning', [GuardianChildLearningController::class, 'show'])
        ->middleware(['ability:guardian:read', 'guardian.child', 'throttle:learning-reads'])
        ->name('guardian.children.learning.show');

    Route::prefix('institutes/{institute}/learning')
        ->name('institutes.learning.')
        ->middleware('institute.member')
        ->group(function (): void {
            Route::middleware('ability:institute:read')->group(function (): void {
                Route::middleware('throttle:learning-reads')->group(function (): void {
                    Route::get('', [LearningHomeController::class, 'show'])->name('show');
                    Route::get('class-subjects/{classSubject}', [LearnerSubjectController::class, 'show'])->name('subjects.show');
                    Route::get('progress', [LearningProgressController::class, 'show'])->name('progress.show');
                    Route::get('runs/{learningRun}', [LearningRunController::class, 'show'])->name('runs.show');
                    Route::get('remediations/{learningRemediation}', [RemediationController::class, 'show'])->name('remediations.show');
                    Route::get('rewards', [LearnerRewardsController::class, 'show'])->name('rewards.show');
                });

                Route::get('runs/{learningRun}/media/{mediaAsset}', [LearnerMediaController::class, 'show'])
                    ->middleware('throttle:content-media-streams')
                    ->name('runs.media');
            });

            Route::middleware(['ability:institute:write', 'throttle:learning-writes'])->group(function (): void {
                Route::post('class-subjects/{classSubject}/lessons/{content}/runs', [LearningRunController::class, 'startLesson'])->name('lessons.runs.store');
                Route::post('class-subjects/{classSubject}/reviews', [LearningRunController::class, 'startReview'])->name('reviews.store');
                Route::post('runs/{learningRun}/confusions', [LearningRunController::class, 'confusion'])->name('runs.confusions.store');
                Route::post('runs/{learningRun}/checks', [LearningRunController::class, 'check'])->name('runs.checks.store');
                Route::post('runs/{learningRun}/answers', [LearningRunController::class, 'answer'])->name('runs.answers.store');
                Route::post('class-subjects/{classSubject}/remediations', [RemediationController::class, 'store'])->name('remediations.store');
                Route::post('remediations/{learningRemediation}/runs', [RemediationController::class, 'startStep'])->name('remediations.runs.store');
                Route::post('remediations/{learningRemediation}/leave', [RemediationController::class, 'leave'])->name('remediations.leave');
                // Phase 5 (P1, D-206): targeted practice of one recurring misconception.
                Route::post('class-subjects/{classSubject}/practice-runs', [PracticeController::class, 'store'])->name('practice-runs.store');
            });
        });
});
