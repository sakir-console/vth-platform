<?php

it('describes the API version and supported locales', function () {
    $this->getJson('/api/v1/meta')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'api_version',
            'locale',
            'default_locale',
            'supported_locales' => [['code', 'name', 'native_name', 'dir']],
        ]])
        ->assertJsonPath('data.api_version', 'v1')
        ->assertJsonPath('data.default_locale', 'bn')
        ->assertJsonPath('data.supported_locales.0.code', 'bn')
        ->assertJsonPath('data.supported_locales.1.code', 'en');
});

it('is registered under the versioned route name', function () {
    expect(route('api.v1.meta', absolute: false))->toBe('/api/v1/meta');
});
