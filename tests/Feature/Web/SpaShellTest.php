<?php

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
})->with(['/app/institute/approvals', '/does-not-exist', '/login/extra']);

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
