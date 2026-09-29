<?php

/*
| The sixteen learner routes (Phase 4, spec §8.2) as requests against a
| walk world's records, for the authorization matrix, the feature gate
| and the privacy tests, and a sender for any actor (session, token or
| guest).
*/

require_once __DIR__.'/RemediationHelpers.php';

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Models\ContentCheckQuestion;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

if (! function_exists('p4MatrixRoutes')) {
    define('P4_MATRIX_READS', ['L1', 'L3', 'L16']);
    define('P4_MATRIX_RECORDS', ['L2', 'L6', 'L10', 'L12']);
    define('P4_MATRIX_WRITES', ['L4', 'L5', 'L7', 'L8', 'L9', 'L11', 'L13', 'L14']);
    define('P4_MATRIX_GUARDIAN', ['L15']);

    /**
     * The walk world with the records the routes name: an image block in A's
     * lesson (L10), a raw open run on A's lesson with a drawn question (L6–L9),
     * a raw active walk for C (L12–L14), and B due for a refresher (L5). The
     * world's own lesson stays free for L4. Call Storage::fake('content_media') first.
     *
     * @return array<string, mixed>
     */
    function p4RouteWorld(): array
    {
        $w = p4WalkWorld();
        p4DueConcept($w, $w['B']);

        $image = mediaAssetFor($w['author'], MediaKind::Image);
        Storage::disk('content_media')->put($image->storage_path, 'webp-bytes');
        $block = blockFor($w['aVersion'], BlockType::Image, Variant::Primary, 2, ['decorative' => false], ['image_media_id' => $image->id, 'image_media_kind' => 'image']);
        blockTranslationFor($block, 'bn', ['alt' => 'তিন সারি আম']);

        // The student's own records, written raw on A's lesson (so the world's lesson stays free to start), for the
        // cells that read or write them.
        $run = learningRunFor($w, ['status' => 'checking', 'round_number' => 1, 'content_id' => $w['aContent']->id, 'content_anchor' => 'concept', 'content_version_id' => $w['aVersion']->id]);
        $question = DB::table('content_check_questions')->where('content_version_id', $w['aVersion']->id)->orderBy('position')->first();
        $drawn = runQuestionFor($run, ContentCheckQuestion::query()->findOrFail($question->id));
        $walk = remediationFor($w, ['root_learning_concept_id' => $w['C'], 'current_learning_concept_id' => $w['B']]);

        return [...$w, 'run' => $run->id, 'runQuestion' => $drawn->id, 'media' => $image->id, 'walk' => $walk->id];
    }

    /**
     * The request of each route L1–L16 against the world's records, with a
     * body the student's own request would pass validation with.
     *
     * @param  array<string, mixed>  $w
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    function p4MatrixRoutes(array $w): array
    {
        $cs = $w['classSubject']->id;

        return [
            'L1' => ['GET', p4Path($w), []],
            'L2' => ['GET', p4Path($w, "/class-subjects/{$cs}"), []],
            'L3' => ['GET', p4Path($w, '/progress'), []],
            'L4' => ['POST', p4Path($w, "/class-subjects/{$cs}/lessons/{$w['content']->id}/runs"), ['request_key' => learningKey()]],
            'L5' => ['POST', p4Path($w, "/class-subjects/{$cs}/reviews"), ['request_key' => learningKey(), 'learning_concept_id' => $w['B']]],
            'L6' => ['GET', p4Path($w, "/runs/{$w['run']}"), []],
            'L7' => ['POST', p4Path($w, "/runs/{$w['run']}/confusions"), ['request_key' => learningKey(), 'from_variant' => 'primary']],
            'L8' => ['POST', p4Path($w, "/runs/{$w['run']}/checks"), ['request_key' => learningKey(), 'round_number' => 1]],
            'L9' => ['POST', p4Path($w, "/runs/{$w['run']}/answers"), ['request_key' => learningKey(), 'run_question_id' => $w['runQuestion'], 'option_key' => 1]],
            'L10' => ['GET', p4Path($w, "/runs/{$w['run']}/media/{$w['media']}"), []],
            'L11' => ['POST', p4Path($w, "/class-subjects/{$cs}/remediations"), ['request_key' => learningKey(), 'learning_concept_id' => $w['C']]],
            'L12' => ['GET', p4Path($w, "/remediations/{$w['walk']}"), []],
            'L13' => ['POST', p4Path($w, "/remediations/{$w['walk']}/runs"), ['request_key' => learningKey()]],
            'L14' => ['POST', p4Path($w, "/remediations/{$w['walk']}/leave"), ['request_key' => learningKey()]],
            'L15' => ['GET', '/api/v1/guardian/children/'.$w['student']->id.'/learning', []],
            'L16' => ['GET', p4Path($w, '/rewards'), []],
        ];
    }

    /**
     * Sends one request as a user with a session, with an API token, or as
     * nobody.
     *
     * @param  array{0: string, 1: string, 2: array<string, mixed>}  $route
     */
    function p4MatrixSend(mixed $test, User|string|null $actor, array $route): TestResponse
    {
        [$method, $uri, $body] = $route;
        app('auth')->forgetGuards();

        if ($actor instanceof User) {
            $test->withoutToken();
            actAs($test, $actor->refresh());
        } elseif (is_string($actor)) {
            $test->withToken($actor);
        } else {
            $test->withoutToken();
        }

        return $method === 'GET' && str_contains($uri, '/media/') ? $test->get($uri, ['Accept' => 'application/json']) : $test->json($method, $uri, $body);
    }

    /**
     * The expected [status, code] of each route from the §4.4 columns; a
     * column left out is not checked for that actor ("—").
     *
     * @param  array{reads?: array{0: int, 1: string|null}, records?: array{0: int, 1: string|null}, writes?: array{0: int, 1: string|null}, guardian?: array{0: int, 1: string|null}}  $columns
     * @return array<string, array{0: int, 1: string|null}>
     */
    function p4MatrixExpectations(array $columns): array
    {
        $expected = [];

        foreach (['reads' => P4_MATRIX_READS, 'records' => P4_MATRIX_RECORDS, 'writes' => P4_MATRIX_WRITES, 'guardian' => P4_MATRIX_GUARDIAN] as $column => $routes) {
            if (isset($columns[$column])) {
                foreach ($routes as $route) {
                    $expected[$route] = $columns[$column];
                }
            }
        }

        return $expected;
    }

    /**
     * Checks every expected route for the actor; also the `feature` of a
     * paused feature.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, array{0: int, 1: string|null}>  $expected
     */
    function p4MatrixCheck(mixed $test, array $w, User|string|null $actor, array $expected, string $label): void
    {
        $routes = p4MatrixRoutes($w);

        foreach ($expected as $route => [$status, $code]) {
            $response = p4MatrixSend($test, $actor, $routes[$route]);
            expect($response->getStatusCode())->toBe($status, "{$route} as {$label}: expected {$status}, got {$response->getStatusCode()} ".substr((string) $response->getContent(), 0, 300));

            if ($code !== null) {
                expect($response->json('code'))->toBe($code, "{$route} as {$label}");
            }

            if ($code === 'institute.feature_disabled') {
                expect($response->json('feature'))->toBe('learning', "{$route} as {$label}");
            }
        }
    }

    /**
     * A signed-in token of a user by identifier and login mode.
     *
     * @param  list<string>  $abilities
     */
    function p4MatrixToken(mixed $test, string $identifier, string $mode, array $abilities): string
    {
        app('auth')->forgetGuards();

        return $test->withoutToken()
            ->postJson('/api/v1/auth/tokens', [...signInPayload($identifier, null, $mode), 'device_name' => 'Phone', 'abilities' => $abilities])
            ->assertCreated()
            ->json('data.token');
    }
}
