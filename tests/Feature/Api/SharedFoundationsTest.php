<?php

/*
| Shared Phase 3 API foundations (spec §6.1): the request body limit of the
| whole-document saves and the standard paginated list shape.
*/

use App\Http\Middleware\LimitRequestBody;
use App\Modules\Academic\Http\Resources\AcademicPage;
use App\Support\Api\PageResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config(['vth.test_probe_max_bytes' => 64]);

    // Test-only probe route guarded like the document saves.
    Route::middleware('api')->prefix('api/v1/__probe')->group(function () {
        Route::put('document', fn (Request $request) => ['keys' => array_keys($request->all())])
            ->middleware(LimitRequestBody::class.':vth.test_probe_max_bytes');
    });
});

it('accepts a body within the configured limit', function () {
    $this->putJson('/api/v1/__probe/document', ['a' => str_repeat('x', 40)])
        ->assertOk()
        ->assertJsonPath('keys', ['a']);
});

it('refuses an oversized body with 413 http.error before the handler runs', function () {
    $this->putJson('/api/v1/__probe/document', ['a' => str_repeat('x', 80)])
        ->assertStatus(413)
        ->assertExactJson(['message' => __('api.errors.http_error'), 'code' => 'http.error']);
});

it('refuses a body without a usable Content-Length', function (?string $length) {
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

    if ($length !== null) {
        $server['CONTENT_LENGTH'] = $length;
    }

    $response = $this->call('PUT', '/api/v1/__probe/document', [], [], [], $server, '{"a":"x"}');

    $response->assertStatus(413)->assertJsonPath('code', 'http.error');
})->with([
    'missing' => [null],
    'not a number' => ['12abc'],
]);

it('builds the same paginated list as AcademicPage', function () {
    $page = new LengthAwarePaginator([['id' => 'a'], ['id' => 'b']], 5, 2, 2, ['path' => url('/api/v1/__probe/list')]);
    $row = fn (array $item): array => ['id' => strtoupper($item['id'])];

    $shared = PageResponse::json($page, $row, ['status' => 'all']);

    expect($shared->getContent())->toBe(AcademicPage::json($page, $row, ['status' => 'all'])->getContent())
        ->and(array_keys($shared->getData(true)))->toBe(['data', 'links', 'meta'])
        ->and(array_keys($shared->getData(true)['meta']))->toBe(['current_page', 'last_page', 'per_page', 'total', 'from', 'to', 'status'])
        ->and($shared->getData(true)['data'])->toBe([['id' => 'A'], ['id' => 'B']]);
});

it('keeps content media on a private local disk that is never served by URL', function () {
    $disk = config('filesystems.disks.content_media');

    expect($disk)->toMatchArray(['driver' => 'local', 'visibility' => 'private', 'serve' => false, 'throw' => true, 'report' => false, 'links' => 'skip'])
        ->and($disk)->not->toHaveKey('url')
        ->and(config('vth.content.media.disk'))->toBe('content_media')
        ->and(config('vth.content_staff.temporary_password_ttl_hours'))->toBe(72)
        ->and(config('vth.curriculum.max_document_bytes'))->toBe(4 * 1024 * 1024)
        ->and(config('vth.content.max_document_bytes'))->toBe(4 * 1024 * 1024);
});
