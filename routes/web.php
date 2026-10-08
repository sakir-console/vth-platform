<?php

use App\Http\Controllers\Web\SpaPageController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Public Pages
|--------------------------------------------------------------------------
|
| Known routes render the Vue shell with route metadata. The shell needs no
| session, so page loads never create one: sign-in happens through the API.
| Account pages are guarded by the client and every account API request is
| authorised by Laravel. Unknown paths receive a real 404.
|
*/

$stateless = [StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, AddQueuedCookiesToResponse::class];

Route::withoutMiddleware($stateless)->group(function () {
    Route::get('/', [SpaPageController::class, 'home'])->name('home');
    Route::get('/login', [SpaPageController::class, 'login'])->name('login');
    Route::get('/staff/login', [SpaPageController::class, 'staffLogin'])->name('staff.login');
    Route::get('/account', [SpaPageController::class, 'account'])->name('account');
    Route::get('/account/password', [SpaPageController::class, 'accountPassword'])->name('account.password');

    // Institute registration and the panels (Phase 1D-A). Record IDs must be ULIDs; anything else is a real 404.
    $section = fn (string $uri, string $page, string $name) => Route::get($uri, [SpaPageController::class, 'section'])
        ->defaults('page', $page)
        ->whereUlid(['application', 'institute', 'membership', 'student', 'session', 'class', 'section', 'enrollment', 'assignment', 'curriculum', 'curriculumVersion', 'content', 'contentVersion', 'classSubject', 'run', 'remediation', 'assessment', 'misconception'])
        ->name($name);

    $section('/institutes/register', 'instituteRegistration', 'institutes.register');
    $section('/applications', 'applications', 'applications.index');
    $section('/applications/new', 'applications', 'applications.new');
    $section('/applications/{application}', 'applications', 'applications.show');
    $section('/applications/{application}/edit', 'applications', 'applications.edit');
    $section('/admin', 'adminPanel', 'admin.home');
    $section('/admin/applications', 'adminPanel', 'admin.applications.index');
    $section('/admin/applications/{application}', 'adminPanel', 'admin.applications.show');
    $section('/admin/institutes', 'adminPanel', 'admin.institutes.index');
    $section('/admin/institutes/{institute}', 'adminPanel', 'admin.institutes.show');
    $section('/institute/{institute}', 'institutePanel', 'institute.overview');
    $section('/institute/{institute}/members', 'institutePanel', 'institute.members');
    $section('/institute/{institute}/application', 'institutePanel', 'institute.application');

    // Instructor applications, Institute Admin instructor pages and the instructor panel (Phase 1D-B).
    $section('/institute/{institute}/instructor-applications', 'institutePanel', 'institute.instructor-applications.index');
    $section('/institute/{institute}/instructor-applications/{application}', 'institutePanel', 'institute.instructor-applications.show');
    $section('/institute/{institute}/instructors/new', 'institutePanel', 'institute.instructors.new');
    $section('/instructors/register', 'instructorRegistration', 'instructors.register');
    $section('/instructor/applications', 'instructorApplications', 'instructor.applications.index');
    $section('/instructor/applications/new', 'instructorApplications', 'instructor.applications.new');
    $section('/instructor/applications/{application}', 'instructorApplications', 'instructor.applications.show');
    $section('/instructor/{institute}', 'instructorPanel', 'instructor.workspace');

    // Guardian registration, the guardian and student panels, and Institute Admin student pages (Phase 1D-C).
    $section('/institute/{institute}/student-applications', 'institutePanel', 'institute.student-applications.index');
    $section('/institute/{institute}/student-applications/{application}', 'institutePanel', 'institute.student-applications.show');
    $section('/institute/{institute}/guardian-links', 'institutePanel', 'institute.guardian-links.index');
    $section('/institute/{institute}/students/new', 'institutePanel', 'institute.students.new');
    $section('/institute/{institute}/memberships/{membership}/guardians/new', 'institutePanel', 'institute.memberships.guardians.new');
    // Instructor permission delegation (Phase 1D-D).
    $section('/institute/{institute}/memberships/{membership}/permissions', 'institutePanel', 'institute.memberships.permissions');
    // Academic sessions, classes, sections, enrolments and teaching assignments (Phase 2).
    $section('/institute/{institute}/academics', 'institutePanel', 'institute.academics.index');
    $section('/institute/{institute}/academics/sessions/{session}', 'institutePanel', 'institute.academics.sessions.show');
    $section('/institute/{institute}/academics/sessions/{session}/unenrolled', 'institutePanel', 'institute.academics.sessions.unenrolled');
    $section('/institute/{institute}/academics/sessions/{session}/assignments', 'institutePanel', 'institute.academics.sessions.assignments');
    $section('/institute/{institute}/academics/classes/{class}', 'institutePanel', 'institute.academics.classes.show');
    $section('/institute/{institute}/academics/sections/{section}', 'institutePanel', 'institute.academics.sections.show');
    $section('/institute/{institute}/academics/enrollments/{enrollment}', 'institutePanel', 'institute.academics.enrollments.show');
    $section('/instructor/{institute}/classes', 'instructorPanel', 'instructor.classes.index');
    $section('/instructor/{institute}/classes/{assignment}', 'instructorPanel', 'instructor.classes.show');
    // Content staff, curriculum and lesson studio, and the institute lesson library (Phase 3).
    $section('/admin/content-staff', 'adminPanel', 'admin.content-staff');
    $section('/admin/curricula', 'contentPanel', 'admin.curricula.index');
    $section('/admin/curricula/{curriculum}', 'contentPanel', 'admin.curricula.show');
    $section('/admin/curriculum-versions/{curriculumVersion}', 'contentPanel', 'admin.curriculum-versions.show');
    $section('/admin/contents', 'contentPanel', 'admin.contents.index');
    $section('/admin/contents/new', 'contentPanel', 'admin.contents.new');
    $section('/admin/content-versions/{contentVersion}', 'contentPanel', 'admin.content-versions.show');
    $section('/admin/content-versions/{contentVersion}/preview', 'contentPanel', 'admin.content-versions.preview');
    $section('/admin/media', 'contentPanel', 'admin.media');
    $section('/admin/review', 'contentPanel', 'admin.review');
    $section('/institute/{institute}/library', 'institutePanel', 'institute.library.index');
    $section('/institute/{institute}/library/{classSubject}', 'institutePanel', 'institute.library.show');
    $section('/institute/{institute}/library/{classSubject}/lessons/{content}', 'institutePanel', 'institute.library.lessons.show');
    $section('/instructor/{institute}/classes/{assignment}/curriculum', 'instructorPanel', 'instructor.classes.curriculum');
    $section('/instructor/{institute}/classes/{assignment}/lessons/{content}', 'instructorPanel', 'instructor.classes.lessons.show');
    $section('/guardians/register', 'guardianRegistration', 'guardians.register');
    $section('/guardian', 'guardianPanel', 'guardian.overview');
    $section('/guardian/enrolments/new', 'guardianPanel', 'guardian.enrolments.new');
    $section('/guardian/enrolments/{application}', 'guardianPanel', 'guardian.enrolments.show');
    $section('/guardian/links/new', 'guardianPanel', 'guardian.links.new');
    $section('/guardian/children/{student}', 'guardianPanel', 'guardian.children.show');
    $section('/student/{institute}', 'studentPanel', 'student.workspace');
    // Learning, gamified slides and rewards for students (Phase 4).
    $section('/student/{institute}/learn', 'studentPanel', 'student.learn.index');
    $section('/student/{institute}/learn/progress', 'studentPanel', 'student.learn.progress');
    $section('/student/{institute}/learn/subjects/{classSubject}', 'studentPanel', 'student.learn.subjects.show');
    $section('/student/{institute}/learn/subjects/{classSubject}/lessons/{content}', 'studentPanel', 'student.learn.lessons.show');
    $section('/student/{institute}/learn/runs/{run}', 'studentPanel', 'student.learn.runs.show');
    $section('/student/{institute}/learn/remediations/{remediation}', 'studentPanel', 'student.learn.remediations.show');
    $section('/student/{institute}/learn/rewards', 'studentPanel', 'student.learn.rewards');
    // Mistakes, practice, class checks and insights (Phase 5).
    $section('/admin/curricula/{curriculum}/misconceptions', 'contentPanel', 'admin.curricula.misconceptions');
    $section('/student/{institute}/learn/subjects/{classSubject}/practice/{misconception}', 'studentPanel', 'student.learn.practice');
    $section('/student/{institute}/assessments', 'studentPanel', 'student.assessments.index');
    $section('/student/{institute}/assessments/{assessment}', 'studentPanel', 'student.assessments.show');
    $section('/instructor/{institute}/classes/{assignment}/insights', 'instructorPanel', 'instructor.classes.insights');
    $section('/instructor/{institute}/classes/{assignment}/insights/students/{enrollment}', 'instructorPanel', 'instructor.classes.insights.students');
    $section('/instructor/{institute}/classes/{assignment}/misconceptions/{misconception}/practice-sheet', 'instructorPanel', 'instructor.classes.practice-sheets');
    $section('/instructor/{institute}/classes/{assignment}/assessments', 'instructorPanel', 'instructor.classes.assessments.index');
    $section('/instructor/{institute}/classes/{assignment}/assessments/{assessment}', 'instructorPanel', 'instructor.classes.assessments.show');
    $section('/instructor/{institute}/classes/{assignment}/assessments/{assessment}/results', 'instructorPanel', 'instructor.classes.assessments.results');
    $section('/instructor/{institute}/classes/{assignment}/assessments/{assessment}/marks', 'instructorPanel', 'instructor.classes.assessments.marks');
    $section('/instructor/{institute}/classes/{assignment}/assessments/{assessment}/print/questions', 'instructorPanel', 'instructor.classes.assessments.print-questions');
    $section('/instructor/{institute}/classes/{assignment}/assessments/{assessment}/print/key', 'instructorPanel', 'instructor.classes.assessments.print-key');
    $section('/institute/{institute}/learning-overview', 'institutePanel', 'institute.learning-overview');
    $section('/institute/{institute}/assessments', 'institutePanel', 'institute.assessments');

    // The user guide with screenshots (owner request 2026-10-08): public, one page per role; any other role is a 404.
    $help = fn (string $uri) => Route::get($uri, [SpaPageController::class, 'section'])->defaults('page', 'help');
    $help('/help')->name('help');
    $help('/help/{role}')
        ->whereIn('role', ['start', 'guardian', 'student', 'instructor', 'institute-admin', 'content', 'global-admin'])
        ->name('help.role');

    // Addresses of the original static design.
    Route::permanentRedirect('/index.html', '/');
    Route::permanentRedirect('/login.html', '/login');
});

Route::fallback([SpaPageController::class, 'notFound'])->withoutMiddleware($stateless);
