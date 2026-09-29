<?php

/*
| Mini-game answers (Phase 4, spec §5.6, §6.13, D-191): match, order and
| blank through the API, all-or-nothing, the feedback rules, the stored
| arrangement as item positions, invalid arrangements, answer fields of
| the wrong type, replays of an identical arrangement, the shown item order
| and evidence like any other answer.
*/

require_once __DIR__.'/LearnerHelpers.php';

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
    p4Question($this->world['version'], 'match', 1, $this->concept);
    p4Question($this->world['version'], 'order', 2, $this->concept);
    p4Question($this->world['version'], 'blank', 3, $this->concept);
    $this->runId = p4OpenRound($this, $this->world);
    $this->questions = collect(p4ShowRun($this, $this->world, $this->runId)->json('data.round.questions'))->keyBy('type');
});

it('shows pairs, items and the sentence under keys only, never in the solved order', function () {
    $match = $this->questions['match'];
    $order = $this->questions['order'];
    $blank = $this->questions['blank'];

    expect(array_column($match['pairs']['left'], 'text'))->toBe(['বাম 1ক', 'বাম 1খ', 'বাম 1গ'])
        ->and(array_column($match['pairs']['right'], 'text'))->not->toBe(['ডান 1ক', 'ডান 1খ', 'ডান 1গ'])
        ->and(array_column($order['items'], 'text'))->not->toBe(['ধাপ 2ক', 'ধাপ 2খ', 'ধাপ 2গ'])
        ->and($match['items'])->toBe([])->and($match['options'])->toBe([])
        ->and($order['pairs'])->toBeNull()
        ->and($blank['sentence'])->toBe(['before' => 'প্রশ্ন 3: ৩ × ৪ = ', 'after' => ' হয়']);

    foreach ([...$match['pairs']['left'], ...$match['pairs']['right'], ...$order['items'], ...$blank['options']] as $entry) {
        expect(array_keys($entry))->toBe(['key', 'text']);
    }
});

it('grades a match all-or-nothing and gives the hint, never a pair\'s feedback', function () {
    $match = $this->questions['match'];

    $wrong = p4Answer($this, $this->world, $this->runId, $match['id'], p4AnswerFor($match, false))->assertOk()
        ->assertJsonPath('data.question.answer.correct', false)
        ->assertJsonPath('data.question.answer.feedback', 'ইঙ্গিত 1: আবার গুনে দেখো')
        ->assertJsonPath('data.question.answer.arrangement', p4AnswerFor($match, false)['arrangement']);

    expect(json_encode($wrong->json(), JSON_UNESCAPED_UNICODE))->not->toContain('জোড়ার কারণ')->not->toContain('match_text');
    expect(DB::table('learning_responses')->value('arrangement'))->toBe('2,1,3');
});

it('stores a right order as 1,2,3 whatever the shown keys, and gives the hint for a wrong order', function () {
    $order = $this->questions['order'];

    p4Answer($this, $this->world, $this->runId, $order['id'], p4AnswerFor($order))->assertOk()
        ->assertJsonPath('data.question.answer.correct', true)
        ->assertJsonPath('data.question.answer.feedback', null);
    expect(DB::table('learning_responses')->value('arrangement'))->toBe('1,2,3');
});

it('gives the chosen tile\'s feedback for a blank', function () {
    $blank = $this->questions['blank'];

    p4Answer($this, $this->world, $this->runId, $blank['id'], p4AnswerFor($blank, false))->assertOk()
        ->assertJsonPath('data.question.answer.correct', false)
        ->assertJsonPath('data.question.answer.feedback', 'ভুলের কারণ 3ক');
});

it('refuses invalid arrangements and answer fields of another type', function () {
    $match = $this->questions['match'];
    $blank = $this->questions['blank'];

    foreach ([[1, 1, 2], [1, 2], [1, 2, 6], [1, 2, 4]] as $arrangement) {
        p4Answer($this, $this->world, $this->runId, $match['id'], ['arrangement' => $arrangement])->assertStatus(422)
            ->assertJsonPath('errors.arrangement.0', __('learning.validation.arrangement_invalid'));
    }

    p4Answer($this, $this->world, $this->runId, $match['id'], ['option_key' => 1])->assertStatus(422)
        ->assertJsonPath('errors.option_key.0', __('validation.prohibited', ['attribute' => __('learning.fields.option_key')]));
    p4Answer($this, $this->world, $this->runId, $blank['id'], ['arrangement' => [1, 2, 3]])->assertStatus(422)->assertJsonValidationErrors('arrangement');
    p4Answer($this, $this->world, $this->runId, $match['id'], ['option_key' => 1, 'arrangement' => [1, 2, 3]])->assertStatus(422);

    expect(DB::table('learning_responses')->count())->toBe(0);
});

it('replays an identical arrangement under a new key', function () {
    $order = $this->questions['order'];
    $answer = p4AnswerFor($order);

    $first = p4Answer($this, $this->world, $this->runId, $order['id'], $answer)->assertOk()->json('data.question');
    p4Answer($this, $this->world, $this->runId, $order['id'], $answer)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.question', $first);
    p4Answer($this, $this->world, $this->runId, $order['id'], p4AnswerFor($order, false))->assertStatus(409)->assertJsonPath('code', 'learning_run.question_answered');
});

it('counts mini-game answers as evidence and shows a pair\'s feedback in the same-day review only', function () {
    $done = p4AnswerRound($this, $this->world, $this->runId, [false, true, true]);

    $done->assertJsonPath('data.run.outcome', 'passed');
    expect(DB::table('learning_responses')->where('is_evidence', true)->count())->toBe(3)
        ->and(DB::table('learning_concept_evidence')->value('answered_count'))->toBe(3)
        ->and(DB::table('learning_concept_evidence')->value('correct_count'))->toBe(2);

    $review = collect($done->json('data.run.review'))->keyBy('type');
    expect($review['match']['correct_items'][1])->toBe(['text' => 'বাম 1খ', 'match_text' => 'ডান 1খ', 'feedback' => 'জোড়ার কারণ 1খ'])
        ->and($review['match']['given']['item_texts'])->toBe(['ডান 1খ', 'ডান 1ক', 'ডান 1গ'])
        ->and($review['order']['correct_items'][0])->toBe(['text' => 'ধাপ 2ক', 'match_text' => null, 'feedback' => null])
        ->and($review['order']['given']['item_texts'])->toBe(['ধাপ 2ক', 'ধাপ 2খ', 'ধাপ 2গ']);
});
