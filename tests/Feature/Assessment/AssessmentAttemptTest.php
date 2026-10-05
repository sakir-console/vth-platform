<?php

/*
| A child's in-app attempt (Phase 5, S1–S5, spec §4.5, §5.6 In-app
| attempts, §6.6; D-208, D-210, D-212, D-227): start only while the check is
| open and only for a child of the section now, one attempt per child,
| start-key and request-key replays, one final answer per item, voided
| items, hand-in, the ended view ("N of M right" only while at least three
| items are not voided, and practice offers unless `learning` is paused),
| a child who moved section (404, nothing written) and moved back (the same
| attempt), and draft, cancelled and paper checks (404). No learner row is
| written.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Institute\Access\FeatureKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00'); // Tuesday noon in Dhaka
    $this->w = p5aWorld();
});

/**
 * The learner tables an assessment must never write (D-210).
 */
function p5atLearnerRows(): int
{
    return collect(['learning_runs', 'learning_responses', 'learning_concept_evidence', 'learning_concept_mastery', 'learning_misconception_observations', 'learning_star_events', 'learning_badge_awards'])
        ->sum(fn (string $table): int => DB::table($table)->count());
}

it('starts an attempt only while the check is open, and resumes the one attempt of the child', function () {
    $check = p5aPublished($this->w, ['opens_on' => '2026-10-21', 'closes_on' => '2026-10-22']);
    $key = learningKey();

    p5aStart($this, $this->w, $check->id, 0, $key)
        ->assertStatus(409)
        ->assertJsonPath('code', 'assessment.not_open')
        ->assertJsonPath('phase', 'upcoming')
        ->assertJsonPath('opens_on', '2026-10-21')
        ->assertJsonPath('closes_on', '2026-10-22');

    $this->travelTo('2026-10-20 18:00:00'); // 00:00 on Wednesday in Dhaka
    $started = p5aStart($this, $this->w, $check->id, 0, strtoupper($key))
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->json('data');

    expect($started['attempt'])->toBe(['status' => 'open', 'ended' => false, 'answered' => 0, 'total' => 3])
        ->and($started['assessment']['phase'])->toBe('open')
        ->and($started['questions'])->toHaveCount(3)
        ->and($started['result'])->toBeNull()
        ->and($started['practice'])->toBe([]);

    $attempt = DB::table('assessment_attempts')->first();
    expect($attempt->started_on)->toBe('2026-10-21')
        ->and($attempt->student_enrollment_id)->toBe($this->w['enrollment']->id)
        ->and($attempt->start_key)->toBe($key);

    // The same key replays; another key resumes; the key with another check is refused.
    p5aStart($this, $this->w, $check->id, 0, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    p5aStart($this, $this->w, $check->id)->assertOk()->assertHeader('Idempotent-Replayed', 'false');
    $other = p5aPublished($this->w, ['opens_on' => '2026-10-21', 'closes_on' => '2026-10-22']);
    p5aStart($this, $this->w, $other->id, 0, $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');
    expect(DB::table('assessment_attempts')->count())->toBe(1);

    // After the window a new start answers 409 ended.
    $this->travelTo('2026-10-22 18:00:00');
    p5aStart($this, $this->w, $check->id, 1)->assertStatus(409)->assertJsonPath('code', 'assessment.not_open')->assertJsonPath('phase', 'ended');
    expect(DB::table('assessment_attempts')->count())->toBe(1)
        ->and(p5atLearnerRows())->toBe(0);
});

it('records one final answer per item by shown keys, never revealing correctness', function () {
    $check = p5aPublished($this->w, [], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3]]);
    p5aStart($this, $this->w, $check->id)->assertCreated();
    $attemptId = (string) DB::table('assessment_attempts')->value('id');
    [$choice, $number, $blank] = p5aItems($check);
    $wrongKey = p5aKeyOf($attemptId, $choice, 2);
    $key = learningKey();

    $answered = p5aAnswer($this, $this->w, $check->id, $choice->id, ['option_key' => $wrongKey], 0, $key)
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertExactJsonStructure(['data' => [
            'question' => ['item_id', 'position', 'type', 'lang', 'prompt', 'options' => ['*' => ['key', 'text']], 'items', 'pairs', 'sentence', 'unavailable', 'answered', 'given' => ['option_key', 'number', 'arrangement']],
            'attempt' => ['status', 'ended', 'answered', 'total'],
        ]])
        ->json('data');

    expect($answered['question'])->toMatchArray(['item_id' => $choice->id, 'answered' => true, 'given' => ['option_key' => $wrongKey, 'number' => null, 'arrangement' => null]])
        ->and($answered['attempt'])->toBe(['status' => 'open', 'ended' => false, 'answered' => 1, 'total' => 3]);

    $stored = DB::table('assessment_answers')->first();
    expect((bool) $stored->is_correct)->toBeFalse()
        ->and($stored->option_id)->toBe(p5aOption($this->w['q'][0], 2)->id)
        ->and($stored->answered_on)->toBe('2026-10-20');

    // Replays: the same key and answer; an identical answer with a new key.
    p5aAnswer($this, $this->w, $check->id, $choice->id, ['option_key' => $wrongKey], 0, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    p5aAnswer($this, $this->w, $check->id, $choice->id, ['option_key' => $wrongKey])->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    // The same key with another item or answer; another answer to an answered item.
    p5aAnswer($this, $this->w, $check->id, $number->id, ['number' => '১২'], 0, $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');
    p5aAnswer($this, $this->w, $check->id, $choice->id, ['option_key' => p5aKeyOf($attemptId, $choice, 1)])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.item_answered')->assertJsonPath('item_id', $choice->id);

    // Bengali digits; the field the type needs; an item of another check.
    p5aAnswer($this, $this->w, $check->id, $number->id, ['number' => '১২'])->assertOk();
    p5aAnswer($this, $this->w, $check->id, $blank->id, ['number' => '3'])->assertStatus(422)->assertJsonValidationErrors(['option_key', 'number']);
    p5aAnswer($this, $this->w, $check->id, $blank->id, ['option_key' => 4])->assertStatus(422)->assertJsonValidationErrors(['option_key']);
    $foreign = p5aItems(p5aPublished($this->w))[0];
    p5aAnswer($this, $this->w, $check->id, $foreign->id, ['option_key' => 1])->assertStatus(422)->assertJsonValidationErrors(['item_id']);
    p5aAnswer($this, $this->w, $check->id, $blank->id, ['option_key' => 1, 'is_correct' => true])->assertStatus(422)->assertJsonValidationErrors(['is_correct']);

    expect(DB::table('assessment_answers')->count())->toBe(2)
        ->and((bool) DB::table('assessment_answers')->where('assessment_item_id', $number->id)->value('is_correct'))->toBeTrue()
        ->and(p5atLearnerRows())->toBe(0);
});

it('refuses new answers to a voided item and leaves it out of the totals', function () {
    $check = p5aPublished($this->w, [], [$this->w['q'][0], $this->w['q'][1], $this->w['q'][2], $this->w['q'][3]]);
    p5aStart($this, $this->w, $check->id)->assertCreated();
    $items = p5aItems($check);

    ContentVersion::query()->whereKey($this->w['set']['version']->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->w['reviewer']->id]);

    p5aAnswer($this, $this->w, $check->id, $items[0]->id, ['option_key' => 1])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.item_unavailable')->assertJsonPath('item_id', $items[0]->id);

    $view = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertOk()->json('data');
    expect(array_column($view['questions'], 'unavailable'))->toBe([true, true, true, true])
        ->and($view['questions'][0])->toMatchArray(['prompt' => '', 'options' => [], 'given' => null])
        ->and($view['attempt']['total'])->toBe(0);
});

it('hands in an attempt once, and an ended check takes no more answers', function () {
    $check = p5aPublished($this->w, ['closes_on' => '2026-10-21']);
    p5aStart($this, $this->w, $check->id)->assertCreated();
    p5aStart($this, $this->w, $check->id, 1)->assertCreated();
    $items = p5aItems($check);

    $submitted = p5aSubmit($this, $this->w, $check->id)->assertOk()->json('data');
    expect($submitted['attempt'])->toBe(['status' => 'submitted', 'ended' => false, 'answered' => 0, 'total' => 3])
        ->and($submitted['questions'])->toBe([])
        ->and($submitted['result'])->toBeNull();
    p5aSubmit($this, $this->w, $check->id)->assertOk()->assertJsonPath('data.attempt.status', 'submitted');
    p5aAnswer($this, $this->w, $check->id, $items[0]->id, ['option_key' => 1])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.attempt_closed')->assertJsonPath('status', 'submitted');

    // The window passes: the open attempt of child 2 is ended, read-only.
    $this->travelTo('2026-10-22 06:00:00');
    p5aAnswer($this, $this->w, $check->id, $items[0]->id, ['option_key' => 1], 1)
        ->assertStatus(409)->assertJsonPath('code', 'assessment.attempt_closed')->assertJsonPath('status', 'ended');
    p5aSubmit($this, $this->w, $check->id, 1)->assertStatus(409)->assertJsonPath('code', 'assessment.attempt_closed')->assertJsonPath('status', 'ended');
    expect(DB::table('assessment_attempts')->where('status', 'submitted')->count())->toBe(1);

    // A child without an attempt cannot answer or hand in.
    p5aAnswer($this, $this->w, $check->id, $items[0]->id, ['option_key' => 1], 2)->assertNotFound();
    p5aSubmit($this, $this->w, $check->id, 2)->assertNotFound();
});

it('shows N of M right only after the end and only while at least three items count', function () {
    $check = p5aPublished($this->w, ['closes_on' => '2026-10-21'], [$this->w['q'][0], $this->w['q'][1], $this->w['q'][2], $this->w['q'][3]]);
    $attempt = p5AttemptFor($check, $this->w['enrollment']);
    $items = p5aItems($check);
    p5AnswerFor($attempt, $items[0]);
    p5AnswerFor($attempt, $items[1], ['option_id' => p5aOption($this->w['q'][1], 2)->id, 'is_correct' => false]);
    p5AnswerFor($attempt, $items[2]);

    $open = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertOk()->json('data');
    expect($open['result'])->toBeNull()
        ->and($open['assessment']['result'])->toBeNull()
        ->and($open['assessment']['attempt'])->toBe(['status' => 'open', 'answered' => 3]);

    $this->travelTo('2026-10-22 06:00:00');
    $ended = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertOk()->json('data');
    expect($ended['result'])->toBe(['correct' => 2, 'answered' => 3, 'total' => 4])
        ->and($ended['assessment']['phase'])->toBe('ended')
        ->and($ended['assessment']['result'])->toBe(['correct' => 2, 'answered' => 3, 'total' => 4])
        ->and($ended['attempt'])->toBe(['status' => 'open', 'ended' => true, 'answered' => 3, 'total' => 4])
        ->and($ended['questions'])->toBe([]);

    // Two of four items voided: fewer than three count, so the child sees "handed in" only.
    $second = p5QuestionSetFor($this->w, ['choice', 'choice']);
    $voidable = p5aPublished($this->w, ['opens_on' => '2026-10-21', 'closes_on' => '2026-10-21'], [$second['questions'][0], $second['questions'][1], $this->w['q'][0], $this->w['q'][1]]);
    $late = p5AttemptFor($voidable, $this->w['enrollment'], ['status' => 'submitted', 'submitted_at' => learningStamp()]);
    p5AnswerFor($late, p5aItems($voidable)[2]);
    ContentVersion::query()->whereKey($second['version']->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->w['reviewer']->id]);

    $handedIn = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$voidable->id))->assertOk()->json('data');
    expect($handedIn['result'])->toBeNull()
        ->and($handedIn['assessment']['result'])->toBeNull()
        ->and($handedIn['attempt'])->toMatchArray(['status' => 'submitted', 'ended' => true, 'total' => 2]);
});

it('offers practice of the check\'s class subject after the end, unless learning is paused', function () {
    $check = p5aPublished($this->w, ['closes_on' => '2026-10-21']);
    p5AttemptFor($check, $this->w['enrollment']);
    p5PracticeVersionFor($this->w, $this->w['catalogue']['m1']);
    p5aRecurring($this->w, 0, $this->w['catalogue']['m1'], '2026-10-18', '2026-10-19');

    $open = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertOk()->json('data');
    expect($open['practice'])->toBe([]);

    $this->travelTo('2026-10-22 06:00:00');
    $ended = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertOk()->json('data');
    expect($ended['practice'])->toHaveCount(1)
        ->and($ended['practice'][0]['misconception'])->toBe([
            'learning_misconception_id' => $this->w['catalogue']['m1']->learning_misconception_id,
            'learner_title' => 'পরীক্ষামূলক অনুশীলন ক',
            'lang' => 'bn',
        ])
        ->and($ended['practice'][0]['available'])->toBeTrue();

    p5FeatureAt($this->w['institute'], FeatureKey::Learning, false, now());
    $paused = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertOk()->json('data');
    expect($paused['practice'])->toBe([])
        ->and($paused['result'])->toBe(['correct' => 0, 'answered' => 0, 'total' => 3]);
});

it('answers 404 to a child who moved section, writing nothing, and finds the attempt again after moving back', function () {
    $check = p5aPublished($this->w);
    $startKey = learningKey();
    p5aStart($this, $this->w, $check->id, 0, $startKey)->assertCreated();
    $items = p5aItems($check);
    $other = sectionFor($this->w['class'], $this->w['admin'], 'খ');

    $moved = p5aMove($this->w['enrollment'], $other, $this->w['admin']);
    p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertNotFound();
    p5aAnswer($this, $this->w, $check->id, $items[0]->id, ['option_key' => 1])->assertNotFound();
    p5aSubmit($this, $this->w, $check->id)->assertNotFound();
    p5aStart($this, $this->w, $check->id, 0, $startKey)->assertNotFound();
    $list = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w))->assertOk()->json('data');
    expect($list['assessments'])->toBe([])
        ->and(DB::table('assessment_answers')->count())->toBe(0)
        ->and(DB::table('assessment_attempts')->where('status', 'open')->count())->toBe(1);

    $back = p5aMove($moved, $this->w['section'], $this->w['admin'], '1');
    $view = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$check->id))->assertOk()->json('data');
    expect($view['attempt']['status'])->toBe('open');
    p5aAnswer($this, $this->w, $check->id, $items[0]->id, ['option_key' => 1])->assertOk();
    expect(DB::table('assessment_attempts')->count())->toBe(1)
        ->and(DB::table('assessment_attempts')->value('student_enrollment_id'))->toBe($this->w['enrollment']->id)
        ->and($back->id)->not->toBe($this->w['enrollment']->id);
});

it('answers 404 for draft, cancelled and paper checks and lists only the child\'s section\'s checks', function () {
    $draft = p5AssessmentFor($this->w);
    $cancelled = p5aPublished($this->w, ['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $this->w['instructor']->id]);
    $paper = p5aPublished($this->w, ['delivery' => 'paper']);
    $open = p5aPublished($this->w, ['closes_on' => '2026-10-24']);
    $soon = p5aPublished($this->w, ['opens_on' => '2026-10-21', 'closes_on' => '2026-10-21']);
    $ended = p5aPublished($this->w, ['opens_on' => '2026-10-10', 'closes_on' => '2026-10-12']);
    $old = p5aPublished($this->w, ['opens_on' => '2026-09-01', 'closes_on' => '2026-09-02']);
    $closedEarly = p5aPublished($this->w, ['status' => 'closed', 'opens_on' => '2026-09-01', 'closes_on' => '2026-09-25', 'closed_at' => '2026-09-02 06:00:00', 'closed_by_user_id' => $this->w['instructor']->id]);

    foreach ([$draft, $cancelled, $paper] as $hidden) {
        p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$hidden->id))->assertNotFound();
        p5aStart($this, $this->w, $hidden->id)->assertNotFound();
        p5aAnswer($this, $this->w, $hidden->id, newUlid(), ['option_key' => 1])->assertNotFound();
        p5aSubmit($this, $this->w, $hidden->id)->assertNotFound();
    }

    $list = p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w))
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'today',
            'current_class' => ['enrollment_id', 'session' => ['id', 'name'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'section' => ['id', 'name']],
            'assessments' => ['*' => ['id', 'title', 'subject' => ['id', 'key', 'name', 'name_en'], 'class_subject_id', 'phase', 'opens_on', 'closes_on', 'item_count', 'attempt', 'result']],
        ]])
        ->json('data');

    expect(array_column($list['assessments'], 'id'))->toBe([$open->id, $soon->id, $ended->id])
        ->and(array_column($list['assessments'], 'phase'))->toBe(['open', 'upcoming', 'ended'])
        ->and($closedEarly->id)->not->toBeIn(array_column($list['assessments'], 'id'))
        ->and($old->id)->not->toBeIn(array_column($list['assessments'], 'id'));

    // A child without a current enrolment here.
    $this->w['enrollment']->forceFill(['status' => EnrollmentStatus::Withdrawn, 'ended_at' => now()])->save();
    p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w))->assertOk()
        ->assertJsonPath('data.current_class', null)->assertJsonPath('data.assessments', []);
    p5aAsStudent($this, $this->w)->getJson(p5aStudentPath($this->w, '/'.$open->id))->assertNotFound();
    p5aStart($this, $this->w, $open->id)->assertNotFound();

    expect(Assessment::query()->count())->toBe(8);
});
