<?php

use App\Modules\Institute\Http\Controllers\AdminApplicationController;
use App\Modules\Institute\Http\Controllers\AdminInstituteController;
use App\Modules\Institute\Http\Controllers\ApplicantApplicationController;
use App\Modules\Institute\Http\Controllers\ApplicantDocumentController;
use App\Modules\Institute\Http\Controllers\ApplicantRegistrationController;
use App\Modules\Institute\Http\Controllers\InstituteController;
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
        });

        Route::post('setup/complete', [InstituteController::class, 'completeSetup'])->middleware('ability:institute:write')->name('setup.complete');
    });
});
