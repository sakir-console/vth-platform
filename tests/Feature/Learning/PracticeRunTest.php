<?php

/*
| Targeted practice runs (Phase 5, P1, spec §4.5, §5.5, D-206, C42): the
| start rules and refusal codes in order, replay, resume (also after the
| misconception left `recurring`), expiry; the remedy deck then one round of
| min(5, pool) questions with linked questions first; Phase 4 grading,
| evidence, observations and answer stars, no lesson or review stars; the
| same-day review; the `practice_offer` next step after a lesson run and its
| absence after a practice run; the body allow-list.
*/

require_once __DIR__.'/PracticeHelpers.php';

use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Learning\Models\LearningResponse;
use App\Modules\Learning\Support\PracticeOffers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p5LearnerWorld();
    $this->m1 = $this->world['catalogue']['m1']->learning_misconception_id;
});

it('refuses a misconception outside the class catalogue at its field', function () {
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);

    p5StartPractice($this, $this->world, newUlid())->assertUnprocessable()->assertJsonValidationErrors(['learning_misconception_id']);
    expect(DB::table('learning_runs')->where('kind', 'practice')->count())->toBe(0);
});

it('refuses a misconception that is only seen, with reason not_recurring', function () {
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    p5LessonDay($this, $this->world, ['পাঠ প্রশ্ন ১']);

    p5StartPractice($this, $this->world, $this->m1)->assertStatus(409)
        ->assertJsonPath('code', 'learning_practice.not_offered')
        ->assertJsonPath('reason', 'not_recurring');
    expect(DB::table('learning_runs')->where('kind', 'practice')->count())->toBe(0);
});

it('refuses a recurring misconception without practice material', function () {
    p5MakeRecurring($this, $this->world);

    p5StartPractice($this, $this->world, $this->m1)->assertStatus(409)->assertJsonPath('code', 'learning.no_material');
});

it('starts a practice run on the remedy deck, replays its key and resumes it with a new key', function () {
    p5MakeRecurring($this, $this->world);
    $set = p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $key = learningKey();

    $response = p5StartPractice($this, $this->world, $this->m1, $key)->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.kind', 'practice')
        ->assertJsonPath('data.mode', 'full')
        ->assertJsonPath('data.status', 'explaining')
        ->assertJsonPath('data.max_rounds', 1)
        ->assertJsonPath('data.rounds_used', 0)
        ->assertJsonPath('data.current_variant', 'primary')
        ->assertJsonPath('data.available_variants', ['primary'])
        ->assertJsonPath('data.content_id', $set['content_id'])
        ->assertJsonPath('data.focus_concept.learning_concept_id', $this->world['outline']['concepts']['first']->id)
        ->assertJsonPath('data.focus_misconception', ['learning_misconception_id' => $this->m1, 'learner_title' => 'পরীক্ষামূলক অনুশীলন ক', 'lang' => 'bn'])
        ->assertJsonPath('data.review', [])
        ->assertJsonPath('data.lesson.variants.0.variant', 'primary');
    $runId = $response->json('data.id');

    $row = DB::table('learning_runs')->where('id', $runId)->first();
    expect($row->focus_misconception_id)->toBe($this->m1)
        ->and($row->open_target)->toBe('lesson:'.$set['content_id'])
        ->and($row->content_version_id)->toBe($set['version']->id);

    p5StartPractice($this, $this->world, $this->m1, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $runId);
    p5StartPractice($this, $this->world, $this->world['catalogue']['m2']->learning_misconception_id, $key)->assertUnprocessable()->assertJsonPath('code', 'learning.key_reused');
    p5StartPractice($this, $this->world, $this->m1)->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.id', $runId);

    expect(DB::table('learning_runs')->where('kind', 'practice')->count())->toBe(1);
});

it('resumes an open practice run after its misconception left recurring (C42)', function () {
    // Hits 27 and 26 days before the start: recurring at the start, only one hit date left the next day.
    $this->travelTo('2026-10-20 16:00:00'); // 22:00 in Dhaka
    p5MakeRecurring($this, $this->world, 27, 26);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');

    $this->travelTo('2026-10-20 18:30:00'); // 00:30 the next day in Dhaka
    expect(PracticeOffers::states($this->world['student']->id, [$this->m1], '2026-10-21')[$this->m1]['state'])->toBe('seen');

    p5StartPractice($this, $this->world, $this->m1)->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.id', $runId);
});

it('expires an unusable open practice run and starts a new one', function () {
    $this->travelTo('2026-10-20 04:00:00');
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $old = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');

    $this->travelTo('2026-10-21 06:00:00'); // idle for more than 24 hours, on the next date
    $new = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');

    expect($new)->not->toBe($old)
        ->and(DB::table('learning_runs')->where('id', $old)->value('status'))->toBe('expired')
        ->and(DB::table('learning_runs')->where('id', $old)->value('closed_reason'))->toBe('idle');
});

it('draws one round of min(5, pool) questions with the linked ones first', function () {
    p5MakeRecurring($this, $this->world);
    $set = p5PracticeSet($this->world, $this->world['catalogue']['m1'], 7, 0);
    // Only the last two questions are linked to the target: they must be drawn although they come last by position.
    p5LinkFor($set['questions'][5], $this->world['catalogue']['m1'], p5Option($set['questions'][5], 2));
    p5LinkFor($set['questions'][6], $this->world['catalogue']['m1'], p5Option($set['questions'][6], 2));

    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');
    p4Check($this, $this->world, $runId, 1)->assertOk()->assertJsonPath('data.status', 'checking');

    $drawn = DB::table('learning_run_questions')->where('learning_run_id', $runId)->pluck('content_check_question_id')->all();
    expect($drawn)->toHaveCount(5)
        ->toContain($set['questions'][5]->id)
        ->toContain($set['questions'][6]->id);
});

it('grades a practice round as Phase 4 does: evidence, observations, answer stars, the same-day review, no second round', function () {
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');
    p4Check($this, $this->world, $runId, 1)->assertOk();

    $last = p5AnswerRound($this, $this->world, $runId);
    $last->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.outcome', 'passed')
        ->assertJsonPath('data.run.kind', 'practice');

    expect($last->json('data.run.review'))->toHaveCount(4)
        ->and($last->json('data.run.result.next.type'))->not->toBe('practice_offer')
        ->and(DB::table('learning_concept_evidence')->where('learning_run_id', $runId)->count())->toBe(1)
        ->and(DB::table('learning_misconception_observations')->where('learning_run_id', $runId)->where('outcome', 'clean')->count())->toBe(3)
        ->and(DB::table('learning_star_events')->where('learning_run_id', $runId)->where('reason', 'correct_answer')->count())->toBe(4)
        ->and(DB::table('learning_star_events')->where('learning_run_id', $runId)->whereIn('reason', ['lesson_finished', 'review_passed'])->count())->toBe(0);
});

it('completes a failed practice round as not_yet without a second round', function () {
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');
    p4Check($this, $this->world, $runId, 1)->assertOk();

    p5AnswerRound($this, $this->world, $runId, ['অনুশীলন প্রশ্ন 1', 'অনুশীলন প্রশ্ন 2', 'অনুশীলন প্রশ্ন 3'])
        ->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.outcome', 'not_yet');
    p4Check($this, $this->world, $runId, 2)->assertOk()->assertJsonPath('data.rounds_used', 1);
});

it('refuses a second practice of the same misconception on the same date, then the daily limit', function () {
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');
    p4Check($this, $this->world, $runId, 1)->assertOk();
    p5AnswerRound($this, $this->world, $runId)->assertJsonPath('data.run.status', 'completed');

    p5StartPractice($this, $this->world, $this->m1)->assertStatus(409)
        ->assertJsonPath('code', 'learning_practice.not_offered')
        ->assertJsonPath('reason', 'practised_today');

    // M2 made recurring through raw observations of the two hit answers; one practice a day at most.
    $m2 = $this->world['catalogue']['m2'];
    $responses = DB::table('learning_responses')->where('is_correct', false)->where('is_evidence', true)->orderBy('occurred_at')->get();
    p5ObservationFor(LearningResponse::query()->findOrFail($responses[0]->id), p5LinkFor($this->world['questions'][0], $m2, p5Option($this->world['questions'][0], 3)));
    p5ObservationFor(LearningResponse::query()->findOrFail($responses[1]->id), p5LinkFor($this->world['questions'][1], $m2, null, 14));
    p5PracticeSet($this->world, $m2, 4, 3, 5, 'দ্বিতীয়');
    config(['vth.practice.per_day' => 1]);

    p5StartPractice($this, $this->world, $m2->learning_misconception_id)->assertStatus(409)->assertJsonPath('reason', 'daily_limit');
    config(['vth.practice.per_day' => 3]);
    p5StartPractice($this, $this->world, $m2->learning_misconception_id)->assertCreated();
});

it('offers practice as the next step of a lesson run whose hit made the misconception recurring', function () {
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    DB::table('learning_profiles')->where('student_user_id', $this->world['student']->id)->update(['updated_at' => learningStamp(now()->subDays(3))]);

    $this->travelTo(now()->subDays(2));
    $first = p4OpenRound($this, $this->world);
    expect(p5AnswerRound($this, $this->world, $first, ['পাঠ প্রশ্ন ১'])->json('data.run.result.next.type'))->not->toBe('practice_offer');

    $this->travelTo(now()->addDay());
    $second = p4OpenRound($this, $this->world);
    p5AnswerRound($this, $this->world, $second, ['পাঠ প্রশ্ন ২'])
        ->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.result.next', [
            'type' => 'practice_offer',
            'class_subject_id' => $this->world['classSubject']->id,
            'misconception' => ['learning_misconception_id' => $this->m1, 'learner_title' => 'পরীক্ষামূলক অনুশীলন ক', 'lang' => 'bn'],
        ]);
});

it('accepts only request_key and learning_misconception_id in the body', function () {
    p5StartPractice($this, $this->world, $this->m1, null, ['reason' => 'x', 'note' => 'x', 'class_subject_id' => $this->world['classSubject']->id, 'extra' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['reason', 'note', 'class_subject_id', 'extra']);

    p4AsStudent($this, $this->world);
    $this->postJson(p4Path($this->world, "/class-subjects/{$this->world['classSubject']->id}/practice-runs"), ['request_key' => learningKey()])
        ->assertUnprocessable()->assertJsonValidationErrors(['learning_misconception_id']);
});

it('refuses while learning is paused at the institute', function () {
    setFeature($this->world['institute'], FeatureKey::Learning, false, $this->world['admin']);

    p5StartPractice($this, $this->world, $this->m1)->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
});
