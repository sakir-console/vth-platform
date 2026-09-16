<?php

use App\Modules\Academic\Http\Controllers\AcademicCatalogController;
use App\Modules\Academic\Http\Controllers\AcademicSessionController;
use App\Modules\Academic\Http\Controllers\ClassSectionController;
use App\Modules\Academic\Http\Controllers\ClassSubjectController;
use App\Modules\Academic\Http\Controllers\EnrollmentController;
use App\Modules\Academic\Http\Controllers\InstructorAssignmentController;
use App\Modules\Academic\Http\Controllers\MyClassesController;
use App\Modules\Academic\Http\Controllers\SessionClassController;
use App\Modules\Academic\Http\Controllers\StudentAcademicController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Academic API v1 (Phase 2)
|--------------------------------------------------------------------------
|
| Same guarantees as the Institute API: the account status and a required
| password change are re-checked, bearer tokens need the ability, and every
| institute route resolves the user's own membership of the institute in the
| path. Records of other institutes answer 404.
|
*/

Route::middleware(['auth:sanctum', 'account.active', 'account.locale', 'password.current'])->group(function (): void {
    // A guardian's verified child: the link decides the institute and the child.
    Route::get('guardian/children/{student}/academic', [StudentAcademicController::class, 'child'])
        ->middleware(['ability:guardian:read', 'guardian.child'])
        ->name('guardian.children.academic.show');

    Route::prefix('admin')->name('admin.')->middleware('ability:platform:read')->group(function (): void {
        Route::get('academic-catalog', [AcademicCatalogController::class, 'platform'])->name('academic-catalog.show');
    });

    Route::prefix('institutes/{institute}')->name('institutes.')->middleware('institute.member')->group(function (): void {
        Route::middleware('ability:institute:read')->group(function (): void {
            Route::get('academic-catalog', [AcademicCatalogController::class, 'institute'])->name('academic-catalog.show');
            Route::get('academic-sessions', [AcademicSessionController::class, 'index'])->name('academic-sessions.index');
            Route::get('academic-sessions/{academicSession}', [AcademicSessionController::class, 'show'])->name('academic-sessions.show');
            Route::get('session-classes/{sessionClass}', [SessionClassController::class, 'show'])->name('session-classes.show');
            Route::get('class-sections/{classSection}', [ClassSectionController::class, 'show'])->name('class-sections.show');
            Route::get('class-sections/{classSection}/enrollments', [EnrollmentController::class, 'section'])->name('class-sections.enrollments.index');
            Route::get('academic-sessions/{academicSession}/unenrolled-students', [EnrollmentController::class, 'unenrolled'])->name('academic-sessions.unenrolled-students.index');
            Route::get('enrollments/{enrollment}', [EnrollmentController::class, 'show'])->name('enrollments.show');
            Route::get('enrollments/{enrollment}/events', [EnrollmentController::class, 'events'])->name('enrollments.events.index');
            Route::get('academic-sessions/{academicSession}/instructor-assignments', [InstructorAssignmentController::class, 'index'])->name('instructor-assignments.index');
            Route::get('academic-sessions/{academicSession}/assignable-instructors', [InstructorAssignmentController::class, 'assignable'])->name('assignable-instructors.index');
            Route::get('my-enrollment', [StudentAcademicController::class, 'own'])->name('my-enrollment.show');
            Route::get('my-classes', [MyClassesController::class, 'index'])->name('my-classes.index');
            Route::get('my-classes/{instructorAssignment}/students', [MyClassesController::class, 'students'])->name('my-classes.students.index');
        });

        Route::middleware('ability:institute:write')->group(function (): void {
            Route::post('academic-sessions', [AcademicSessionController::class, 'store'])->name('academic-sessions.store');
            Route::patch('academic-sessions/{academicSession}', [AcademicSessionController::class, 'update'])->name('academic-sessions.update');
            Route::post('academic-sessions/{academicSession}/activate', [AcademicSessionController::class, 'activate'])->name('academic-sessions.activate');
            Route::post('academic-sessions/{academicSession}/close', [AcademicSessionController::class, 'close'])->name('academic-sessions.close');
            Route::post('academic-sessions/{academicSession}/classes', [SessionClassController::class, 'store'])->name('session-classes.store');
            Route::post('session-classes/{sessionClass}/archive', [SessionClassController::class, 'archive'])->name('session-classes.archive');
            Route::post('session-classes/{sessionClass}/sections', [ClassSectionController::class, 'store'])->name('class-sections.store');
            Route::patch('class-sections/{classSection}', [ClassSectionController::class, 'update'])->name('class-sections.update');
            Route::post('class-sections/{classSection}/archive', [ClassSectionController::class, 'archive'])->name('class-sections.archive');
            Route::post('session-classes/{sessionClass}/subjects', [ClassSubjectController::class, 'store'])->name('class-subjects.store');
            Route::post('class-subjects/{classSubject}/archive', [ClassSubjectController::class, 'archive'])->name('class-subjects.archive');
            Route::post('enrollments', [EnrollmentController::class, 'store'])->name('enrollments.store');
            Route::patch('enrollments/{enrollment}', [EnrollmentController::class, 'updateRoll'])->name('enrollments.update');
            Route::post('enrollments/{enrollment}/move', [EnrollmentController::class, 'move'])->name('enrollments.move');
            Route::post('enrollments/{enrollment}/end', [EnrollmentController::class, 'end'])->name('enrollments.end');
            Route::post('enrollments/{enrollment}/cancel', [EnrollmentController::class, 'cancel'])->name('enrollments.cancel');
            Route::post('instructor-assignments', [InstructorAssignmentController::class, 'store'])->name('instructor-assignments.store');
            Route::post('instructor-assignments/{instructorAssignment}/end', [InstructorAssignmentController::class, 'end'])->name('instructor-assignments.end');
            Route::post('instructor-assignments/{instructorAssignment}/cancel', [InstructorAssignmentController::class, 'cancel'])->name('instructor-assignments.cancel');
        });
    });
});
