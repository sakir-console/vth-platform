<?php

/*
| The Phase 3 route contract (spec §6.1, §6.2): every route 1–38 by its
| pinned name, with method, URI, controller action, ability middleware,
| throttle and, on the two document routes, the body limit. Middleware is
| read with $route->middleware() (not gatherMiddleware(), which would build
| the controller), so no controller is needed. Parameters that are not
| ULIDs never match a route.
*/

use App\Http\Middleware\LimitRequestBody;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

const VALID_ULID = '01jabcdefghjkmnpqrstvwxyz0';

const BASE_MIDDLEWARE = ['api', 'auth:sanctum', 'account.active', 'account.locale', 'password.current'];

/**
 * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string|null, 6: string|null}>
 */
function phase3Routes(): array
{
    $staff = 'App\Modules\IdentityAccess\Http\Controllers\ContentStaffController';
    $curricula = 'App\Modules\Curriculum\Http\Controllers\CurriculumController';
    $versions = 'App\Modules\Curriculum\Http\Controllers\CurriculumVersionController';
    $concepts = 'App\Modules\Curriculum\Http\Controllers\LearningConceptController';
    $coverage = 'App\Modules\Content\Http\Controllers\CoverageController';
    $contents = 'App\Modules\Content\Http\Controllers\ContentController';
    $contentVersions = 'App\Modules\Content\Http\Controllers\ContentVersionController';
    $media = 'App\Modules\Content\Http\Controllers\MediaAssetController';
    $library = 'App\Modules\Content\Http\Controllers\ContentLibraryController';
    $assigned = 'App\Modules\Content\Http\Controllers\AssignedContentController';
    $cv = 'api/v1/admin/curriculum-versions/{curriculumVersion}';
    $kv = 'api/v1/admin/content-versions/{contentVersion}';
    $lib = 'api/v1/institutes/{institute}/content-library';
    $mine = 'api/v1/institutes/{institute}/my-classes/{instructorAssignment}';
    $curriculumLimit = LimitRequestBody::class.':vth.curriculum.max_document_bytes';
    $contentLimit = LimitRequestBody::class.':vth.content.max_document_bytes';

    // [name, method, uri, action, ability, throttle, body limit]
    return [
        1 => ['admin.content-staff.index', 'GET', 'api/v1/admin/content-staff', "{$staff}@index", 'platform:read', null, null],
        2 => ['admin.content-staff.store', 'POST', 'api/v1/admin/content-staff', "{$staff}@store", 'platform:write', 'content-staff-accounts', null],
        3 => ['admin.content-staff.update', 'PATCH', 'api/v1/admin/content-staff/{staffUser}', "{$staff}@update", 'platform:write', null, null],
        4 => ['admin.curricula.index', 'GET', 'api/v1/admin/curricula', "{$curricula}@index", 'platform:read', null, null],
        5 => ['admin.curricula.store', 'POST', 'api/v1/admin/curricula', "{$curricula}@store", 'platform:write', null, null],
        6 => ['admin.curricula.show', 'GET', 'api/v1/admin/curricula/{curriculum}', "{$curricula}@show", 'platform:read', null, null],
        7 => ['admin.curricula.versions.store', 'POST', 'api/v1/admin/curricula/{curriculum}/versions', "{$versions}@store", 'platform:write', null, null],
        8 => ['admin.curriculum-versions.show', 'GET', $cv, "{$versions}@show", 'platform:read', null, null],
        9 => ['admin.curriculum-versions.document', 'PUT', "{$cv}/document", "{$versions}@document", 'platform:write', 'content-documents', $curriculumLimit],
        10 => ['admin.curriculum-versions.submit', 'POST', "{$cv}/submit", "{$versions}@submit", 'platform:write', 'content-transitions', null],
        11 => ['admin.curriculum-versions.request-changes', 'POST', "{$cv}/request-changes", "{$versions}@requestChanges", 'platform:write', 'content-transitions', null],
        12 => ['admin.curriculum-versions.publish', 'POST', "{$cv}/publish", "{$versions}@publish", 'platform:write', 'content-transitions', null],
        13 => ['admin.curriculum-versions.discard', 'POST', "{$cv}/discard", "{$versions}@discard", 'platform:write', 'content-transitions', null],
        14 => ['admin.curriculum-versions.events.index', 'GET', "{$cv}/events", "{$versions}@events", 'platform:read', null, null],
        15 => ['admin.learning-concepts.index', 'GET', 'api/v1/admin/learning-concepts', "{$concepts}@index", 'platform:read', null, null],
        16 => ['admin.curricula.coverage', 'GET', 'api/v1/admin/curricula/{curriculum}/coverage', "{$coverage}@show", 'platform:read', null, null],
        17 => ['admin.contents.index', 'GET', 'api/v1/admin/contents', "{$contents}@index", 'platform:read', null, null],
        18 => ['admin.contents.store', 'POST', 'api/v1/admin/contents', "{$contents}@store", 'platform:write', null, null],
        19 => ['admin.contents.versions.store', 'POST', 'api/v1/admin/contents/{content}/versions', "{$contents}@storeVersion", 'platform:write', null, null],
        20 => ['admin.content-versions.show', 'GET', $kv, "{$contentVersions}@show", 'platform:read', null, null],
        21 => ['admin.content-versions.document', 'PUT', "{$kv}/document", "{$contentVersions}@document", 'platform:write', 'content-documents', $contentLimit],
        22 => ['admin.content-versions.submit', 'POST', "{$kv}/submit", "{$contentVersions}@submit", 'platform:write', 'content-transitions', null],
        23 => ['admin.content-versions.request-changes', 'POST', "{$kv}/request-changes", "{$contentVersions}@requestChanges", 'platform:write', 'content-transitions', null],
        24 => ['admin.content-versions.publish', 'POST', "{$kv}/publish", "{$contentVersions}@publish", 'platform:write', 'content-transitions', null],
        25 => ['admin.content-versions.withdraw', 'POST', "{$kv}/withdraw", "{$contentVersions}@withdraw", 'platform:write', 'content-transitions', null],
        26 => ['admin.content-versions.discard', 'POST', "{$kv}/discard", "{$contentVersions}@discard", 'platform:write', 'content-transitions', null],
        27 => ['admin.content-versions.events.index', 'GET', "{$kv}/events", "{$contentVersions}@events", 'platform:read', null, null],
        28 => ['admin.content-versions.preview', 'GET', "{$kv}/preview", "{$contentVersions}@preview", 'platform:read', null, null],
        29 => ['admin.media.index', 'GET', 'api/v1/admin/media', "{$media}@index", 'platform:read', null, null],
        30 => ['admin.media.store', 'POST', 'api/v1/admin/media', "{$media}@store", 'platform:write', 'content-media-uploads', null],
        31 => ['admin.media.file', 'GET', 'api/v1/admin/media/{mediaAsset}/file', "{$media}@file", 'platform:read', 'content-media-streams', null],
        32 => ['institutes.content-library.index', 'GET', $lib, "{$library}@index", 'institute:read', null, null],
        33 => ['institutes.content-library.subjects.show', 'GET', "{$lib}/class-subjects/{classSubject}", "{$library}@subject", 'institute:read', null, null],
        34 => ['institutes.content-library.lessons.show', 'GET', "{$lib}/class-subjects/{classSubject}/lessons/{content}", "{$library}@lesson", 'institute:read', null, null],
        35 => ['institutes.content-library.lessons.media', 'GET', "{$lib}/class-subjects/{classSubject}/lessons/{content}/media/{mediaAsset}", "{$library}@media", 'institute:read', 'content-media-streams', null],
        36 => ['institutes.my-classes.curriculum.show', 'GET', "{$mine}/curriculum", "{$assigned}@curriculum", 'institute:read', null, null],
        37 => ['institutes.my-classes.lessons.show', 'GET', "{$mine}/lessons/{content}", "{$assigned}@lesson", 'institute:read', null, null],
        38 => ['institutes.my-classes.lessons.media', 'GET', "{$mine}/lessons/{content}/media/{mediaAsset}", "{$assigned}@media", 'institute:read', 'content-media-streams', null],
    ];
}

function phase3Route(string $name): RoutingRoute
{
    $route = Route::getRoutes()->getByName('api.v1.'.$name);
    expect($route)->toBeInstanceOf(RoutingRoute::class, "Route api.v1.{$name} is not registered.");

    return $route;
}

dataset('phase 3 routes', fn () => array_map(fn (array $route) => $route, phase3Routes()));

it('registers the route with its method, URI, action, ability, throttle and body limit', function (string $name, string $method, string $uri, string $action, string $ability, ?string $throttle, ?string $limit) {
    $route = phase3Route($name);
    $middleware = $route->middleware();

    expect($route->methods())->toContain($method)
        ->and($route->uri())->toBe($uri)
        ->and($route->getActionName())->toBe($action)
        ->and(array_values(array_intersect(BASE_MIDDLEWARE, $middleware)))->toBe(BASE_MIDDLEWARE)
        ->and(array_values(array_filter($middleware, fn (string $entry) => str_starts_with($entry, 'ability:'))))->toBe(["ability:{$ability}"])
        ->and(array_values(array_filter($middleware, fn (string $entry) => str_starts_with($entry, 'throttle:'))))->toBe($throttle === null ? [] : ["throttle:{$throttle}"])
        ->and(array_values(array_filter($middleware, fn (string $entry) => str_starts_with($entry, LimitRequestBody::class))))->toBe($limit === null ? [] : [$limit])
        ->and(in_array('institute.member', $middleware, true))->toBe(str_starts_with($uri, 'api/v1/institutes/'));
})->with('phase 3 routes');

it('registers exactly the pinned Phase 3 routes under /admin and the library', function () {
    $pinned = array_map(fn (array $route) => 'api.v1.'.$route[0], phase3Routes());
    $registered = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => preg_match('#^api/v1/(admin/(content-staff|curricul|learning-concepts|content|media)|institutes/\{institute\}/(content-library|my-classes/\{instructorAssignment\}/(curriculum|lessons)))#', $route->uri()) === 1)
        ->map(fn (RoutingRoute $route) => $route->getName())
        ->sort()
        ->values()
        ->all();

    expect($registered)->toBe(collect($pinned)->sort()->values()->all());
});

it('answers 404 before any controller for parameters that are not ULIDs', function (string $method, string $invalid, string $valid) {
    $this->json($method, $invalid)->assertNotFound()->assertJsonPath('code', 'resource.not_found');
    $this->json($method, $valid)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    'route 6' => ['GET', '/api/v1/admin/curricula/123', '/api/v1/admin/curricula/'.VALID_ULID],
    'route 8' => ['GET', '/api/v1/admin/curriculum-versions/not-a-ulid', '/api/v1/admin/curriculum-versions/'.VALID_ULID],
    'route 16' => ['GET', '/api/v1/admin/curricula/01JABCDEFGHJKMNPQRSTVWXYZI/coverage', '/api/v1/admin/curricula/'.VALID_ULID.'/coverage'],
    'route 20' => ['GET', '/api/v1/admin/content-versions/x', '/api/v1/admin/content-versions/'.VALID_ULID],
    'route 31' => ['GET', '/api/v1/admin/media/81jabcdefghjkmnpqrstvwxyz0/file', '/api/v1/admin/media/'.VALID_ULID.'/file'],
    'route 33' => ['GET', '/api/v1/institutes/'.VALID_ULID.'/content-library/class-subjects/not-a-ulid', '/api/v1/institutes/'.VALID_ULID.'/content-library/class-subjects/'.VALID_ULID],
    'route 34' => ['GET', '/api/v1/institutes/'.VALID_ULID.'/content-library/class-subjects/'.VALID_ULID.'/lessons/123', '/api/v1/institutes/'.VALID_ULID.'/content-library/class-subjects/'.VALID_ULID.'/lessons/'.VALID_ULID],
    'route 36' => ['GET', '/api/v1/institutes/'.VALID_ULID.'/my-classes/abc/curriculum', '/api/v1/institutes/'.VALID_ULID.'/my-classes/'.VALID_ULID.'/curriculum'],
]);

it('never reaches the role-change controller for a staff id that is not a ULID', function () {
    // Route 3 is a PATCH: an unmatched path meets only the SPA's GET fallback
    // (routes/web.php), so the router answers 405 instead of 404. Either way
    // no route, middleware or controller of the API runs.
    $this->patchJson('/api/v1/admin/content-staff/123')->assertStatus(405)->assertJsonPath('code', 'http.method_not_allowed');
    $this->patchJson('/api/v1/admin/content-staff/'.VALID_ULID)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
});
