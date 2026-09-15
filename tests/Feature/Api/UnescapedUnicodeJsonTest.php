<?php

it('sends Bangla API JSON as UTF-8 instead of unicode escapes', function () {
    $response = $this->getJson('/api/v1/meta', ['Accept-Language' => 'bn']);

    $response->assertOk();

    expect($response->getContent())->toContain('বাংলা')->not->toContain('\u09');
});

it('sends Bangla error envelopes as UTF-8', function () {
    $response = $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'bn']);

    $response->assertNotFound()->assertJsonPath('code', 'resource.not_found');

    expect($response->getContent())->not->toContain('\u09');
});

it('answers unauthenticated API requests with a JSON 401, not a redirect', function () {
    $this->get('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'auth.unauthenticated');
});
