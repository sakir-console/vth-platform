<?php

/*
| Answering (Phase 4, spec §6.5, §8.2 L9, §8.3, D-154, D-155): grading of
| choice and number answers by shown key, one answer per question, the
| replay of an identical answer, 409 question_answered, the automatic
| re-explanation after a failed round, outcomes, and the first projection
| row written after its evidence row.
*/

require_once __DIR__.'/LearnerHelpers.php';

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P4_ANSWER_RESULT_KEYS = ['question', 'run', 'variant', 'rewards'];

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
    p4Paragraph($this->world['version'], 'simpler_words', 2, 'সহজ কথায় ব্যাখ্যা');
    p4Question($this->world['version'], 'choice', 1, $this->concept);
    p4Question($this->world['version'], 'number', 2, $this->concept, ['number' => -12]);
    p4Question($this->world['version'], 'choice', 3, $this->concept);
});

it('draws a round of three questions without answers and grades a choice by its shown key', function () {
    $runId = p4OpenRound($this, $this->world);
    $round = p4ShowRun($this, $this->world, $runId)->assertOk()
        ->assertJsonPath('data.status', 'checking')
        ->assertJsonPath('data.round.number', 1)
        ->assertJsonPath('data.round.status', 'open')
        ->assertJsonCount(3, 'data.round.questions')
        ->json('data.round');

    $choice = $round['questions'][0];
    expect(array_keys($choice))->toBe(['id', 'position', 'type', 'lang', 'prompt', 'options', 'items', 'pairs', 'sentence', 'answer'])
        ->and($choice['answer'])->toBeNull()
        ->and(array_keys($choice['options'][0]))->toBe(['key', 'text']);

    $result = p4Answer($this, $this->world, $runId, $choice['id'], p4AnswerFor($choice, false))->assertOk()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.question.answer.correct', false)
        ->assertJsonPath('data.question.answer.number', null)
        ->assertJsonPath('data.question.answer.arrangement', null)
        ->assertJsonPath('data.variant', null)
        ->assertJsonPath('data.rewards', ['stars' => 0, 'awards' => [], 'badges' => []]);

    expect(array_keys($result->json('data')))->toBe(P4_ANSWER_RESULT_KEYS)
        ->and($result->json('data.question.answer.feedback'))->toStartWith('ভুলের কারণ 1')
        ->and($result->json('data.question.answer.option_key'))->toBe(p4AnswerFor($choice, false)['option_key']);

    $row = DB::table('learning_responses')->first();
    expect($row->is_correct)->toBe(0)->and($row->is_evidence)->toBe(1)->and($row->option_id)->not->toBeNull();
});

it('grades a number answer written in Bengali digits, with negatives', function () {
    $runId = p4OpenRound($this, $this->world);
    $number = collect(p4ShowRun($this, $this->world, $runId)->json('data.round.questions'))->firstWhere('type', 'number');

    p4Answer($this, $this->world, $runId, $number['id'], ['number' => '-১২'])->assertOk()
        ->assertJsonPath('data.question.answer.correct', true)
        ->assertJsonPath('data.question.answer.number', -12)
        ->assertJsonPath('data.question.answer.feedback', null)
        ->assertJsonPath('data.rewards.awards', [['reason' => 'correct_answer', 'amount' => 1]]);
});

it('gives the hint for a wrong number and refuses a malformed one', function () {
    $runId = p4OpenRound($this, $this->world);
    $number = collect(p4ShowRun($this, $this->world, $runId)->json('data.round.questions'))->firstWhere('type', 'number');

    p4Answer($this, $this->world, $runId, $number['id'], ['number' => '১২.৫'])->assertStatus(422)
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonPath('errors.number.0', __('learning.validation.number_format'));
    p4Answer($this, $this->world, $runId, $number['id'], ['option_key' => 1])->assertStatus(422)->assertJsonValidationErrors('option_key');
    p4Answer($this, $this->world, $runId, $number['id'], ['number' => 5])->assertOk()
        ->assertJsonPath('data.question.answer.correct', false)
        ->assertJsonPath('data.question.answer.feedback', 'ইঙ্গিত 2: আবার গুনে দেখো');
});

it('refuses option_id, server fields and an option key outside the question', function () {
    $runId = p4OpenRound($this, $this->world);
    $choice = p4ShowRun($this, $this->world, $runId)->json('data.round.questions.0');
    $optionId = DB::table('content_check_options')->value('id');

    p4Answer($this, $this->world, $runId, $choice['id'], ['option_key' => 1, 'option_id' => $optionId])->assertStatus(422)->assertJsonValidationErrors('option_id');
    p4Answer($this, $this->world, $runId, $choice['id'], ['option_key' => 1, 'is_correct' => true])->assertStatus(422)->assertJsonValidationErrors('is_correct');
    p4Answer($this, $this->world, $runId, $choice['id'], ['option_key' => 4])->assertStatus(422)
        ->assertJsonPath('errors.option_key.0', __('learning.validation.option_not_in_question'));
    p4Answer($this, $this->world, $runId, learningTestUlid('elsewhere'), ['option_key' => 1])->assertStatus(422)->assertJsonValidationErrors('run_question_id');

    expect(DB::table('learning_responses')->count())->toBe(0);
});

it('replays an identical answer under a new key and refuses a different one with question_answered', function () {
    $runId = p4OpenRound($this, $this->world);
    $number = collect(p4ShowRun($this, $this->world, $runId)->json('data.round.questions'))->firstWhere('type', 'number');

    $first = p4Answer($this, $this->world, $runId, $number['id'], ['number' => -12])->assertOk()->json('data');
    $replay = p4Answer($this, $this->world, $runId, $number['id'], ['number' => '-১২'])->assertOk()->assertHeader('Idempotent-Replayed', 'true')->json('data');

    expect($replay['question'])->toBe($first['question'])->and($replay['rewards'])->toBe($first['rewards']);
    p4Answer($this, $this->world, $runId, $number['id'], ['number' => 7])->assertStatus(409)
        ->assertJsonPath('code', 'learning_run.question_answered')
        ->assertJsonPath('run_question_id', $number['id']);

    expect(DB::table('learning_responses')->count())->toBe(1);
});

it('re-explains with the next variant after a failed first round, then completes not yet after the second', function () {
    $runId = p4OpenRound($this, $this->world);
    $last = p4AnswerRound($this, $this->world, $runId, [false, false, true]);

    $last->assertJsonPath('data.run.status', 'explaining')
        ->assertJsonPath('data.run.current_variant', 'simpler_words')
        ->assertJsonPath('data.run.rounds_used', 1)
        ->assertJsonPath('data.variant.variant', 'simpler_words');
    expect(DB::table('learning_confusions')->where('trigger_kind', 'check_round')->count())->toBe(1);

    p4Check($this, $this->world, $runId, 2)->assertOk()->assertJsonPath('data.status', 'checking')->assertJsonPath('data.round.number', 2);
    $done = p4AnswerRound($this, $this->world, $runId, [false, false, false]);

    $done->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.outcome', 'not_yet')
        ->assertJsonPath('data.variant', null)
        ->assertJsonPath('data.run.round.status', 'not_yet');
    expect($done->json('data.run.result.concepts.0.evidence'))->toBeTrue()
        ->and($done->json('data.run.result.concepts.0.state_after'))->toBe('learning')
        ->and(DB::table('learning_responses')->where('round_number', 2)->where('is_evidence', true)->count())->toBe(0)
        ->and(DB::table('learning_concept_evidence')->count())->toBe(1);
});

it('passes a round with two of three right and writes the first projection row after its evidence row', function () {
    DB::enableQueryLog();
    $runId = p4OpenRound($this, $this->world);
    $last = p4AnswerRound($this, $this->world, $runId, [true, false, true]);

    $last->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.outcome', 'passed')
        ->assertJsonPath('data.run.result.outcome', 'passed')
        ->assertJsonPath('data.run.result.concepts.0.state_before', 'not_started')
        ->assertJsonPath('data.run.result.concepts.0.state_after', 'provisional')
        ->assertJsonPath('data.run.result.concepts.0.evidence', true);

    $inserts = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_starts_with($sql, 'insert into `learning_concept_'))->values();
    expect($inserts[0])->toContain('learning_concept_evidence')->and($inserts[1])->toContain('learning_concept_mastery');

    $mastery = DB::table('learning_concept_mastery')->first();
    expect($mastery->state)->toBe('provisional')->and($mastery->last_evidence_id)->toBe(DB::table('learning_concept_evidence')->value('id'));
});

it('refuses answers on a run that is not checking and on another student\'s run', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $drawnElsewhere = learningTestUlid('q');

    p4Answer($this, $this->world, $runId, $drawnElsewhere, ['option_key' => 1])->assertStatus(409)
        ->assertJsonPath('code', 'learning_run.invalid_step')
        ->assertJsonPath('status', 'explaining')
        ->assertJsonPath('current_variant', 'primary');

    $second = p4World('01822222222', '012346', 'sp4second', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    p4Answer($this, $second, $runId, $drawnElsewhere, ['option_key' => 1])->assertNotFound();
});
