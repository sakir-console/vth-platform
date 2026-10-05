<?php

/*
| The Phase 4 route contract (spec §4.2, §8.1, §8.2): every learner route
| L1–L16 by its pinned name, with method, URI, controller action (whose
| class and method exist, stub or real), middleware order, ability and
| throttle; the two learner limiters with their pinned limits and keys;
| and 404 for parameters that are not ULIDs. Middleware is read with
| $route->middleware(), so no controller is built.
*/

use App\Modules\IdentityAccess\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

const P4_ULID = '01jbcdefghjkmnpqrstvwxyz12';

const P4_BASE_MIDDLEWARE = ['api', 'auth:sanctum', 'account.active', 'account.locale', 'password.current'];

/**
 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}>
 */
function phase4Routes(): array
{
    $c = 'App\Modules\Learning\Http\Controllers\\';
    $i = 'api/v1/institutes/{institute}/learning';

    // [name, method, uri, action, ability, throttle]
    return [
        'L1' => ['institutes.learning.show', 'GET', $i, "{$c}LearningHomeController@show", 'institute:read', 'learning-reads'],
        'L2' => ['institutes.learning.subjects.show', 'GET', "{$i}/class-subjects/{classSubject}", "{$c}LearnerSubjectController@show", 'institute:read', 'learning-reads'],
        'L3' => ['institutes.learning.progress.show', 'GET', "{$i}/progress", "{$c}LearningProgressController@show", 'institute:read', 'learning-reads'],
        'L4' => ['institutes.learning.lessons.runs.store', 'POST', "{$i}/class-subjects/{classSubject}/lessons/{content}/runs", "{$c}LearningRunController@startLesson", 'institute:write', 'learning-writes'],
        'L5' => ['institutes.learning.reviews.store', 'POST', "{$i}/class-subjects/{classSubject}/reviews", "{$c}LearningRunController@startReview", 'institute:write', 'learning-writes'],
        'L6' => ['institutes.learning.runs.show', 'GET', "{$i}/runs/{learningRun}", "{$c}LearningRunController@show", 'institute:read', 'learning-reads'],
        'L7' => ['institutes.learning.runs.confusions.store', 'POST', "{$i}/runs/{learningRun}/confusions", "{$c}LearningRunController@confusion", 'institute:write', 'learning-writes'],
        'L8' => ['institutes.learning.runs.checks.store', 'POST', "{$i}/runs/{learningRun}/checks", "{$c}LearningRunController@check", 'institute:write', 'learning-writes'],
        'L9' => ['institutes.learning.runs.answers.store', 'POST', "{$i}/runs/{learningRun}/answers", "{$c}LearningRunController@answer", 'institute:write', 'learning-writes'],
        'L10' => ['institutes.learning.runs.media', 'GET', "{$i}/runs/{learningRun}/media/{mediaAsset}", "{$c}LearnerMediaController@show", 'institute:read', 'content-media-streams'],
        'L11' => ['institutes.learning.remediations.store', 'POST', "{$i}/class-subjects/{classSubject}/remediations", "{$c}RemediationController@store", 'institute:write', 'learning-writes'],
        'L12' => ['institutes.learning.remediations.show', 'GET', "{$i}/remediations/{learningRemediation}", "{$c}RemediationController@show", 'institute:read', 'learning-reads'],
        'L13' => ['institutes.learning.remediations.runs.store', 'POST', "{$i}/remediations/{learningRemediation}/runs", "{$c}RemediationController@startStep", 'institute:write', 'learning-writes'],
        'L14' => ['institutes.learning.remediations.leave', 'POST', "{$i}/remediations/{learningRemediation}/leave", "{$c}RemediationController@leave", 'institute:write', 'learning-writes'],
        'L15' => ['guardian.children.learning.show', 'GET', 'api/v1/guardian/children/{student}/learning', "{$c}GuardianChildLearningController@show", 'guardian:read', 'learning-reads'],
        'L16' => ['institutes.learning.rewards.show', 'GET', "{$i}/rewards", "{$c}LearnerRewardsController@show", 'institute:read', 'learning-reads'],
    ];
}

function phase4Route(string $name): RoutingRoute
{
    $route = Route::getRoutes()->getByName('api.v1.'.$name);
    expect($route)->toBeInstanceOf(RoutingRoute::class, "Route api.v1.{$name} is not registered.");

    return $route;
}

/**
 * The limits a named limiter gives a signed-in user.
 *
 * @return list<Limit>
 */
function phase4Limits(string $limiter, User $user): array
{
    $request = Request::create('/api/v1/institutes/'.P4_ULID.'/learning');
    $request->setUserResolver(fn () => $user);
    $limits = RateLimiter::limiter($limiter)($request);

    return is_array($limits) ? $limits : [$limits];
}

dataset('phase 4 routes', fn () => phase4Routes());

it('registers the route with its method, URI, action, middleware, ability and throttle', function (string $name, string $method, string $uri, string $action, string $ability, string $throttle) {
    $route = phase4Route($name);
    $middleware = $route->middleware();
    [$class, $controllerMethod] = explode('@', $action);
    $guardian = str_starts_with($uri, 'api/v1/guardian/');
    $expected = [...P4_BASE_MIDDLEWARE, ...($guardian ? ["ability:{$ability}", 'guardian.child'] : ['institute.member', "ability:{$ability}"]), "throttle:{$throttle}"];

    expect($route->methods())->toContain($method)
        ->and($route->uri())->toBe($uri)
        ->and($route->getActionName())->toBe($action)
        ->and(class_exists($class))->toBeTrue("{$class} does not exist")
        ->and(method_exists($class, $controllerMethod))->toBeTrue("{$action} does not exist")
        ->and($middleware)->toBe($expected);
})->with('phase 4 routes');

it('registers exactly the sixteen pinned learner routes', function () {
    $pinned = array_map(fn (array $route) => 'api.v1.'.$route[0], array_values(phase4Routes()));
    $registered = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => preg_match('#^api/v1/(institutes/\{institute\}/learning|guardian/children/\{student\}/learning)#', $route->uri()) === 1)
        // The one Phase 5 route under /learning (P1) is pinned by Phase5RoutesTest (C36).
        ->reject(fn (RoutingRoute $route) => $route->getName() === 'api.v1.institutes.learning.practice-runs.store')
        ->map(fn (RoutingRoute $route) => $route->getName())
        ->sort()
        ->values()
        ->all();

    expect($registered)->toBe(collect($pinned)->sort()->values()->all())
        ->and($registered)->toHaveCount(16);
});

it('throttles the eight writes, seven reads and the media stream as pinned', function () {
    $throttles = collect(phase4Routes())->groupBy(fn (array $route) => $route[5], true)->map(fn ($routes) => $routes->keys()->all())->all();

    expect($throttles)->toBe([
        'learning-reads' => ['L1', 'L2', 'L3', 'L6', 'L12', 'L15', 'L16'],
        'learning-writes' => ['L4', 'L5', 'L7', 'L8', 'L9', 'L11', 'L13', 'L14'],
        'content-media-streams' => ['L10'],
    ]);
});

it('limits writes per minute and per day and reads per minute, keyed by the user id', function () {
    $user = new User;
    $user->forceFill(['id' => P4_ULID]);

    $writes = phase4Limits('learning-writes', $user);
    $reads = phase4Limits('learning-reads', $user);

    expect($writes)->toHaveCount(2)
        ->and($writes[0]->maxAttempts)->toBe(120)
        ->and($writes[0]->decaySeconds)->toBe(60)
        ->and($writes[0]->key)->toBe('learning-writes:'.P4_ULID)
        ->and($writes[1]->maxAttempts)->toBe(3000)
        ->and($writes[1]->decaySeconds)->toBe(86400)
        ->and($writes[1]->key)->toBe('learning-writes-day:'.P4_ULID)
        ->and($reads)->toHaveCount(1)
        ->and($reads[0]->maxAttempts)->toBe(240)
        ->and($reads[0]->decaySeconds)->toBe(60)
        ->and($reads[0]->key)->toBe('learning-reads:'.P4_ULID);

    config(['vth.learning.writes_per_minute' => 2, 'vth.learning.writes_per_day' => 5, 'vth.learning.reads_per_minute' => 7]);

    expect(phase4Limits('learning-writes', $user)[0]->maxAttempts)->toBe(2)
        ->and(phase4Limits('learning-writes', $user)[1]->maxAttempts)->toBe(5)
        ->and(phase4Limits('learning-reads', $user)[0]->maxAttempts)->toBe(7);
});

it('never reaches middleware or a controller for parameters that are not ULIDs', function (string $method, string $invalid, string $valid) {
    // A GET answers 404. A POST path that matches no route meets only the SPA's GET
    // fallback (routes/web.php), so the router answers 405 instead; either way no
    // learner middleware or controller runs.
    $method === 'GET'
        ? $this->json($method, $invalid)->assertNotFound()->assertJsonPath('code', 'resource.not_found')
        : $this->json($method, $invalid)->assertStatus(405)->assertJsonPath('code', 'http.method_not_allowed');
    $this->json($method, $valid)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    'L1 institute' => ['GET', '/api/v1/institutes/not-a-ulid/learning', '/api/v1/institutes/'.P4_ULID.'/learning'],
    'L2 class subject' => ['GET', '/api/v1/institutes/'.P4_ULID.'/learning/class-subjects/123', '/api/v1/institutes/'.P4_ULID.'/learning/class-subjects/'.P4_ULID],
    'L4 content' => ['POST', '/api/v1/institutes/'.P4_ULID.'/learning/class-subjects/'.P4_ULID.'/lessons/x/runs', '/api/v1/institutes/'.P4_ULID.'/learning/class-subjects/'.P4_ULID.'/lessons/'.P4_ULID.'/runs'],
    'L6 run' => ['GET', '/api/v1/institutes/'.P4_ULID.'/learning/runs/01JBCDEFGHJKMNPQRSTVWXYZIL', '/api/v1/institutes/'.P4_ULID.'/learning/runs/'.P4_ULID],
    'L9 run' => ['POST', '/api/v1/institutes/'.P4_ULID.'/learning/runs/81jbcdefghjkmnpqrstvwxyz12/answers', '/api/v1/institutes/'.P4_ULID.'/learning/runs/'.P4_ULID.'/answers'],
    'L10 media' => ['GET', '/api/v1/institutes/'.P4_ULID.'/learning/runs/'.P4_ULID.'/media/nope', '/api/v1/institutes/'.P4_ULID.'/learning/runs/'.P4_ULID.'/media/'.P4_ULID],
    'L12 remediation' => ['GET', '/api/v1/institutes/'.P4_ULID.'/learning/remediations/abc', '/api/v1/institutes/'.P4_ULID.'/learning/remediations/'.P4_ULID],
    'L14 remediation' => ['POST', '/api/v1/institutes/'.P4_ULID.'/learning/remediations/'.P4_ULID.'0/leave', '/api/v1/institutes/'.P4_ULID.'/learning/remediations/'.P4_ULID.'/leave'],
    'L15 student' => ['GET', '/api/v1/guardian/children/123/learning', '/api/v1/guardian/children/'.P4_ULID.'/learning'],
]);
