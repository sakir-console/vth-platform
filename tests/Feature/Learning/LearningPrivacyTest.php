<?php

/*
| Learner privacy (Phase 4, spec §3.4, §4.3, §8.1, D-157, D-165, D-196):
| learner writes leave no audit rows; learner tables hold no free text
| (ids, enums, numbers, dates, booleans, keys and the `arrangement` digit
| list only); every learner JSON response is no-store; no learner or
| guardian response names another child or their rewards, and none ranks
| or compares children; instructors and admins reach no learner data.
*/

require_once __DIR__.'/LearnerRouteHelpers.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const P4_LEARNER_TABLES = [
    'learning_profiles', 'learning_remediations', 'learning_runs', 'learning_run_questions', 'learning_responses', 'learning_confusions',
    'learning_concept_evidence', 'learning_concept_mastery', 'learning_remediation_steps', 'learning_star_events', 'learning_badge_awards',
];

/**
 * The only string columns that are not ids or keys (char 26 / char 36):
 * short enum values, the lesson target and the arrangement digit list.
 */
const P4_LEARNER_STRINGS = [
    'learning_remediations' => ['origin_content_anchor', 'status', 'resolution', 'current_action'],
    'learning_runs' => ['content_anchor', 'kind', 'mode', 'status', 'outcome', 'closed_reason', 'current_variant', 'open_target'],
    'learning_run_questions' => ['question_type'],
    'learning_responses' => ['question_type', 'arrangement'],
    'learning_confusions' => ['trigger_kind', 'from_variant', 'to_variant'],
    'learning_concept_evidence' => ['source', 'from_state', 'to_state'],
    'learning_concept_mastery' => ['state'],
    'learning_remediation_steps' => ['outcome'],
    'learning_star_events' => ['reason'],
    'learning_badge_awards' => ['badge_key', 'instance_scope'],
];

beforeEach(function () {
    Storage::fake('content_media');
    $this->w = p4RouteWorld();
});

/**
 * Every key of a decoded JSON body, recursively.
 *
 * @param  array<mixed>  $json
 * @return list<string>
 */
function p4Keys(array $json): array
{
    $keys = [];

    foreach ($json as $key => $value) {
        if (is_string($key)) {
            $keys[] = $key;
        }

        if (is_array($value)) {
            $keys = [...$keys, ...p4Keys($value)];
        }
    }

    return $keys;
}

/**
 * A lesson round answered right by a student of the world's class: stars
 * for the answers and the finished lesson.
 *
 * @param  array<string, mixed>  $world
 */
function p4EarnStars(mixed $test, array $world): string
{
    $runId = p4OpenRound($test, $world);
    p4AnswerRound($test, $world, $runId);

    return $runId;
}

it('writes no audit rows for learner writes, stars or badges', function () {
    $w = $this->w;
    $before = AuditLog::query()->count();

    p4StartReview($this, $w, $w['B'])->assertCreated();
    p4EarnStars($this, $w);
    p4Confuse($this, $w, $w['run'], 'primary')->assertOk();
    p4WalkStep($this, $w, $w['walk'])->assertCreated();
    p4LeaveWalk($this, $w, $w['walk'])->assertOk();

    expect(DB::table('learning_star_events')->count())->toBeGreaterThan(0)
        ->and(DB::table('learning_badge_awards')->count())->toBeGreaterThan(0)
        ->and(AuditLog::query()->count())->toBe($before)
        ->and(AuditLog::query()->where('event', 'like', 'learning%')->count())->toBe(0);
});

it('keeps no free text in learner tables', function () {
    $columns = DB::table('information_schema.columns')
        ->where('table_schema', DB::getDatabaseName())
        ->whereIn('table_name', P4_LEARNER_TABLES)
        ->get(['table_name as t', 'column_name as c', 'data_type as type', 'character_maximum_length as length']);
    $strings = [];

    foreach ($columns as $column) {
        expect(in_array($column->type, ['char', 'varchar', 'tinyint', 'smallint', 'int', 'bigint', 'date', 'timestamp'], true))
            ->toBeTrue("{$column->t}.{$column->c} is {$column->type}");

        if ($column->type === 'char') {
            expect(in_array((int) $column->length, [26, 36], true))->toBeTrue("{$column->t}.{$column->c} is char({$column->length})");
        }

        if ($column->type === 'varchar') {
            expect((int) $column->length)->toBeLessThanOrEqual(40, "{$column->t}.{$column->c}");
            $strings[$column->t][] = $column->c;
        }
    }

    ksort($strings);
    $expected = P4_LEARNER_STRINGS;
    ksort($expected);
    expect(array_map(fn (array $names): array => collect($names)->sort()->values()->all(), $strings))
        ->toBe(array_map(fn (array $names): array => collect($names)->sort()->values()->all(), $expected));
});

it('sends no-store headers on every learner JSON response', function () {
    $w = $this->w;
    $guardian = guardianUser();
    guardianLinkFor($guardian, $w['student'], $w['institute']);
    $routes = p4MatrixRoutes($w);

    foreach (array_keys($routes) as $route) {
        if ($route === 'L10') {
            continue;
        }

        $response = p4MatrixSend($this, $route === 'L15' ? $guardian : $w['student'], $routes[$route]);
        expect($response->getStatusCode())->toBeLessThan(300, "{$route}: ".substr((string) $response->getContent(), 0, 200))
            ->and(str_contains((string) $response->headers->get('Cache-Control'), 'no-store'))->toBeTrue($route)
            ->and(str_contains((string) $response->headers->get('Cache-Control'), 'private'))->toBeTrue($route)
            ->and($response->headers->get('Pragma'))->toBe('no-cache', $route);
    }

});

it('never shows another child\'s name or rewards, and never ranks children', function () {
    $w = $this->w;
    DB::table('users')->where('id', $w['student']->id)->update(['display_name' => 'রাফি আহমেদ']);
    $other = studentMemberOf($w['institute'], 'sp4classmate', ['display_name' => 'নীলা সুলতানা']);
    enrollmentFor($w['section'], membershipOf($other, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active]);
    learnerFor($other);
    $theirs = [...$w, 'student' => $other];

    p4EarnStars($this, $w);
    p4EarnStars($this, $theirs);
    $sum = fn (string $id): int => (int) DB::table('learning_star_events')->where('student_user_id', $id)->sum('amount');
    expect($sum($w['student']->id))->toBeGreaterThan(0)->and($sum($other->id))->toBeGreaterThan(0);

    $guardian = guardianUser();
    guardianLinkFor($guardian, $w['student'], $w['institute']);
    $bodies = [
        'home' => p4Home($this, $w)->assertOk()->assertJsonPath('data.rewards.stars_total', $sum($w['student']->id))->json(),
        'subject' => p4Subject($this, $w)->assertOk()->json(),
        'progress' => p4Progress($this, $w)->assertOk()->json(),
        'rewards' => p4Rewards($this, $w)->assertOk()->assertJsonPath('data.stars.total', $sum($w['student']->id))->json(),
        'guardian' => p4GuardianCard($this, $guardian, $w['student'])->assertOk()->json(),
    ];
    $otherRuns = DB::table('learning_runs')->where('student_user_id', $other->id)->pluck('id')->all();

    foreach ($bodies as $name => $body) {
        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        expect(str_contains($json, 'নীলা সুলতানা') || str_contains($json, $other->id))->toBeFalse($name);

        foreach ($otherRuns as $runId) {
            expect(str_contains($json, $runId))->toBeFalse($name);
        }

        foreach (p4Keys($body) as $key) {
            expect(preg_match('/rank|leader|percentile|position_in_class|class_position|compar|peer|classmate|average/i', $key))->toBe(0, "{$name}: {$key}");
        }
    }

    // The classmate sees only their own total.
    p4Rewards($this, $theirs)->assertOk()->assertJsonPath('data.stars.total', $sum($other->id));
    expect(json_encode(p4Home($this, $theirs)->json(), JSON_UNESCAPED_UNICODE))->not->toContain('রাফি আহমেদ');
});

it('lets instructors and admins reach no learner data', function () {
    $w = $this->w;
    $runId = p4EarnStars($this, $w);
    [$teacher, $membership] = instructorMember($w['institute']);
    $assignment = assignmentFor($w['section'], $w['classSubject'], $membership, $w['admin'], ['status' => InstructorAssignmentStatus::Active]);
    $learnerIds = [$runId, $w['run'], $w['walk'], ...DB::table('learning_star_events')->pluck('id')->all()];

    $views = [
        [$w['admin'], institutePath($w['institute'], '/memberships')],
        [$w['admin'], institutePath($w['institute'], "/class-sections/{$w['section']->id}/enrollments")],
        [$w['admin'], institutePath($w['institute'], "/enrollments/{$w['enrollment']->id}")],
        [$teacher, institutePath($w['institute'], "/my-classes/{$assignment->id}/students")],
        [$teacher, institutePath($w['institute'], "/my-classes/{$assignment->id}/curriculum")],
    ];

    foreach ($views as [$viewer, $path]) {
        $body = actAs($this, $viewer)->getJson($path)->assertOk()->json();
        $json = (string) json_encode($body);

        foreach ($learnerIds as $id) {
            expect(str_contains($json, $id))->toBeFalse($path);
        }

        foreach (p4Keys($body) as $key) {
            expect(preg_match('/^stars?$|^star_|_stars?$|badge|streak|mastery|learning_run|remediation|evidence/i', $key))->toBe(0, "{$path}: {$key}");
        }
    }

    foreach ([$teacher, $w['admin']] as $viewer) {
        p4MatrixSend($this, $viewer, p4MatrixRoutes($w)['L6'])->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    }
});
