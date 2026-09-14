<?php

use App\Http\Middleware\SetRequestLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/*
| Symfony's Request::create() injects "Accept-Language: en-us,en;q=0.5" by
| default, so test requests pass the header explicitly; null clears it.
*/

it('negotiates the response language from Accept-Language', function (?string $header, string $expected) {
    $this->getJson('/api/v1/meta', ['Accept-Language' => $header])
        ->assertOk()
        ->assertHeader('Content-Language', $expected)
        ->assertJsonPath('data.locale', $expected);
})->with([
    'no value defaults to Bangla' => [null, 'bn'],
    'empty header defaults to Bangla' => ['', 'bn'],
    'bn' => ['bn', 'bn'],
    'bn-BD' => ['bn-BD', 'bn'],
    'en' => ['en', 'en'],
    'en-US with fallback' => ['en-US,en;q=0.9', 'en'],
    'unsupported only' => ['fr', 'bn'],
    'unsupported then English' => ['fr, en;q=0.5', 'en'],
    'quality ordering prefers Bangla' => ['en;q=0.4, bn;q=0.8', 'bn'],
    'wildcard' => ['*', 'bn'],
]);

it('defaults to Bangla when the Accept-Language header is absent entirely', function () {
    $request = Request::create('/api/v1/meta');
    $request->headers->remove('Accept-Language');

    $response = (new SetRequestLocale)->handle($request, fn () => new Response('ok'));

    expect($request->headers->has('Accept-Language'))->toBeFalse()
        ->and($response->headers->get('Content-Language'))->toBe('bn')
        ->and(app()->getLocale())->toBe('bn');
});

it('varies API responses by Accept-Language', function () {
    expect($this->getJson('/api/v1/meta')->headers->get('Vary'))->toContain('Accept-Language');
});

it('keeps error codes identical while localizing messages, including routing failures', function () {
    $bangla = $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => null]);
    $english = $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'en']);

    $bangla->assertNotFound()->assertHeader('Content-Language', 'bn');
    $english->assertNotFound()->assertHeader('Content-Language', 'en');

    expect($bangla->json('code'))->toBe('resource.not_found')
        ->and($english->json('code'))->toBe($bangla->json('code'))
        ->and($bangla->json('message'))->toBe(trans('api.errors.resource_not_found', [], 'bn'))
        ->and($english->json('message'))->toBe(trans('api.errors.resource_not_found', [], 'en'))
        ->and($english->json('message'))->not->toBe($bangla->json('message'));
});

it('localizes validation messages', function () {
    Route::middleware('api')
        ->post('api/v1/__probe/validation', fn (Request $request) => $request->validate(['name' => ['required']]));

    $bangla = $this->postJson('/api/v1/__probe/validation', [], ['Accept-Language' => null]);
    $english = $this->postJson('/api/v1/__probe/validation', [], ['Accept-Language' => 'en']);

    expect($bangla->json('code'))->toBe('validation.failed')
        ->and($english->json('code'))->toBe('validation.failed')
        ->and($bangla->json('errors.name.0'))->toBe('name দিতে হবে।')
        ->and($english->json('errors.name.0'))->toBe('The name field is required.');
});

it('does not negotiate the web shell language from the browser', function () {
    $this->get('/up', ['Accept-Language' => 'en'])->assertHeaderMissing('Content-Language');
});
