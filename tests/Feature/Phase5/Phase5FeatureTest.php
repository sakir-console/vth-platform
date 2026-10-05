<?php

/*
| The two Phase 5 features (spec §4.1, D-211, §6.2): `class_insights` and
| `assessments` are off by default for every institute, their permissions
| appear in `/me` as paused, every gated route answers 403
| `institute.feature_disabled` with the feature, and switching a feature on
| restores access at once. `learning` off does not block class checks, but
| the ended view then carries `practice: []`; `assessments` off does not
| block practice.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';
require_once __DIR__.'/../Learning/PracticeHelpers.php';

use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
});

if (! function_exists('p5ftContext')) {
    /**
     * The `/me` context of an institute for the signed-in user.
     *
     * @return array<string, mixed>
     */
    function p5ftContext(TestCase $test, string $instituteId): array
    {
        return collect($test->getJson('/api/v1/me')->assertOk()->json('data.contexts'))->firstWhere('institute_id', $instituteId);
    }

    /**
     * @param  array<string, mixed>  $w
     * @return array<string, array{0: string, 1: string}> route => [method, path] of every gated Phase 5 staff and student route
     */
    function p5ftRoutes(array $w, string $assessmentId): array
    {
        $assignment = '/my-classes/'.$w['assignment']->id;

        return [
            'T1' => ['instructor', $assignment.'/insights'],
            'T2' => ['instructor', $assignment.'/insights/students/'.$w['enrollment']->id],
            'T3' => ['instructor', $assignment.'/misconceptions/'.$w['catalogue']['m1']->learning_misconception_id.'/practice-sheet'],
            'T4' => ['instructor', $assignment.'/question-bank'],
            'T5' => ['instructor', $assignment.'/assessments'],
            'T7' => ['instructor', $assignment.'/assessments/'.$assessmentId],
            'T12' => ['instructor', $assignment.'/assessments/'.$assessmentId.'/results'],
            'T16' => ['instructor', $assignment.'/assessments/'.$assessmentId.'/print?copy=questions'],
            'O1' => ['admin', '/oversight/learning'],
            'O2' => ['admin', '/oversight/assessments'],
            'S1' => ['student', '/my-assessments'],
            'S2' => ['student', '/my-assessments/'.$assessmentId],
        ];
    }
}

it('keeps both features off by default, pausing every gated route and listing the permissions as paused', function () {
    $w = p5aWorld();
    DB::table('institute_feature_states')->where('institute_id', $w['institute']->id)->whereIn('feature_key', ['class_insights', 'assessments'])->delete();
    $check = p5aPublished($w);
    $features = app(InstituteFeatures::class);

    expect(FeatureKey::ClassInsights->defaultEnabled())->toBeFalse()
        ->and(FeatureKey::Assessments->defaultEnabled())->toBeFalse()
        ->and($features->isEnabled($w['institute']->id, FeatureKey::ClassInsights))->toBeFalse()
        ->and($features->isEnabled($w['institute']->id, FeatureKey::Assessments))->toBeFalse();

    $feature = [
        'T1' => 'class_insights', 'T2' => 'class_insights', 'T3' => 'class_insights', 'O1' => 'class_insights',
        'T4' => 'assessments', 'T5' => 'assessments', 'T7' => 'assessments', 'T12' => 'assessments', 'T16' => 'assessments', 'O2' => 'assessments',
        'S1' => 'assessments', 'S2' => 'assessments',
    ];
    $actors = ['instructor' => $w['instructor'], 'admin' => $w['admin'], 'student' => $w['student']];

    foreach (p5ftRoutes($w, $check->id) as $route => [$actor, $path]) {
        actAs($this, $actors[$actor]->refresh())->getJson(institutePath($w['institute'], $path))
            ->assertForbidden()
            ->assertJsonPath('code', 'institute.feature_disabled')
            ->assertJsonPath('feature', $feature[$route]);
    }

    // Writes too: T6 and S3.
    p5aCreate($this, $w)->assertForbidden()->assertJsonPath('feature', 'assessments');
    p5aStart($this, $w, $check->id)->assertForbidden()->assertJsonPath('feature', 'assessments');
    expect(DB::table('assessments')->count())->toBe(1)->and(DB::table('assessment_attempts')->count())->toBe(0);

    actAs($this, $w['instructor']->refresh());
    $context = p5ftContext($this, $w['institute']->id);
    expect($context['disabled_features'])->toContain('class_insights', 'assessments')
        ->and($context['paused_permissions'])->toContain('institute.class_insights.view', 'institute.assessments.manage');

    actAs($this, $w['admin']->refresh());
    expect(p5ftContext($this, $w['institute']->id)['paused_permissions'])->toContain('institute.learning_overview.view', 'institute.assessments.oversee');

    actAs($this, $w['student']->refresh());
    expect(p5ftContext($this, $w['institute']->id)['paused_permissions'])->toContain('institute.assessments.take');
});

it('pauses a feature on the next request when it is switched off and restores it when switched on', function () {
    $w = p5aWorld();
    $check = p5aPublished($w);
    $actors = ['instructor' => $w['instructor'], 'admin' => $w['admin'], 'student' => $w['student']];
    $routes = p5ftRoutes($w, $check->id);
    $get = fn (string $route) => actAs($this, $actors[$routes[$route][0]]->refresh())->getJson(institutePath($w['institute'], $routes[$route][1]));

    foreach (['T1', 'T5', 'O1', 'O2', 'S1'] as $route) {
        $get($route)->assertOk();
    }

    p5FeatureAt($w['institute'], FeatureKey::ClassInsights, false, now());
    $get('T1')->assertForbidden()->assertJsonPath('feature', 'class_insights');
    $get('O1')->assertForbidden()->assertJsonPath('feature', 'class_insights');
    $get('T5')->assertOk();
    $get('O2')->assertOk();

    p5FeatureAt($w['institute'], FeatureKey::Assessments, false, now());
    $get('T5')->assertForbidden()->assertJsonPath('feature', 'assessments');
    $get('O2')->assertForbidden()->assertJsonPath('feature', 'assessments');
    $get('S1')->assertForbidden()->assertJsonPath('feature', 'assessments');

    p5FeatureAt($w['institute'], FeatureKey::ClassInsights, true, now());
    p5FeatureAt($w['institute'], FeatureKey::Assessments, true, now());

    foreach (['T1', 'T5', 'O1', 'O2', 'S1'] as $route) {
        $get($route)->assertOk();
    }

    // Switching class_insights on again moves data_since to today (D-235).
    $get('T1')->assertJsonPath('data.data_since', '2026-10-20');
});

it('keeps class checks working while learning is paused, with no practice in the ended view', function () {
    $w = p5aWorld();
    $check = p5aPublished($w, ['closes_on' => '2026-10-21']);
    p5PracticeVersionFor($w, $w['catalogue']['m1']);
    p5aRecurring($w, 0, $w['catalogue']['m1'], '2026-10-18', '2026-10-19');
    p5FeatureAt($w['institute'], FeatureKey::Learning, false, now());

    p5aAsStudent($this, $w)->getJson(p5aStudentPath($w))->assertOk()->assertJsonPath('data.assessments.0.id', $check->id);
    $started = p5aStart($this, $w, $check->id)->assertCreated()->json('data');
    $item = $started['questions'][0];
    p5aAnswer($this, $w, $check->id, $item['item_id'], ['option_key' => 1])->assertOk();
    p5aSubmit($this, $w, $check->id)->assertOk();

    $this->travelTo('2026-10-22 06:00:00');
    $ended = p5aAsStudent($this, $w)->getJson(p5aStudentPath($w, '/'.$check->id))->assertOk()->json('data');
    expect($ended['assessment']['phase'])->toBe('ended')
        ->and($ended['practice'])->toBe([])
        ->and($ended['result']['total'])->toBe(3);

    // The practice route itself is paused (Phase 4 learning gate), the check is not.
    p5aAsStudent($this, $w)->postJson(institutePath($w['institute'], '/learning/class-subjects/'.$w['classSubject']->id.'/practice-runs'), [
        'request_key' => learningKey(), 'learning_misconception_id' => $w['catalogue']['m1']->learning_misconception_id,
    ])
        ->assertForbidden()
        ->assertJsonPath('code', 'institute.feature_disabled')
        ->assertJsonPath('feature', 'learning');

    p5FeatureAt($w['institute'], FeatureKey::Learning, true, now());
    expect(p5aAsStudent($this, $w)->getJson(p5aStudentPath($w, '/'.$check->id))->assertOk()->json('data.practice'))->toHaveCount(1);
});

it('keeps practice working while class checks are off', function () {
    $world = p5LearnerWorld();
    p5MakeRecurring($this, $world);
    p5PracticeSet($world, $world['catalogue']['m1']);

    expect(app(InstituteFeatures::class)->isEnabled($world['institute']->id, FeatureKey::Assessments))->toBeFalse();

    p5StartPractice($this, $world, $world['catalogue']['m1']->learning_misconception_id)
        ->assertCreated()
        ->assertJsonPath('data.kind', 'practice');
});
