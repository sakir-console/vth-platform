<?php

/*
| Next-day refreshers (Phase 4, spec §6.7, §8.2 L5, D-163, D-192): due
| rules, material, full refresher runs vs check-only runs from a lesson's
| questions, a concept outside the current version, and a check-only run
| after a wrong answer sending the child to the lesson.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;

    foreach (range(1, 4) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }
});

it('refuses a concept that is not due, with its due date', function () {
    p4StartReview($this, $this->world, $this->concept)->assertStatus(409)
        ->assertJsonPath('code', 'learning_review.not_due')->assertJsonPath('due_on', null);

    p4DueConcept($this->world, $this->concept);
    DB::table('learning_concept_mastery')->update(['review_due_on' => now()->addDays(2)->toDateString()]);

    p4StartReview($this, $this->world, $this->concept)->assertStatus(409)->assertJsonPath('due_on', now()->addDays(2)->toDateString());
});

it('refuses a concept without review material and a concept outside the current version', function () {
    $second = $this->world['outline']['concepts']['second']->id;
    p4DueConcept($this->world, $second);

    p4StartReview($this, $this->world, $second)->assertStatus(409)->assertJsonPath('code', 'learning.no_material');

    $outside = learningConceptFor('p4_outside', $this->world['author']);
    p4StartReview($this, $this->world, $outside->id)->assertStatus(422)
        ->assertJsonPath('errors.learning_concept_id.0', __('learning.validation.concept_not_in_class'));
    p4StartReview($this, $this->world, 'not-a-ulid')->assertStatus(422)->assertJsonValidationErrors('learning_concept_id');

    expect(DB::table('learning_runs')->where('kind', 'review')->count())->toBe(0);
});

it('uses a placed refresher tagged with the concept as a full run', function () {
    p4DueConcept($this->world, $this->concept);
    $refresher = contentFor($this->world['curriculum'], $this->world['author'], ContentAnchor::Concept, ContentKind::Refresher);
    $version = contentVersionFor($refresher, $this->world['curriculumVersion'], $this->world['author'], null, ['status' => ContentVersionStatus::Published, 'estimated_minutes' => 4], $this->world['reviewer']);
    contentConceptFor($version, $this->world['outline']['concepts']['first']);
    p4Paragraph($version, 'primary', 1, 'ঝালাইয়ের ব্যাখ্যা');
    p4Question($version, 'choice', 1, $this->concept, ['prompt' => 'ঝালাইয়ের প্রশ্ন']);

    $start = p4StartReview($this, $this->world, $this->concept)->assertCreated()
        ->assertJsonPath('data.kind', 'review')
        ->assertJsonPath('data.mode', 'full')
        ->assertJsonPath('data.status', 'explaining')
        ->assertJsonPath('data.content_id', $refresher->id)
        ->assertJsonPath('data.max_rounds', 1)
        ->assertJsonPath('data.help', null)
        ->assertJsonPath('data.focus_concept.learning_concept_id', $this->concept);

    p4StartReview($this, $this->world, $this->concept)->assertOk()->assertJsonPath('data.id', $start->json('data.id'));
    p4AsStudent($this, $this->world);
    $this->getJson(p4Path($this->world))->assertOk()->assertJsonPath('data.refreshers_due.0.estimated_minutes', 4);
});

it('sends a check-only run to its lesson after a wrong answer and resumes it afterwards', function () {
    p4DueConcept($this->world, $this->concept);
    $review = p4StartReview($this, $this->world, $this->concept)->assertCreated()->assertJsonPath('data.mode', 'check_only');
    $reviewId = $review->json('data.id');
    $question = $review->json('data.round.questions.0');

    p4Answer($this, $this->world, $reviewId, $question['id'], p4AnswerFor($question, false))->assertOk()
        ->assertJsonPath('data.question.answer.correct', false)
        ->assertJsonPath('data.run.status', 'checking');
    p4Confuse($this, $this->world, $reviewId, 'primary')->assertStatus(409)->assertJsonPath('code', 'learning_run.invalid_step');

    $lesson = p4StartLesson($this, $this->world, $review->json('data.content_id'))->assertCreated()->assertJsonPath('data.mode', 'full')->json('data.id');
    p4Check($this, $this->world, $lesson, 1)->assertOk();

    $waiting = DB::table('learning_run_questions as q')->leftJoin('learning_responses as r', 'r.learning_run_question_id', '=', 'q.id')
        ->where('q.learning_run_id', $reviewId)->whereNull('r.id')->pluck('q.question_lineage_id')->all();
    $drawn = DB::table('learning_run_questions')->where('learning_run_id', $lesson)->pluck('question_lineage_id')->all();
    expect(array_intersect($drawn, $waiting))->toHaveCount(1);

    p4StartReview($this, $this->world, $this->concept)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.id', $reviewId)
        ->assertJsonPath('data.status', 'checking')
        ->assertJsonPath('data.round.questions.0.answer.correct', false);
});
