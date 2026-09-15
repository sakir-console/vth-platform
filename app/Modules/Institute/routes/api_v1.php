<?php

use App\Modules\Institute\Http\Controllers\AdminApplicationController;
use App\Modules\Institute\Http\Controllers\AdminInstituteController;
use App\Modules\Institute\Http\Controllers\ApplicantApplicationController;
use App\Modules\Institute\Http\Controllers\ApplicantDocumentController;
use App\Modules\Institute\Http\Controllers\ApplicantRegistrationController;
use App\Modules\Institute\Http\Controllers\InstituteController;
use App\Modules\Institute\Http\Controllers\InstituteDirectoryController;
use App\Modules\Institute\Http\Controllers\InstituteInstructorAccountController;
use App\Modules\Institute\Http\Controllers\InstituteInstructorApplicationController;
use App\Modules\Institute\Http\Controllers\InstructorApplicationController;
use App\Modules\Institute\Http\Controllers\InstructorRegistrationController;
use App\Modules\Institute\Http\Controllers\InstructorWorkspaceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Institute API v1
|--------------------------------------------------------------------------
|
| Loaded under /api/v1 with the "api" middleware group and the "api.v1."
| name prefix. Every authenticated route re-checks the account status and a
| required password change, needs a token ability for bearer tokens
| (sessions are not ability-restricted) and authorises the user's own
| records or explicit permissions in Laravel.
|
*/

Route::post('institute-applications/registrations', [ApplicantRegistrationController::class, 'store'])
    ->middleware('throttle:institute-registration')
    ->name('institute-applications.registrations.store');

// Instructor applicants (Phase 1D-B): public institute search and new-visitor registration.
Route::get('institute-directory', [InstituteDirectoryController::class, 'index'])
    ->middleware('throttle:institute-directory')
    ->name('institute-directory.index');

Route::post('instructor-applications/registrations', [InstructorRegistrationController::class, 'store'])
    ->middleware('throttle:instructor-registration')
    ->name('instructor-applications.registrations.store');

Route::middleware(['auth:sanctum', 'account.active', 'account.locale', 'password.current'])->group(function (): void {
    // Applicant: own applications only.
    Route::middleware('ability:institute-applications:read')->group(function (): void {
        Route::get('institute-applications', [ApplicantApplicationController::class, 'index'])->name('institute-applications.index');
        Route::get('institute-applications/{application}', [ApplicantApplicationController::class, 'show'])->name('institute-applications.show');
        Route::get('institute-applications/{application}/documents', [ApplicantDocumentController::class, 'index'])->name('institute-applications.documents.index');
        Route::get('institute-applications/{application}/documents/{document}/download', [ApplicantDocumentController::class, 'download'])->name('institute-applications.documents.download');
    });

    Route::middleware('ability:institute-applications:write')->group(function (): void {
        Route::post('institute-applications', [ApplicantApplicationController::class, 'store'])->middleware('throttle:institute-application-drafts')->name('institute-applications.store');
        Route::patch('institute-applications/{application}', [ApplicantApplicationController::class, 'update'])->name('institute-applications.update');
        Route::post('institute-applications/{application}/submit', [ApplicantApplicationController::class, 'submit'])->name('institute-applications.submit');
        Route::post('institute-applications/{application}/withdraw', [ApplicantApplicationController::class, 'withdraw'])->name('institute-applications.withdraw');
        Route::post('institute-applications/{application}/documents', [ApplicantDocumentController::class, 'store'])->middleware('throttle:institute-application-uploads')->name('institute-applications.documents.store');
        Route::delete('institute-applications/{application}/documents/{document}', [ApplicantDocumentController::class, 'destroy'])->name('institute-applications.documents.destroy');
    });

    // Instructor applicant: own applications only; applying grants no institute access.
    Route::middleware('ability:instructor-applications:read')->group(function (): void {
        Route::get('instructor-applications', [InstructorApplicationController::class, 'index'])->name('instructor-applications.index');
        Route::get('instructor-applications/{application}', [InstructorApplicationController::class, 'show'])->name('instructor-applications.show');
    });

    Route::middleware('ability:instructor-applications:write')->group(function (): void {
        Route::post('instructor-applications', [InstructorApplicationController::class, 'store'])->middleware('throttle:instructor-applications')->name('instructor-applications.store');
        Route::post('instructor-applications/{application}/resubmit', [InstructorApplicationController::class, 'resubmit'])->name('instructor-applications.resubmit');
        Route::post('instructor-applications/{application}/withdraw', [InstructorApplicationController::class, 'withdraw'])->name('instructor-applications.withdraw');
    });

    // Global Admin: explicit platform permissions.
    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::middleware('ability:platform:read')->group(function (): void {
            Route::get('institute-applications', [AdminApplicationController::class, 'index'])->name('institute-applications.index');
            Route::get('institute-applications/{application}', [AdminApplicationController::class, 'show'])->name('institute-applications.show');
            Route::get('institute-applications/{application}/documents/{document}/download', [AdminApplicationController::class, 'downloadDocument'])->name('institute-applications.documents.download');
            Route::get('institutes', [AdminInstituteController::class, 'index'])->name('institutes.index');
            Route::get('institutes/{institute}', [AdminInstituteController::class, 'show'])->name('institutes.show');
        });

        Route::middleware('ability:platform:write')->group(function (): void {
            Route::post('institute-applications/{application}/request-information', [AdminApplicationController::class, 'requestInformation'])->name('institute-applications.request-information');
            Route::post('institute-applications/{application}/approve', [AdminApplicationController::class, 'approve'])->name('institute-applications.approve');
            Route::post('institute-applications/{application}/reject', [AdminApplicationController::class, 'reject'])->name('institute-applications.reject');
        });
    });

    // Institute Admin: the institute in the path, resolved from the user's own active membership.
    Route::prefix('institutes/{institute}')->name('institutes.')->middleware('institute.member')->group(function (): void {
        Route::middleware('ability:institute:read')->group(function (): void {
            Route::get('/', [InstituteController::class, 'show'])->name('show');
            Route::get('memberships', [InstituteController::class, 'memberships'])->name('memberships.index');
            Route::get('application', [InstituteController::class, 'application'])->name('application.show');
            Route::get('instructor-applications', [InstituteInstructorApplicationController::class, 'index'])->name('instructor-applications.index');
            Route::get('instructor-applications/{application}', [InstituteInstructorApplicationController::class, 'show'])->name('instructor-applications.show');
            Route::get('instructor-workspace', [InstructorWorkspaceController::class, 'show'])->name('instructor-workspace.show');
        });

        Route::middleware('ability:institute:write')->group(function (): void {
            Route::post('setup/complete', [InstituteController::class, 'completeSetup'])->name('setup.complete');
            Route::post('instructor-applications/{application}/request-information', [InstituteInstructorApplicationController::class, 'requestInformation'])->name('instructor-applications.request-information');
            Route::post('instructor-applications/{application}/approve', [InstituteInstructorApplicationController::class, 'approve'])->name('instructor-applications.approve');
            Route::post('instructor-applications/{application}/reject', [InstituteInstructorApplicationController::class, 'reject'])->name('instructor-applications.reject');
            Route::post('instructors', [InstituteInstructorAccountController::class, 'store'])->middleware('throttle:instructor-accounts')->name('instructors.store');
            Route::post('memberships/{membership}/temporary-password', [InstituteInstructorAccountController::class, 'reissue'])->middleware('throttle:instructor-credentials')->name('memberships.temporary-password');
        });
    });
});
