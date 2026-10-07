<?php

/*
| Mastery through the API (Phase 4, spec §6.4–§6.7, D-155, D-161–D-163):
| provisional then mastered on a later Asia/Dhaka date (the 17:59:59Z /
| 18:00:00Z boundary), same-day and in-run repeats are not evidence, the
| due dates, struggling after two failed evidence rounds, the fold equal
| to the projection, and the refresher drawing unrevealed lineages first.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Learning\Support\MasteryMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday 09:00 in Dhaka, frozen before the world is built: learner instants only move forward (D-170), so
    // the dated travels below must not start from a world stamped on the real clock.
    $this->travelTo('2026-10-07 03:00:00');
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
    p4Paragraph($this->world['version'], 'simpler_words', 1, 'সহজ কথায়');

    foreach (range(1, 5) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }
});

function p4Mastery(string $conceptId): object
{
    return DB::table('learning_concept_mastery')->where('learning_concept_id', $conceptId)->first();
}

it('confirms a pass on the next Asia/Dhaka date, and the refresher draws unrevealed lineages first', function () {
    $this->travelTo('2026-10-07 17:59:30');
    $runId = p4OpenRound($this, $this->world);
    $revealed = DB::table('learning_run_questions')->pluck('question_lineage_id')->all();
    p4AnswerRound($this, $this->world, $runId)->assertJsonPath('data.run.outcome', 'passed');

    $row = p4Mastery($this->concept);
    expect($row->state)->toBe('provisional')->and($row->provisional_on)->toBe('2026-10-07')->and($row->review_due_on)->toBe('2026-10-08');

    $this->travelTo('2026-10-07 17:59:59');
    p4StartReview($this, $this->world, $this->concept)->assertStatus(409)
        ->assertJsonPath('code', 'learning_review.not_due')->assertJsonPath('due_on', '2026-10-08');

    $this->travelTo('2026-10-07 18:00:00');
    $review = p4StartReview($this, $this->world, $this->concept)->assertCreated()
        ->assertJsonPath('data.kind', 'review')
        ->assertJsonPath('data.mode', 'check_only')
        ->assertJsonPath('data.status', 'checking')
        ->assertJsonPath('data.lesson', null);

    $drawn = DB::table('learning_run_questions')->where('learning_run_id', $review->json('data.id'))->pluck('question_lineage_id')->all();
    expect(array_values(array_diff($drawn, $revealed)))->toHaveCount(2);

    p4AnswerRound($this, $this->world, $review->json('data.id'))->assertJsonPath('data.run.outcome', 'passed');

    $row = p4Mastery($this->concept);
    expect($row->state)->toBe('mastered')->and($row->mastered_on)->toBe('2026-10-08')->and($row->provisional_on)->toBeNull()->and($row->review_due_on)->toBeNull();
});

it('keeps a same-day pass provisional and never counts a same-day repeat as evidence', function () {
    $this->travelTo('2026-10-07 04:00:00');
    p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world))->assertJsonPath('data.run.outcome', 'passed');

    // A second run of the same lesson later that day reuses the lineages answered today.
    $this->travelTo('2026-10-07 06:00:00');
    $second = p4OpenRound($this, $this->world);
    p4AnswerRound($this, $this->world, $second);

    expect(DB::table('learning_responses')->where('learning_run_id', $second)->where('is_evidence', false)->count())->toBe(1)
        ->and(p4Mastery($this->concept)->provisional_on)->toBe('2026-10-07')
        ->and(p4Mastery($this->concept)->state)->toBe('provisional');
});

it('marks a lineage redrawn in the same run across midnight as not evidence', function () {
    DB::table('content_check_question_translations')->delete();
    DB::table('content_check_option_translations')->delete();
    DB::table('content_check_options')->delete();
    DB::table('content_check_question_concepts')->delete();
    DB::table('content_check_questions')->delete();

    foreach (range(1, 3) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $this->travelTo('2026-10-07 17:50:00');
    $runId = p4OpenRound($this, $this->world);
    p4AnswerRound($this, $this->world, $runId, [false, false, false]);

    $this->travelTo('2026-10-07 18:10:00');
    p4Check($this, $this->world, $runId, 2)->assertOk();
    p4AnswerRound($this, $this->world, $runId);

    expect(DB::table('learning_responses')->where('round_number', 2)->where('is_evidence', true)->count())->toBe(0)
        ->and(DB::table('learning_responses')->where('round_number', 2)->value('answered_on'))->toBe('2026-10-08')
        ->and(DB::table('learning_concept_evidence')->count())->toBe(1);
});

it('becomes struggling after two failed evidence rounds, stays due the next day, and folds to the projection', function () {
    $this->travelTo('2026-10-07 04:00:00');
    p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world), [false, false, true]);

    $row = p4Mastery($this->concept);
    expect($row->state)->toBe('learning')->and($row->consecutive_failed)->toBe(1)->and($row->review_due_on)->toBe('2026-10-08');

    $this->travelTo('2026-10-08 04:00:00');
    $review = p4StartReview($this, $this->world, $this->concept)->assertCreated()->json('data.id');
    p4AnswerRound($this, $this->world, $review, [false, false, false])->assertJsonPath('data.run.outcome', 'not_yet');

    $row = p4Mastery($this->concept);
    expect($row->state)->toBe('struggling')->and($row->consecutive_failed)->toBe(2)->and($row->review_due_on)->toBe('2026-10-09');

    $fold = MasteryMachine::fold(DB::table('learning_concept_evidence')->orderBy('occurred_at')->orderBy('id')->get())[$this->concept];
    expect($fold['state'])->toBe($row->state)
        ->and($fold['consecutive_failed'])->toBe($row->consecutive_failed)
        ->and($fold['rounds_failed'])->toBe($row->rounds_failed)
        ->and($fold['review_due_on'])->toBe($row->review_due_on)
        ->and($fold['last_evidence_id'])->toBe($row->last_evidence_id);
});
