<?php

beforeEach(function () {
    $this->withoutVite();
});

it('serves the Vue shell at the root and for deep links', function (string $uri) {
    $this->get($uri)
        ->assertOk()
        ->assertSee('<div id="app"></div>', false)
        ->assertSee('<html lang="bn">', false);
})->with(['/', '/login', '/app/institute/approvals']);

it('keeps the shell Bangla-first regardless of the browser language', function () {
    $this->get('/', ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertSee('<html lang="bn">', false);
});

it('renders a localized noscript fallback', function () {
    $this->get('/')->assertSee(trans('web.noscript', [], 'bn'));
});

it('never answers API, Sanctum or health paths with the shell', function () {
    $this->get('/api')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    $this->get('/api/v1/unknown')->assertNotFound()->assertJsonPath('code', 'resource.not_found');
    $this->get('/sanctum/csrf-cookie')->assertNoContent();
    $this->get('/up')->assertOk()->assertDontSee('<div id="app"></div>', false);
});
