<?php

/*
| The `learning` feature gate and the learner rate limits (Phase 4, spec
| §4.1, §4.2, §7.6, §8.1, D-156): off by default at a new institute (every
| learner route 403 institute.feature_disabled with `feature: learning`),
| enabled by a Global Admin through the existing features endpoint, paused
| again with the data kept and the guardian's card showing `paused`; and
| the per-minute and per-day write limits and the read limit, refusing with
| 429 http.rate_limited and writing nothing, per user.
*/

require_once __DIR__.'/LearnerRouteHelpers.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\Institute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('content_media');
});

/**
 * Toggles `learning` through the Global Admin's features endpoint.
 */
function p4ToggleLearning(mixed $test, Institute $institute, User $globalAdmin, bool $enabled): TestResponse
{
    actAs($test, $globalAdmin);
    $path = "/api/v1/admin/institutes/{$institute->id}/features";
    $version = collect($test->getJson($path)->assertOk()->json('data'))->firstWhere('key', 'learning')['version'];

    return $test->putJson("{$path}/learning", ['enabled' => $enabled, 'version' => $version, ...($enabled ? [] : ['reason' => 'Paused while the data rule is reviewed.'])]);
}

it('keeps learning off at a new institute until a Global Admin enables it, and keeps the data when it is paused again', function () {
    $w = p4RouteWorld();
    DB::table('institute_feature_states')->where('institute_id', $w['institute']->id)->where('feature_key', 'learning')->delete();
    $global = globalAdmin('ga@example.com');
    $routes = array_diff(array_keys(p4MatrixRoutes($w)), P4_MATRIX_GUARDIAN);

    // Default off: every learner route 403 institute.feature_disabled with feature learning.
    p4MatrixCheck($this, $w, $w['student'], array_fill_keys($routes, [403, 'institute.feature_disabled']), 'default');
    actAs($this, $global)->getJson("/api/v1/admin/institutes/{$w['institute']->id}/features")->assertOk()
        ->assertJsonFragment(['key' => 'learning', 'enabled' => false, 'default_enabled' => false]);

    // Enabled by the Global Admin: the student's reads answer 200.
    p4ToggleLearning($this, $w['institute'], $global, true)->assertOk();
    foreach (['L1', 'L2', 'L3', 'L6', 'L10', 'L12', 'L16'] as $route) {
        p4MatrixSend($this, $w['student'], p4MatrixRoutes($w)[$route])->assertOk();
    }
    $runId = p4StartLesson($this, $w)->assertCreated()->json('data.id');
    $rows = [DB::table('learning_runs')->count(), DB::table('learning_remediations')->count(), DB::table('learning_concept_mastery')->count()];

    // Disabled again: 403 with the data kept, and the guardian's card shows paused.
    $guardian = guardianUser();
    guardianLinkFor($guardian, $w['student'], $w['institute']);
    p4ToggleLearning($this, $w['institute'], $global, false)->assertOk();
    p4MatrixCheck($this, $w, $w['student'], array_fill_keys($routes, [403, 'institute.feature_disabled']), 'paused');
    p4ShowRun($this, $w, $runId)->assertForbidden()->assertJsonPath('feature', 'learning');
    p4GuardianCard($this, $guardian, $w['student'])->assertOk()->assertJsonPath('data.paused', true)->assertJsonPath('data.available', true);

    expect([DB::table('learning_runs')->count(), DB::table('learning_remediations')->count(), DB::table('learning_concept_mastery')->count()])->toBe($rows);
});

it('refuses the third write within a minute with 429 and writes nothing, for that student only', function () {
    config(['vth.learning.writes_per_minute' => 2]);
    $w = p4RouteWorld();
    // The raw open run of A's lesson: a full run, so L7 is accepted while it is checking (D-192).
    $runId = $w['run'];

    p4Confuse($this, $w, $runId, 'primary')->assertOk();
    p4Confuse($this, $w, $runId, 'primary')->assertOk();
    p4Confuse($this, $w, $runId, 'primary')->assertStatus(429)->assertJsonPath('code', 'http.rate_limited');
    expect(DB::table('learning_confusions')->count())->toBe(2);

    // Another student of the class is unaffected.
    $other = studentMemberOf($w['institute'], 'sp4classmate');
    enrollmentFor($w['section'], membershipOf($other, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active]);
    learnerFor($other);
    $theirs = p4StartLesson($this, [...$w, 'student' => $other])->assertCreated()->json('data.id');
    p4Confuse($this, [...$w, 'student' => $other], $theirs, 'primary')->assertOk();

    // The limit lifts after a minute.
    $this->travel(61)->seconds();
    p4Confuse($this, $w, $runId, 'primary')->assertOk();
    expect(DB::table('learning_confusions')->where('learning_run_id', $runId)->count())->toBe(3);
});

it('refuses writes past the daily limit and reads past the read limit with 429', function () {
    config(['vth.learning.writes_per_day' => 2, 'vth.learning.reads_per_minute' => 3]);
    $w = p4RouteWorld();

    $runId = p4StartLesson($this, $w)->assertCreated()->json('data.id');
    $this->travel(2)->minutes();
    p4Confuse($this, $w, $runId, 'primary')->assertOk();
    $this->travel(2)->minutes();
    p4Confuse($this, $w, $runId, 'primary')->assertStatus(429)->assertJsonPath('code', 'http.rate_limited');
    expect(DB::table('learning_confusions')->count())->toBe(1);

    p4Home($this, $w)->assertOk();
    p4Progress($this, $w)->assertOk();
    p4Rewards($this, $w)->assertOk();
    p4Home($this, $w)->assertStatus(429)->assertJsonPath('code', 'http.rate_limited');

    // Learner media are limited by the media stream limiter, not the read limit.
    p4MatrixSend($this, $w['student'], p4MatrixRoutes($w)['L10'])->assertOk();
});
