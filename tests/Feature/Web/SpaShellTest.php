<?php

use App\Support\Web\SpaShell;

beforeEach(function () {
    $this->withoutVite();
});

it('serves the Vue shell for known routes', function (string $uri) {
    $this->get($uri)
        ->assertOk()
        ->assertSee('<div id="app"></div>', false)
        ->assertSee('<html lang="bn" data-theme="light">', false);
})->with(['/', '/login', '/staff/login', '/account', '/account/password']);

it('renders route metadata for search engines and link previews', function (string $uri, string $page, bool $noindex) {
    $response = $this->get($uri)->assertOk();
    $title = e(trans("web.meta.{$page}.title", [], 'bn'));
    $description = e(trans("web.meta.{$page}.description", [], 'bn'));

    $response
        ->assertSee("<title>{$title}</title>", false)
        ->assertSee("<meta name=\"description\" content=\"{$description}\">", false)
        ->assertSee("<meta property=\"og:title\" content=\"{$title}\">", false)
        ->assertSee("<meta property=\"og:description\" content=\"{$description}\">", false)
        ->assertSee('<meta property="og:locale" content="bn_BD">', false);

    $noindex
        ? $response->assertSee('<meta name="robots" content="noindex">', false)
        : $response->assertDontSee('name="robots"', false);
})->with([
    'homepage' => ['/', 'home', false],
    'login' => ['/login', 'login', true],
    'staff login' => ['/staff/login', 'staffLogin', true],
    'account' => ['/account', 'account', true],
    'password change' => ['/account/password', 'accountPassword', true],
]);

it('serves institute registration and the panels as noindex shell pages', function (string $uri, string $page) {
    $this->get($uri)
        ->assertOk()
        ->assertSee('<div id="app"></div>', false)
        ->assertSee('<title>'.e(trans("web.meta.{$page}.title", [], 'bn')).'</title>', false)
        ->assertSee('<meta name="robots" content="noindex">', false);
})->with([
    'registration' => ['/institutes/register', 'instituteRegistration'],
    'applications' => ['/applications', 'applications'],
    'new application' => ['/applications/new', 'applications'],
    'application' => ['/applications/01jabcdefghjkmnpqrstvwxyz0', 'applications'],
    'edit application' => ['/applications/01JABCDEFGHJKMNPQRSTVWXYZ0/edit', 'applications'],
    'admin' => ['/admin', 'adminPanel'],
    'review queue' => ['/admin/applications', 'adminPanel'],
    'review' => ['/admin/applications/01jabcdefghjkmnpqrstvwxyz0', 'adminPanel'],
    'institutes' => ['/admin/institutes', 'adminPanel'],
    'institute' => ['/admin/institutes/01jabcdefghjkmnpqrstvwxyz0', 'adminPanel'],
    'institute overview' => ['/institute/01jabcdefghjkmnpqrstvwxyz0', 'institutePanel'],
    'institute members' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/members', 'institutePanel'],
    'institute application' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/application', 'institutePanel'],
    'instructor review queue' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/instructor-applications', 'institutePanel'],
    'instructor review' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/instructor-applications/01jabcdefghjkmnpqrstvwxyz1', 'institutePanel'],
    'add instructor' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/instructors/new', 'institutePanel'],
    'instructor registration' => ['/instructors/register', 'instructorRegistration'],
    'instructor applications' => ['/instructor/applications', 'instructorApplications'],
    'new instructor application' => ['/instructor/applications/new', 'instructorApplications'],
    'instructor application' => ['/instructor/applications/01jabcdefghjkmnpqrstvwxyz0', 'instructorApplications'],
    'instructor panel' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0', 'instructorPanel'],
    'student applications' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/student-applications', 'institutePanel'],
    'student application review' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/student-applications/01jabcdefghjkmnpqrstvwxyz1', 'institutePanel'],
    'guardian links' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/guardian-links', 'institutePanel'],
    'add student' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/students/new', 'institutePanel'],
    'add guardian' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/memberships/01jabcdefghjkmnpqrstvwxyz1/guardians/new', 'institutePanel'],
    'guardian registration' => ['/guardians/register', 'guardianRegistration'],
    'guardian panel' => ['/guardian', 'guardianPanel'],
    'new enrolment' => ['/guardian/enrolments/new', 'guardianPanel'],
    'enrolment' => ['/guardian/enrolments/01jabcdefghjkmnpqrstvwxyz0', 'guardianPanel'],
    'link request' => ['/guardian/links/new', 'guardianPanel'],
    'child' => ['/guardian/children/01jabcdefghjkmnpqrstvwxyz0', 'guardianPanel'],
    'student panel' => ['/student/01jabcdefghjkmnpqrstvwxyz0', 'studentPanel'],
    'academic sessions' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/academics', 'institutePanel'],
    'academic session' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/academics/sessions/01jabcdefghjkmnpqrstvwxyz1', 'institutePanel'],
    'academic section' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/academics/sections/01jabcdefghjkmnpqrstvwxyz2', 'institutePanel'],
    'instructor classes' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes', 'instructorPanel'],
    'instructor permissions' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/memberships/01jabcdefghjkmnpqrstvwxyz1/permissions', 'institutePanel'],
    'content staff' => ['/admin/content-staff', 'adminPanel'],
    'curricula' => ['/admin/curricula', 'contentPanel'],
    'curriculum' => ['/admin/curricula/01jabcdefghjkmnpqrstvwxyz0', 'contentPanel'],
    'curriculum version' => ['/admin/curriculum-versions/01jabcdefghjkmnpqrstvwxyz0', 'contentPanel'],
    'contents' => ['/admin/contents', 'contentPanel'],
    'new content' => ['/admin/contents/new', 'contentPanel'],
    'content version' => ['/admin/content-versions/01jabcdefghjkmnpqrstvwxyz0', 'contentPanel'],
    'content preview' => ['/admin/content-versions/01jabcdefghjkmnpqrstvwxyz0/preview', 'contentPanel'],
    'media library' => ['/admin/media', 'contentPanel'],
    'review queue for content' => ['/admin/review', 'contentPanel'],
    'institute library' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/library', 'institutePanel'],
    'library subject' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/library/01jabcdefghjkmnpqrstvwxyz1', 'institutePanel'],
    'library lesson' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/library/01jabcdefghjkmnpqrstvwxyz1/lessons/01jabcdefghjkmnpqrstvwxyz2', 'institutePanel'],
    'instructor class curriculum' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/curriculum', 'instructorPanel'],
    'instructor class lesson' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/lessons/01jabcdefghjkmnpqrstvwxyz2', 'instructorPanel'],
    'learning home' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn', 'studentPanel'],
    'learning progress' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn/progress', 'studentPanel'],
    'learning subject' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn/subjects/01jabcdefghjkmnpqrstvwxyz1', 'studentPanel'],
    'learning lesson' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn/subjects/01jabcdefghjkmnpqrstvwxyz1/lessons/01jabcdefghjkmnpqrstvwxyz2', 'studentPanel'],
    'learning run' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn/runs/01JABCDEFGHJKMNPQRSTVWXYZ3', 'studentPanel'],
    'learning remediation' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn/remediations/01jabcdefghjkmnpqrstvwxyz4', 'studentPanel'],
    'learning rewards' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn/rewards', 'studentPanel'],
    'misconception catalogue' => ['/admin/curricula/01jabcdefghjkmnpqrstvwxyz0/misconceptions', 'contentPanel'],
    'practice launcher' => ['/student/01jabcdefghjkmnpqrstvwxyz0/learn/subjects/01jabcdefghjkmnpqrstvwxyz1/practice/01JABCDEFGHJKMNPQRSTVWXYZ5', 'studentPanel'],
    'student class checks' => ['/student/01jabcdefghjkmnpqrstvwxyz0/assessments', 'studentPanel'],
    'student class check' => ['/student/01jabcdefghjkmnpqrstvwxyz0/assessments/01jabcdefghjkmnpqrstvwxyz6', 'studentPanel'],
    'class insights' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/insights', 'instructorPanel'],
    'student insight' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/insights/students/01jabcdefghjkmnpqrstvwxyz2', 'instructorPanel'],
    'practice sheet' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/misconceptions/01jabcdefghjkmnpqrstvwxyz5/practice-sheet', 'instructorPanel'],
    'instructor class checks' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments', 'instructorPanel'],
    'instructor class check' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/01jabcdefghjkmnpqrstvwxyz6', 'instructorPanel'],
    'class check results' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/01jabcdefghjkmnpqrstvwxyz6/results', 'instructorPanel'],
    'paper marks' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/01jabcdefghjkmnpqrstvwxyz6/marks', 'instructorPanel'],
    'printed questions' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/01jabcdefghjkmnpqrstvwxyz6/print/questions', 'instructorPanel'],
    'printed answer key' => ['/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/01jabcdefghjkmnpqrstvwxyz6/print/key', 'instructorPanel'],
    'learning overview' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/learning-overview', 'institutePanel'],
    'class checks oversight' => ['/institute/01jabcdefghjkmnpqrstvwxyz0/assessments', 'institutePanel'],
    'help' => ['/help', 'help'],
    'help start guide' => ['/help/start', 'help'],
    'help guardian guide' => ['/help/guardian', 'help'],
    'help institute admin guide' => ['/help/institute-admin', 'help'],
    'help global admin guide' => ['/help/global-admin', 'help'],
]);

it('answers 404 for panel addresses with malformed record identifiers', function (string $uri) {
    $this->get($uri)->assertNotFound()->assertSee(e(trans('web.meta.notFound.title', [], 'bn')), false);
})->with([
    '/applications/not-a-ulid',
    '/admin/applications/123',
    '/institute/../admin',
    '/admin/curricula/123',
    '/admin/content-versions/x/preview',
    '/institute/01jabcdefghjkmnpqrstvwxyz0/library/not-a-ulid',
    '/student/01jabcdefghjkmnpqrstvwxyz0/learn/runs/not-a-ulid',
    '/student/01jabcdefghjkmnpqrstvwxyz0/learn/runs/01jabcdefghjkmnpqrstvwxyzu',
    '/student/01jabcdefghjkmnpqrstvwxyz0/learn/remediations/123',
    '/student/01jabcdefghjkmnpqrstvwxyz0/learn/subjects/not-a-ulid/lessons/01jabcdefghjkmnpqrstvwxyz2',
    '/student/not-a-ulid/learn',
    '/admin/curricula/123/misconceptions',
    '/student/01jabcdefghjkmnpqrstvwxyz0/learn/subjects/01jabcdefghjkmnpqrstvwxyz1/practice/not-a-ulid',
    '/student/01jabcdefghjkmnpqrstvwxyz0/assessments/01jabcdefghjkmnpqrstvwxyzu',
    '/student/not-a-ulid/assessments',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/insights/students/123',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/not-a-ulid/insights',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/misconceptions/not-a-ulid/practice-sheet',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/not-a-ulid',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/123/results',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/x/marks',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/not-a-ulid/print/questions',
    '/instructor/01jabcdefghjkmnpqrstvwxyz0/classes/01jabcdefghjkmnpqrstvwxyz1/assessments/01jabcdefghjkmnpqrstvwxyz6/print/answers',
    '/institute/not-a-ulid/learning-overview',
    '/institute/123/assessments',
]);

it('applies the stored theme before first paint', function () {
    $this->get('/')->assertSee("localStorage.getItem('vth-theme')", false);
});

it('does not depend on Google Fonts at runtime', function () {
    $this->get('/')
        ->assertDontSee('fonts.googleapis.com', false)
        ->assertDontSee('fonts.gstatic.com', false);
});

it('keeps the shell Bangla-first regardless of the browser language', function () {
    $this->get('/', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertSee('<html lang="bn" data-theme="light">', false);
});

it('renders a localized noscript fallback', function () {
    $this->get('/')->assertSee(e(trans('web.noscript', [], 'bn')), false);
});

it('returns a real 404 for unknown public routes', function (string $uri) {
    $this->get($uri)
        ->assertNotFound()
        ->assertSee('<div id="app"></div>', false)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertSee(e(trans('web.meta.notFound.title', [], 'bn')), false);
})->with(['/app/institute/approvals', '/does-not-exist', '/login/extra', '/help/teacher', '/help/Guardian', '/help/guardian/extra']);

it('no longer serves the retired OTP-era login visual fixtures', function (string $state) {
    $this->get("/__visual/login/{$state}")
        ->assertNotFound()
        ->assertDontSee('vth-visual-fixtures', false);
})->with(['phone', 'otp', 'profile', 'welcome']);

it('redirects the static design addresses permanently', function (string $from, string $to) {
    $this->get($from)->assertStatus(301)->assertRedirect($to);
})->with([
    'index.html' => ['/index.html', '/'],
    'login.html' => ['/login.html', '/login'],
]);

it('does not start a session when serving pages', function (string $uri) {
    $response = $this->get($uri);

    expect(collect($response->headers->getCookies())->map->getName()->all())
        ->not->toContain(config('session.cookie'))
        ->not->toContain('XSRF-TOKEN');
})->with(['/', '/login', '/staff/login', '/account', '/does-not-exist']);

it('never answers API, Sanctum or health paths with the shell', function () {
    $this->get('/api')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    $this->get('/api/v1/unknown')->assertNotFound()->assertJsonPath('code', 'resource.not_found');
    $this->get('/sanctum/unknown')->assertNotFound()->assertDontSee('<div id="app"></div>', false);
    $this->get('/sanctum/csrf-cookie')->assertNoContent();
    $this->get('/up')->assertOk()->assertDontSee('<div id="app"></div>', false);
});

it('limits what every page may fetch to its own origin, blob: and data: URLs', function (string $uri) {
    $response = $this->get($uri);
    $policy = (string) $response->headers->get('Content-Security-Policy');
    $directives = collect(explode(';', $policy))
        ->mapWithKeys(fn (string $directive) => [strtok(trim($directive), ' ') => array_slice(explode(' ', trim($directive)), 1)]);

    foreach (['img-src', 'media-src', 'font-src', 'connect-src'] as $name) {
        expect($directives->get($name))->toContain("'self'", 'blob:', 'data:')
            ->and(collect($directives->get($name))->reject(fn (string $source) => in_array($source, ["'self'", 'blob:', 'data:'], true))
                ->every(fn (string $source) => str_starts_with($source, 'http://localhost') || str_starts_with($source, 'http://127.0.0.1') || str_starts_with($source, 'http://[::1]') || str_starts_with($source, 'ws://')))
            ->toBeTrue();
    }

    // Scripts and styles are left to the page: no default-src, script-src or style-src.
    expect($directives->keys()->all())->not->toContain('default-src', 'script-src', 'style-src');
    $response->assertHeader('Referrer-Policy', 'same-origin');
})->with(['/', '/login', '/admin/content-versions/01jabcdefghjkmnpqrstvwxyz0', '/does-not-exist']);

it('adds the asset origin and the running Vite dev server (with its socket) to the policy', function () {
    expect(SpaShell::contentSecurityPolicy())->toBe(
        "img-src 'self' blob: data:; media-src 'self' blob: data:; font-src 'self' blob: data:; connect-src 'self' blob: data:",
    );
    expect(SpaShell::contentSecurityPolicy('http://[::1]:5173', 'https://cdn.example.test/assets/'))->toBe(
        "img-src 'self' blob: data: https://cdn.example.test http://[::1]:5173; "
        ."media-src 'self' blob: data: https://cdn.example.test http://[::1]:5173; "
        ."font-src 'self' blob: data: https://cdn.example.test http://[::1]:5173; "
        ."connect-src 'self' blob: data: https://cdn.example.test http://[::1]:5173 ws://[::1]:5173",
    );
    // Anything that is not an http(s) origin is never added.
    expect(SpaShell::contentSecurityPolicy('javascript:alert(1)', 'https://x.test; img-src *'))
        ->not->toContain('javascript')->not->toContain('*');
});
