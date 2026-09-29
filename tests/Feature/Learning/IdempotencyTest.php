<?php

/*
| Idempotency of learner writes (Phase 4, spec §4.5, §7.5): replays by
| request or start key with `Idempotent-Replayed: true`, learning.key_reused
| for another payload or target, the shared start-key space, state-
| idempotent checks without the header, identical replay bodies, and start
| retries after a withdrawal. (L11, L13 and L14 belong to slice B6.)
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentVersionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
    p4Paragraph($this->world['version'], 'simpler_words', 1, 'সহজ কথায়');
    p4Paragraph($this->world['version'], 'drawing', 1, 'ছবিতে');

    foreach (range(1, 3) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }
});

it('replays a lesson start and refuses its key for another target, also on L5', function () {
    $key = learningKey();
    $id = p4StartLesson($this, $this->world, null, $key)->assertCreated()->json('data.id');

    p4StartLesson($this, $this->world, null, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $id);

    $other = contentFor($this->world['curriculum'], $this->world['author']);
    p4StartLesson($this, $this->world, $other->id, $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');

    p4DueConcept($this->world, $this->concept);
    p4StartReview($this, $this->world, $this->concept, $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');
    expect(DB::table('learning_runs')->whereNull('ended_at')->count())->toBe(1);
});

it('replays a review start with the same key', function () {
    p4DueConcept($this->world, $this->concept);
    $key = learningKey();
    $id = p4StartReview($this, $this->world, $this->concept, $key)->assertCreated()->assertHeader('Idempotent-Replayed', 'false')->json('data.id');

    p4StartReview($this, $this->world, $this->concept, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $id);
    p4StartLesson($this, $this->world, null, $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');
});

it('replays a confusion with its stored variant, also after a later tap, and refuses another payload', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $key = learningKey();

    p4Confuse($this, $this->world, $runId, 'primary', $key)->assertOk()->assertJsonPath('data.variant.variant', 'simpler_words');
    p4Confuse($this, $this->world, $runId, 'simpler_words')->assertOk()->assertJsonPath('data.variant.variant', 'drawing');

    p4Confuse($this, $this->world, $runId, 'primary', $key)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.variant.variant', 'simpler_words')
        ->assertJsonPath('data.run.current_variant', 'drawing');
    p4Confuse($this, $this->world, $runId, 'drawing', $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');

    expect(DB::table('learning_confusions')->count())->toBe(2);
});

it('answers checks state-idempotently without the header', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $key = learningKey();

    $first = p4Check($this, $this->world, $runId, 1, $key)->assertOk();
    $second = p4Check($this, $this->world, $runId, 1, $key)->assertOk();

    expect($first->headers->has('Idempotent-Replayed'))->toBeFalse()->and($second->headers->has('Idempotent-Replayed'))->toBeFalse()
        ->and(DB::table('learning_run_questions')->count())->toBe(3);
});

it('replays the round-closing answer with a body identical to the first response and refuses its key elsewhere', function () {
    $runId = p4OpenRound($this, $this->world);
    $questions = p4ShowRun($this, $this->world, $runId)->json('data.round.questions');
    p4Answer($this, $this->world, $runId, $questions[0]['id'], p4AnswerFor($questions[0], false))->assertOk();
    p4Answer($this, $this->world, $runId, $questions[1]['id'], p4AnswerFor($questions[1], false))->assertOk();
    $key = learningKey();

    $first = p4Answer($this, $this->world, $runId, $questions[2]['id'], p4AnswerFor($questions[2], false), $key)->assertOk()
        ->assertJsonPath('data.run.status', 'explaining')
        ->json('data');
    $replay = p4Answer($this, $this->world, $runId, $questions[2]['id'], p4AnswerFor($questions[2], false), $key)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->json('data');

    unset($first['run']['last_activity_at'], $replay['run']['last_activity_at']);
    expect($replay)->toBe($first)->and($replay['variant']['variant'])->toBe('simpler_words');

    p4Answer($this, $this->world, $runId, $questions[1]['id'], p4AnswerFor($questions[1], false), $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');
    p4Answer($this, $this->world, $runId, $questions[2]['id'], p4AnswerFor($questions[2]), $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');
});

it('replays a start retried after the content was withdrawn instead of answering 404', function () {
    $key = learningKey();
    $id = p4StartLesson($this, $this->world, null, $key)->assertCreated()->json('data.id');
    DB::table('content_versions')->where('id', $this->world['version']->id)->update(['status' => ContentVersionStatus::Withdrawn->value, 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->world['reviewer']->id]);

    p4StartLesson($this, $this->world, null, $key)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.content_withdrawn', true)
        ->assertJsonPath('data.status', 'expired')
        ->assertJsonPath('data.closed_reason', 'content_withdrawn');
    p4StartLesson($this, $this->world)->assertNotFound();
});
