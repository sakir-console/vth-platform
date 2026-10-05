<?php

/*
| The guarded history command (Phase 5, D-230, spec §10.3):
| `vth:testing:learning-history` refuses outside APP_ENV=testing, on a
| database that is not a `_test` one, for a student with learner rows at or
| after the first step, for steps that are not strictly decreasing, while
| `learning` is paused, without a current enrolment in the class subject's
| class, and for a `--switch-on` of a feature that has a state row or that
| is later than the first step (each: exit 1, one line, nothing written).
| It builds the recurring, fading, seen and struggling scenarios through the
| real Actions, switches features on at a past instant through
| UpdateInstituteFeature, and prints no ids or names.
*/

require_once __DIR__.'/PracticeHelpers.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Learning\Support\PracticeOffers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00'); // 12:00 in Dhaka
    $this->world = p5LearnerWorld();
    DB::table('learning_profiles')->where('student_user_id', $this->world['student']->id)->update(['updated_at' => learningStamp(now()->subDays(40))]);
    $this->m1 = $this->world['catalogue']['m1']->learning_misconception_id;
    $this->m2 = $this->world['catalogue']['m2']->learning_misconception_id;
});

/**
 * Runs the command for the world's student and lesson; returns [exit code, output].
 *
 * @param  list<string>  $steps
 * @param  list<string>  $switchOn
 * @return array{0: int, 1: string}
 */
function p5History(array $world, array $steps, array $switchOn = []): array
{
    $code = Artisan::call('vth:testing:learning-history', [
        '--student' => $world['student']->id,
        '--institute' => $world['institute']->id,
        '--class-subject' => $world['classSubject']->id,
        '--content' => $world['content']->id,
        '--step' => $steps,
        '--switch-on' => $switchOn,
    ]);

    return [$code, Artisan::output()];
}

/**
 * Asserts a refusal: exit 1, one line, no id, nothing written.
 *
 * @param  array<string, mixed>  $world
 * @param  array{0: int, 1: string}  $result
 */
function p5ExpectRefused(array $world, array $result, int $runs = 0, int $observations = 0): void
{
    [$code, $output] = $result;
    $lines = array_values(array_filter(explode("\n", trim($output))));

    expect($code)->toBe(1)
        ->and($lines)->toHaveCount(1)
        ->and($lines[0])->toStartWith('Refused:')
        ->and($output)->not->toContain($world['student']->id)->not->toContain($world['institute']->id)
        ->and(DB::table('learning_runs')->count())->toBe($runs)
        ->and(DB::table('learning_misconception_observations')->count())->toBe($observations);
}

it('refuses outside the testing environment', function () {
    $this->app['env'] = 'local';

    try {
        p5ExpectRefused($this->world, p5History($this->world, ['2:clean']));
    } finally {
        $this->app['env'] = 'testing';
    }
});

it('refuses on a database that is not a _test database', function () {
    $connection = (string) config('database.default');
    $saved = config("database.connections.{$connection}");
    config(["database.connections.{$connection}.url" => null, "database.connections.{$connection}.database" => 'vth_platform']);

    try {
        p5ExpectRefused($this->world, p5History($this->world, ['2:clean']));
    } finally {
        config(["database.connections.{$connection}" => $saved]);
    }
});

it('refuses a student with learner rows at or after the first step', function () {
    $this->travelTo(now()->subDay());
    p5LessonDay($this, $this->world);
    $this->travelTo('2026-10-20 06:00:00');

    p5ExpectRefused($this->world, p5History($this->world, ['3:clean']), 1, 3);
});

it('refuses malformed or non-decreasing steps', function () {
    p5ExpectRefused($this->world, p5History($this->world, ['1:clean', '2:clean']));
    p5ExpectRefused($this->world, p5History($this->world, ['2:clean', '2:miss']));
    p5ExpectRefused($this->world, p5History($this->world, ['0:clean']));
    p5ExpectRefused($this->world, p5History($this->world, ['2:hit:nope']));
    p5ExpectRefused($this->world, p5History($this->world, []));
});

it('refuses while learning is paused', function () {
    setFeature($this->world['institute'], FeatureKey::Learning, false, $this->world['admin']);

    p5ExpectRefused($this->world, p5History($this->world, ['2:clean']));
});

it('refuses a student without a current enrolment in the class', function () {
    $this->world['enrollment']->forceFill(['status' => EnrollmentStatus::Completed, 'ended_at' => now()])->save();

    p5ExpectRefused($this->world, p5History($this->world, ['2:clean']));
});

it('refuses a switch-on of a feature with a state row, or later than the first step', function () {
    globalAdmin('global.admin@test.vth.invalid');

    p5ExpectRefused($this->world, p5History($this->world, ['3:clean'], ['learning:5']));
    p5ExpectRefused($this->world, p5History($this->world, ['3:clean'], ['class_insights:1']));
    expect(DB::table('institute_feature_states')->where('feature_key', 'class_insights')->exists())->toBeFalse();
});

it('builds a recurring misconception through the real Actions and prints no ids', function () {
    [$code, $output] = p5History($this->world, ['3:hit:'.$this->m1, '1:hit:'.$this->m1]);

    expect($code)->toBe(0)
        ->and($output)->not->toContain($this->world['student']->id)->not->toContain($this->world['institute']->id)->not->toContain($this->m1)
        ->and(DB::table('learning_runs')->where('status', 'completed')->count())->toBe(2)
        ->and(DB::table('learning_runs')->pluck('started_on')->map(fn ($date): string => substr((string) $date, 0, 10))->sort()->values()->all())->toBe(['2026-10-17', '2026-10-19'])
        ->and(DB::table('learning_concept_evidence')->count())->toBeGreaterThan(0)
        ->and(PracticeOffers::states($this->world['student']->id, [$this->m1], '2026-10-20')[$this->m1]['state'])->toBe('recurring');
});

it('builds fading, seen and struggling scenarios', function () {
    $s2 = p5LearnerWorld('01811111172', '071718', 'sp5second', $this->world);
    $s3 = p5LearnerWorld('01811111173', '071719', 'sp5third', $this->world);

    foreach ([$s2, $s3] as $world) {
        DB::table('learning_profiles')->where('student_user_id', $world['student']->id)->update(['updated_at' => learningStamp(now()->subDays(40))]);
    }

    expect(p5History($this->world, ['6:hit:'.$this->m1, '5:hit:'.$this->m1, '3:clean', '2:clean'])[0])->toBe(0)
        ->and(p5History($s2, ['2:hit:'.$s2['catalogue']['m2']->learning_misconception_id])[0])->toBe(0)
        ->and(p5History($s3, ['9:miss', '8:miss'])[0])->toBe(0);

    expect(PracticeOffers::states($this->world['student']->id, [$this->m1], '2026-10-20')[$this->m1]['state'])->toBe('fading')
        ->and(PracticeOffers::states($s2['student']->id, [$s2['catalogue']['m2']->learning_misconception_id], '2026-10-20')[$s2['catalogue']['m2']->learning_misconception_id]['state'])->toBe('seen')
        ->and(DB::table('learning_misconception_observations')->where('student_user_id', $s3['student']->id)->count())->toBe(0)
        ->and(DB::table('learning_concept_mastery')->where('student_user_id', $s3['student']->id)->where('learning_concept_id', $s3['outline']['concepts']['first']->id)->value('state'))->toBe('struggling');
});

it('switches features on at 08:00 Asia/Dhaka of a past date before the history', function () {
    globalAdmin('global.admin@test.vth.invalid');

    expect(p5History($this->world, ['9:clean', '8:clean'], ['class_insights:10'])[0])->toBe(0);

    $state = DB::table('institute_feature_states')->where('institute_id', $this->world['institute']->id)->where('feature_key', 'class_insights')->first();
    expect((bool) $state->enabled)->toBeTrue()
        ->and((string) $state->changed_at)->toStartWith('2026-10-10 02:00:00')
        ->and(DB::table('audit_logs')->where('event', 'institute_feature.enabled')->where('institute_id', $this->world['institute']->id)->exists())->toBeTrue()
        ->and(now()->toDateTimeString())->toBe('2026-10-20 06:00:00');
});
