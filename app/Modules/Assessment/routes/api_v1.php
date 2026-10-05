<?php

use App\Modules\Assessment\Http\Controllers\AssessmentResultsController;
use App\Modules\Assessment\Http\Controllers\PaperSheetController;
use App\Modules\Assessment\Http\Controllers\PracticeSheetController;
use App\Modules\Assessment\Http\Controllers\QuestionBankController;
use App\Modules\Assessment\Http\Controllers\StudentAssessmentController;
use App\Modules\Assessment\Http\Controllers\TeacherAssessmentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Assessment API v1 (Phase 5, routes T3–T16 and S1–S5)
|--------------------------------------------------------------------------
|
| The teacher's practice sheet, question bank and class checks of one
| active assignment (T3–T16) and the child's own class checks of the
| current section (S1–S5). The membership is resolved first, then the
| token ability; every Form Request checks the permission (403, or 403
| institute.feature_disabled while `assessments` or `class_insights` is
| paused) and every record outside the caller's scope answers 404. Teacher
| reads share the `analytics-reads` limiter, teacher writes use
| `assessment-writes`; the child's reads and writes use the Phase 4
| learner limiters. Every limiter is keyed by the user.
|
*/

Route::middleware(['auth:sanctum', 'account.active', 'account.locale', 'password.current'])->group(function (): void {
    Route::prefix('institutes/{institute}')
        ->name('institutes.')
        ->middleware('institute.member')
        ->group(function (): void {
            Route::prefix('my-classes/{instructorAssignment}')->name('my-classes.')->group(function (): void {
                Route::middleware(['ability:institute:read', 'throttle:analytics-reads'])->group(function (): void {
                    Route::get('misconceptions/{learningMisconception}/practice-sheet', [PracticeSheetController::class, 'show'])->name('practice-sheets.show');
                    Route::get('question-bank', [QuestionBankController::class, 'index'])->name('question-bank.index');
                    Route::get('assessments', [TeacherAssessmentController::class, 'index'])->name('assessments.index');
                    Route::get('assessments/{assessment}', [TeacherAssessmentController::class, 'show'])->name('assessments.show');
                    Route::get('assessments/{assessment}/results', [AssessmentResultsController::class, 'show'])->name('assessments.results.show');
                    Route::get('assessments/{assessment}/paper-sheets', [PaperSheetController::class, 'index'])->name('assessments.paper-sheets.index');
                    Route::get('assessments/{assessment}/paper-sheets/{enrollment}', [PaperSheetController::class, 'show'])->name('assessments.paper-sheets.show');
                    Route::get('assessments/{assessment}/print', [TeacherAssessmentController::class, 'print'])->name('assessments.print');
                });

                Route::middleware(['ability:institute:write', 'throttle:assessment-writes'])->group(function (): void {
                    Route::post('assessments', [TeacherAssessmentController::class, 'store'])->name('assessments.store');
                    Route::put('assessments/{assessment}', [TeacherAssessmentController::class, 'update'])->name('assessments.update');
                    Route::post('assessments/{assessment}/publish', [TeacherAssessmentController::class, 'publish'])->name('assessments.publish');
                    Route::post('assessments/{assessment}/close', [TeacherAssessmentController::class, 'close'])->name('assessments.close');
                    Route::post('assessments/{assessment}/cancel', [TeacherAssessmentController::class, 'cancel'])->name('assessments.cancel');
                    Route::put('assessments/{assessment}/paper-sheets/{enrollment}', [PaperSheetController::class, 'update'])->name('assessments.paper-sheets.update');
                });
            });

            Route::prefix('my-assessments')->name('my-assessments.')->group(function (): void {
                Route::middleware(['ability:institute:read', 'throttle:learning-reads'])->group(function (): void {
                    Route::get('', [StudentAssessmentController::class, 'index'])->name('index');
                    Route::get('{assessment}', [StudentAssessmentController::class, 'show'])->name('show');
                });

                Route::middleware(['ability:institute:write', 'throttle:learning-writes'])->group(function (): void {
                    Route::post('{assessment}/attempt', [StudentAssessmentController::class, 'start'])->name('attempt.store');
                    Route::post('{assessment}/attempt/answers', [StudentAssessmentController::class, 'answer'])->name('attempt.answers.store');
                    Route::post('{assessment}/attempt/submit', [StudentAssessmentController::class, 'submit'])->name('attempt.submit');
                });
            });
        });
});
