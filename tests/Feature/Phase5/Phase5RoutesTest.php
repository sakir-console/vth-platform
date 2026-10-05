<?php

/*
| The Phase 5 route contract (spec §4.2, §7.1, §7.2): every new route
| T1–T16, O1, O2, P1, S1–S5, G1 and C1 by its pinned name, with method,
| URI, controller action (whose class and method exist, stub or real),
| middleware order, ability and throttle; both Phase 5 limiters, registered
| by AssessmentServiceProvider, with their pinned limits and keys; 404
| before any controller for parameters that are not ULIDs; and the shared
| plumbing (PrivateJson headers, the per-GET query allow-list). No test
| asserts that a stub answers 404: the owning slice takes the stub over.
| Middleware is read with $route->middleware(), so no controller is built.
*/

use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Http\Requests\Concerns\AllowsQueryKeys;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

const P5_ULID = '01jbcdefghjkmnpqrstvwxyz34';

const P5_BASE_MIDDLEWARE = ['api', 'auth:sanctum', 'account.active', 'account.locale', 'password.current'];

/**
 * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string|null}>
 */
function phase5Routes(): array
{
    $assessment = 'App\Modules\Assessment\Http\Controllers\\';
    $analytics = 'App\Modules\Analytics\Http\Controllers\\';
    $ti = 'api/v1/institutes/{institute}/my-classes/{instructorAssignment}';
    $sa = 'api/v1/institutes/{institute}/my-assessments';
    $i = 'api/v1/institutes/{institute}';

    // [name, method, uri, action, ability, throttle]
    return [
        'T1' => ['institutes.my-classes.insights.show', 'GET', "{$ti}/insights", "{$analytics}ClassInsightsController@show", 'institute:read', 'analytics-reads'],
        'T2' => ['institutes.my-classes.insights.students.show', 'GET', "{$ti}/insights/students/{enrollment}", "{$analytics}ClassInsightsController@student", 'institute:read', 'analytics-reads'],
        'T3' => ['institutes.my-classes.practice-sheets.show', 'GET', "{$ti}/misconceptions/{learningMisconception}/practice-sheet", "{$assessment}PracticeSheetController@show", 'institute:read', 'analytics-reads'],
        'T4' => ['institutes.my-classes.question-bank.index', 'GET', "{$ti}/question-bank", "{$assessment}QuestionBankController@index", 'institute:read', 'analytics-reads'],
        'T5' => ['institutes.my-classes.assessments.index', 'GET', "{$ti}/assessments", "{$assessment}TeacherAssessmentController@index", 'institute:read', 'analytics-reads'],
        'T6' => ['institutes.my-classes.assessments.store', 'POST', "{$ti}/assessments", "{$assessment}TeacherAssessmentController@store", 'institute:write', 'assessment-writes'],
        'T7' => ['institutes.my-classes.assessments.show', 'GET', "{$ti}/assessments/{assessment}", "{$assessment}TeacherAssessmentController@show", 'institute:read', 'analytics-reads'],
        'T8' => ['institutes.my-classes.assessments.update', 'PUT', "{$ti}/assessments/{assessment}", "{$assessment}TeacherAssessmentController@update", 'institute:write', 'assessment-writes'],
        'T9' => ['institutes.my-classes.assessments.publish', 'POST', "{$ti}/assessments/{assessment}/publish", "{$assessment}TeacherAssessmentController@publish", 'institute:write', 'assessment-writes'],
        'T10' => ['institutes.my-classes.assessments.close', 'POST', "{$ti}/assessments/{assessment}/close", "{$assessment}TeacherAssessmentController@close", 'institute:write', 'assessment-writes'],
        'T11' => ['institutes.my-classes.assessments.cancel', 'POST', "{$ti}/assessments/{assessment}/cancel", "{$assessment}TeacherAssessmentController@cancel", 'institute:write', 'assessment-writes'],
        'T12' => ['institutes.my-classes.assessments.results.show', 'GET', "{$ti}/assessments/{assessment}/results", "{$assessment}AssessmentResultsController@show", 'institute:read', 'analytics-reads'],
        'T13' => ['institutes.my-classes.assessments.paper-sheets.index', 'GET', "{$ti}/assessments/{assessment}/paper-sheets", "{$assessment}PaperSheetController@index", 'institute:read', 'analytics-reads'],
        'T14' => ['institutes.my-classes.assessments.paper-sheets.show', 'GET', "{$ti}/assessments/{assessment}/paper-sheets/{enrollment}", "{$assessment}PaperSheetController@show", 'institute:read', 'analytics-reads'],
        'T15' => ['institutes.my-classes.assessments.paper-sheets.update', 'PUT', "{$ti}/assessments/{assessment}/paper-sheets/{enrollment}", "{$assessment}PaperSheetController@update", 'institute:write', 'assessment-writes'],
        'T16' => ['institutes.my-classes.assessments.print', 'GET', "{$ti}/assessments/{assessment}/print", "{$assessment}TeacherAssessmentController@print", 'institute:read', 'analytics-reads'],
        'O1' => ['institutes.oversight.learning.show', 'GET', "{$i}/oversight/learning", "{$analytics}InstituteOverviewController@show", 'institute:read', 'analytics-reads'],
        'O2' => ['institutes.oversight.assessments.index', 'GET', "{$i}/oversight/assessments", "{$analytics}AssessmentOversightController@index", 'institute:read', 'analytics-reads'],
        'P1' => ['institutes.learning.practice-runs.store', 'POST', "{$i}/learning/class-subjects/{classSubject}/practice-runs", 'App\Modules\Learning\Http\Controllers\PracticeController@store', 'institute:write', 'learning-writes'],
        'S1' => ['institutes.my-assessments.index', 'GET', $sa, "{$assessment}StudentAssessmentController@index", 'institute:read', 'learning-reads'],
        'S2' => ['institutes.my-assessments.show', 'GET', "{$sa}/{assessment}", "{$assessment}StudentAssessmentController@show", 'institute:read', 'learning-reads'],
        'S3' => ['institutes.my-assessments.attempt.store', 'POST', "{$sa}/{assessment}/attempt", "{$assessment}StudentAssessmentController@start", 'institute:write', 'learning-writes'],
        'S4' => ['institutes.my-assessments.attempt.answers.store', 'POST', "{$sa}/{assessment}/attempt/answers", "{$assessment}StudentAssessmentController@answer", 'institute:write', 'learning-writes'],
        'S5' => ['institutes.my-assessments.attempt.submit', 'POST', "{$sa}/{assessment}/attempt/submit", "{$assessment}StudentAssessmentController@submit", 'institute:write', 'learning-writes'],
        'G1' => ['guardian.children.weekly-summary.show', 'GET', 'api/v1/guardian/children/{student}/weekly-summary', "{$analytics}GuardianWeeklyController@show", 'guardian:read', 'learning-reads'],
        'C1' => ['admin.misconceptions.index', 'GET', 'api/v1/admin/misconceptions', 'App\Modules\Content\Http\Controllers\MisconceptionCatalogueController@index', 'platform:read', null],
    ];
}

function phase5Route(string $name): RoutingRoute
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
function phase5Limits(string $limiter, User $user): array
{
    $request = Request::create('/api/v1/institutes/'.P5_ULID.'/my-assessments');
    $request->setUserResolver(fn () => $user);
    $limits = RateLimiter::limiter($limiter)($request);

    return is_array($limits) ? $limits : [$limits];
}

/**
 * A GET Form Request with the Phase 5 query allow-list, validated against a
 * query string.
 *
 * @param  list<string>  $allowed
 */
function phase5QueryRequest(string $query, array $allowed): FormRequest
{
    $request = new class extends FormRequest
    {
        use AllowsQueryKeys;

        /** @var list<string> */
        public array $allowed = [];

        public function rules(): array
        {
            return ['page' => ['sometimes', 'integer', 'min:1']];
        }

        public function after(): array
        {
            return $this->queryKeyChecks();
        }

        protected function allowedQueryKeys(): array
        {
            return $this->allowed;
        }
    };

    $source = Request::create('/api/v1/institutes/'.P5_ULID.'/oversight/assessments?'.$query);
    $request = $request::createFrom($source, $request);
    $request->allowed = $allowed;
    $request->setContainer(app())->setRedirector(app(Redirector::class));

    return $request;
}

dataset('phase 5 routes', fn () => phase5Routes());

it('registers the route with its method, URI, action, middleware, ability and throttle', function (string $name, string $method, string $uri, string $action, string $ability, ?string $throttle) {
    $route = phase5Route($name);
    [$class, $controllerMethod] = explode('@', $action);
    $expected = match (true) {
        str_starts_with($uri, 'api/v1/guardian/') => [...P5_BASE_MIDDLEWARE, "ability:{$ability}", 'guardian.child', "throttle:{$throttle}"],
        str_starts_with($uri, 'api/v1/admin/') => [...P5_BASE_MIDDLEWARE, "ability:{$ability}"],
        default => [...P5_BASE_MIDDLEWARE, 'institute.member', "ability:{$ability}", "throttle:{$throttle}"],
    };

    expect($route->methods())->toContain($method)
        ->and($route->uri())->toBe($uri)
        ->and($route->getActionName())->toBe($action)
        ->and(class_exists($class))->toBeTrue("{$class} does not exist")
        ->and(method_exists($class, $controllerMethod))->toBeTrue("{$action} does not exist")
        ->and($route->middleware())->toBe($expected);
})->with('phase 5 routes');

it('registers exactly the twenty-six Phase 5 routes', function () {
    $pinned = array_map(fn (array $route) => 'api.v1.'.$route[0], array_values(phase5Routes()));
    $pattern = '#^api/v1/(institutes/\{institute\}/(my-classes/\{instructorAssignment\}/(insights|misconceptions|question-bank|assessments)|my-assessments|oversight|learning/class-subjects/\{classSubject\}/practice-runs)|guardian/children/\{student\}/weekly-summary|admin/misconceptions)#';
    $registered = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => preg_match($pattern, $route->uri()) === 1)
        ->map(fn (RoutingRoute $route) => $route->getName())
        ->sort()
        ->values()
        ->all();

    expect($registered)->toBe(collect($pinned)->sort()->values()->all())
        ->and($registered)->toHaveCount(26);
});

it('throttles teacher and admin reads, teacher writes and the learner routes as pinned', function () {
    $throttles = collect(phase5Routes())->groupBy(fn (array $route) => $route[5] ?? 'none', true)->map(fn ($routes) => $routes->keys()->all())->all();

    expect($throttles)->toBe([
        'analytics-reads' => ['T1', 'T2', 'T3', 'T4', 'T5', 'T7', 'T12', 'T13', 'T14', 'T16', 'O1', 'O2'],
        'assessment-writes' => ['T6', 'T8', 'T9', 'T10', 'T11', 'T15'],
        'learning-writes' => ['P1', 'S3', 'S4', 'S5'],
        'learning-reads' => ['S1', 'S2', 'G1'],
        'none' => ['C1'],
    ]);
});

it('limits Phase 5 reads and writes per minute, keyed by the user id', function () {
    $user = new User;
    $user->forceFill(['id' => P5_ULID]);

    $reads = phase5Limits('analytics-reads', $user);
    $writes = phase5Limits('assessment-writes', $user);

    expect($reads)->toHaveCount(1)
        ->and($reads[0]->maxAttempts)->toBe(60)
        ->and($reads[0]->decaySeconds)->toBe(60)
        ->and($reads[0]->key)->toBe('analytics-reads:'.P5_ULID)
        ->and($writes)->toHaveCount(1)
        ->and($writes[0]->maxAttempts)->toBe(60)
        ->and($writes[0]->decaySeconds)->toBe(60)
        ->and($writes[0]->key)->toBe('assessment-writes:'.P5_ULID);

    config(['vth.analytics.reads_per_minute' => 7, 'vth.assessment.writes_per_minute' => 5]);

    expect(phase5Limits('analytics-reads', $user)[0]->maxAttempts)->toBe(7)
        ->and(phase5Limits('assessment-writes', $user)[0]->maxAttempts)->toBe(5);
});

it('registers both limiters and the two route patterns in AssessmentServiceProvider, after Learning and before Analytics', function () {
    $assessment = (string) file_get_contents(app_path('Modules/Assessment/AssessmentServiceProvider.php'));
    $analytics = (string) file_get_contents(app_path('Modules/Analytics/AnalyticsServiceProvider.php'));
    $providers = array_map(fn (string $class) => class_basename($class), require base_path('bootstrap/providers.php'));
    $learning = array_search('LearningServiceProvider', $providers, true);

    expect($assessment)->toContain("RateLimiter::for('analytics-reads'")
        ->and($assessment)->toContain("RateLimiter::for('assessment-writes'")
        ->and($assessment)->toContain("foreach (['assessment', 'learningMisconception'] as \$parameter)")
        ->and($analytics)->not->toContain('RateLimiter')
        ->and($learning)->toBeInt()
        ->and(array_slice($providers, $learning + 1))->toBe(['AssessmentServiceProvider', 'AnalyticsServiceProvider'])
        ->and(Route::getPatterns())->toHaveKeys(['assessment', 'learningMisconception', 'instructorAssignment', 'enrollment', 'institute', 'student', 'classSubject']);
});

it('never reaches middleware or a controller for parameters that are not ULIDs', function (string $method, string $invalid, string $valid) {
    // A GET answers 404. A POST or PUT path that matches no route meets only the SPA's
    // GET fallback (routes/web.php), so the router answers 405 instead; either way no
    // Phase 5 middleware or controller runs.
    $method === 'GET'
        ? $this->json($method, $invalid)->assertNotFound()->assertJsonPath('code', 'resource.not_found')
        : $this->json($method, $invalid)->assertStatus(405)->assertJsonPath('code', 'http.method_not_allowed');
    $this->json($method, $valid)->assertUnauthorized()->assertJsonPath('code', 'auth.unauthenticated');
})->with([
    'T1 assignment' => ['GET', '/api/v1/institutes/'.P5_ULID.'/my-classes/not-a-ulid/insights', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/insights'],
    'T2 enrollment' => ['GET', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/insights/students/123', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/insights/students/'.P5_ULID],
    'T3 misconception' => ['GET', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/misconceptions/01JBCDEFGHJKMNPQRSTVWXYZIL/practice-sheet', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/misconceptions/'.P5_ULID.'/practice-sheet'],
    'T7 assessment' => ['GET', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/x', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/'.P5_ULID],
    'T8 assessment' => ['PUT', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/81jbcdefghjkmnpqrstvwxyz34', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/'.P5_ULID],
    'T14 enrollment' => ['GET', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/'.P5_ULID.'/paper-sheets/nope', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/'.P5_ULID.'/paper-sheets/'.P5_ULID],
    'T15 enrollment' => ['PUT', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/'.P5_ULID.'/paper-sheets/'.P5_ULID.'0', '/api/v1/institutes/'.P5_ULID.'/my-classes/'.P5_ULID.'/assessments/'.P5_ULID.'/paper-sheets/'.P5_ULID],
    'O1 institute' => ['GET', '/api/v1/institutes/abc/oversight/learning', '/api/v1/institutes/'.P5_ULID.'/oversight/learning'],
    'P1 class subject' => ['POST', '/api/v1/institutes/'.P5_ULID.'/learning/class-subjects/123/practice-runs', '/api/v1/institutes/'.P5_ULID.'/learning/class-subjects/'.P5_ULID.'/practice-runs'],
    'S2 assessment' => ['GET', '/api/v1/institutes/'.P5_ULID.'/my-assessments/not-a-ulid', '/api/v1/institutes/'.P5_ULID.'/my-assessments/'.P5_ULID],
    'S4 assessment' => ['POST', '/api/v1/institutes/'.P5_ULID.'/my-assessments/abc/attempt/answers', '/api/v1/institutes/'.P5_ULID.'/my-assessments/'.P5_ULID.'/attempt/answers'],
    'G1 student' => ['GET', '/api/v1/guardian/children/123/weekly-summary', '/api/v1/guardian/children/'.P5_ULID.'/weekly-summary'],
]);

it('sends Phase 5 JSON privately, with the replay header only when given', function () {
    $plain = PrivateJson::respond(['a' => 1]);
    $created = PrivateJson::respond(['a' => 1], 201, false);
    $replayed = PrivateJson::respond(['a' => 1], 200, true);
    $page = PrivateJson::page([['a' => 1]], ['current_page' => 1], ['filters' => []]);

    expect($plain->getData(true))->toBe(['data' => ['a' => 1]])
        ->and($plain->headers->get('Cache-Control'))->toContain('no-store')
        ->and($plain->headers->get('Cache-Control'))->toContain('private')
        ->and($plain->headers->get('Pragma'))->toBe('no-cache')
        ->and($plain->headers->has('Idempotent-Replayed'))->toBeFalse()
        ->and($created->getStatusCode())->toBe(201)
        ->and($created->headers->get('Idempotent-Replayed'))->toBe('false')
        ->and($replayed->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and($page->getData(true))->toBe(['data' => [['a' => 1]], 'meta' => ['current_page' => 1], 'filters' => []])
        ->and($page->headers->get('Pragma'))->toBe('no-cache');
});

it('refuses every query key a Phase 5 GET does not list, at that key', function () {
    phase5QueryRequest('page=2', ['page', 'per_page'])->validateResolved();
    phase5QueryRequest('', [])->validateResolved();

    foreach (['sort=name', 'order=desc', 'institute_id='.P5_ULID, 'student_user_id='.P5_ULID, 'enrollment_id='.P5_ULID, 'anything=1'] as $query) {
        $key = explode('=', $query)[0];

        try {
            phase5QueryRequest("page=1&{$query}", ['page', 'per_page'])->validateResolved();
            $this->fail("{$key} was accepted");
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toBe([$key])
                ->and($exception->errors()[$key][0])->toBe(Validator::make([$key => 'x'], [$key => 'prohibited'])->errors()->first($key));
        }
    }

    try {
        phase5QueryRequest('page=1', [])->validateResolved();
        $this->fail('page was accepted by a GET that takes no query key');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe(['page']);
    }
});
