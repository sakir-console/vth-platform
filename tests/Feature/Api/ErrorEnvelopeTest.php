<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // Test-only probe routes that raise each class of failure.
    Route::middleware('api')->prefix('api/v1/__probe')->group(function () {
        Route::post('validation', fn (Request $request) => $request->validate(['name' => ['required', 'string']]));
        Route::get('unauthenticated', fn () => 'unreachable')->middleware('auth:sanctum');
        Route::get('forbidden', fn () => throw new AuthorizationException);
        Route::get('hidden', fn () => throw (new AuthorizationException)->withStatus(404));
        Route::get('missing-model', fn () => throw (new ModelNotFoundException)->setModel('App\\Models\\SecretRecord', [4242]));
        Route::get('throttled', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => '30']));
        Route::get('crash', fn () => throw new RuntimeException('internal detail that must never leak'));
        Route::get('get-only', fn () => 'ok');
    });
});

it('returns the stable error envelope for every failure class', function (string $method, string $uri, int $status, string $code) {
    config(['app.debug' => false]);

    $response = $this->json($method, $uri);

    $response->assertStatus($status)
        ->assertJsonPath('code', $code)
        ->assertJsonStructure(['message', 'code']);

    expect($response->json('message'))->toBeString()->not->toBeEmpty()
        ->and($response->json())->not->toHaveKeys(['exception', 'trace', 'file', 'line', 'debug']);
})->with([
    'unknown route' => ['GET', '/api/v1/does-not-exist', 404, 'resource.not_found'],
    'validation' => ['POST', '/api/v1/__probe/validation', 422, 'validation.failed'],
    'unauthenticated' => ['GET', '/api/v1/__probe/unauthenticated', 401, 'auth.unauthenticated'],
    'forbidden' => ['GET', '/api/v1/__probe/forbidden', 403, 'auth.forbidden'],
    'deny as not found' => ['GET', '/api/v1/__probe/hidden', 404, 'resource.not_found'],
    'missing model' => ['GET', '/api/v1/__probe/missing-model', 404, 'resource.not_found'],
    'method not allowed' => ['DELETE', '/api/v1/__probe/get-only', 405, 'http.method_not_allowed'],
    'rate limited' => ['GET', '/api/v1/__probe/throttled', 429, 'http.rate_limited'],
    'server error' => ['GET', '/api/v1/__probe/crash', 500, 'server.error'],
]);

it('renders JSON for API routes even without an Accept header', function () {
    $this->get('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('code', 'resource.not_found');
});

it('lists field errors for validation failures', function () {
    $this->postJson('/api/v1/__probe/validation', [])
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'code', 'errors' => ['name']]);
});

it('does not reveal which record was missing', function () {
    $content = $this->getJson('/api/v1/__probe/missing-model')->assertNotFound()->getContent();

    expect($content)->not->toContain('SecretRecord')->not->toContain('4242');
});

it('hides internal exception details unless debugging', function () {
    config(['app.debug' => false]);
    expect($this->getJson('/api/v1/__probe/crash')->getContent())->not->toContain('internal detail');

    config(['app.debug' => true]);
    $this->getJson('/api/v1/__probe/crash')
        ->assertStatus(500)
        ->assertJsonPath('debug.exception', RuntimeException::class);
});

it('preserves protocol headers', function () {
    $this->getJson('/api/v1/__probe/throttled')->assertHeader('Retry-After', '30');

    expect($this->deleteJson('/api/v1/__probe/get-only')->headers->get('Allow'))->toContain('GET');
});

it('rejects unauthenticated requests without touching the database', function () {
    $this->getJson('/api/v1/__probe/unauthenticated')->assertUnauthorized();

    expect(DB::getConnections())->toBeEmpty();
});
