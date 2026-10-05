<?php

/*
| Content kinds in learning flows (Phase 5, spec §5.2, §5.5, D-203, C2):
| question sets never reach the learner tree, lesson progress, lesson runs,
| probes, learn or review material; practice sets never reach the tree,
| lesson counts or probes, and are reached only as practice material; a
| practice run is never `content_unplaced`; the lesson and practice caches
| of ConceptMaterial never mix, whatever the call order.
*/

require_once __DIR__.'/PracticeHelpers.php';

use App\Modules\Content\Support\LessonPlacement;
use App\Modules\Learning\Support\ConceptMaterial;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p5LearnerWorld();
    $this->first = $this->world['outline']['concepts']['first']->id;
    $this->bank = p5BankSet($this->world);
    p4Question($this->bank, 'choice', 2, $this->first, ['prompt' => 'প্রশ্নভান্ডারের প্রশ্ন ২']);
    $this->practice = p5PracticeSet($this->world, $this->world['catalogue']['m1']);
});

it('keeps question sets and practice sets out of the learner tree and lesson counts', function () {
    $subject = p4Subject($this, $this->world)->assertOk();

    expect(array_keys($subject->json('data.lesson_progress')))->toBe([$this->world['content']->id]);
    expect($subject->getContent())->not->toContain($this->bank->content_id)->not->toContain($this->practice['content_id']);

    $home = p4Home($this, $this->world)->assertOk()->assertJsonPath('data.subjects.0.lessons_placed', 1);
    expect($home->getContent())->not->toContain($this->bank->content_id);
});

it('refuses a lesson run on a question set or a practice set', function () {
    p4StartLesson($this, $this->world, $this->bank->content_id)->assertNotFound();
    p4StartLesson($this, $this->world, $this->practice['content_id'])->assertNotFound();
});

it('gives probe, learn and review material from lessons only', function () {
    $material = new ConceptMaterial(app(LessonPlacement::class));
    $curriculum = $this->world['curriculum']->id;
    $version = $this->world['curriculumVersion']->id;

    // The bank and practice sets carry more questions of the concept than the lesson; they still never qualify.
    expect($material->probe($curriculum, $version, $this->first)['content_id'])->toBe($this->world['content']->id)
        ->and($material->learn($curriculum, $version, $this->first)['content_id'])->toBe($this->world['content']->id)
        ->and($material->review($curriculum, $version, $this->first))->toMatchArray(['content_id' => $this->world['content']->id, 'mode' => 'check_only']);
});

it('keeps the lesson and practice caches apart in both call orders', function () {
    $curriculum = $this->world['curriculum']->id;
    $version = $this->world['curriculumVersion']->id;
    $m1 = $this->world['catalogue']['m1']->learning_misconception_id;

    $practiceFirst = new ConceptMaterial(app(LessonPlacement::class));
    expect($practiceFirst->practice($curriculum, $version, $m1)['content_id'])->toBe($this->practice['content_id'])
        ->and($practiceFirst->learn($curriculum, $version, $this->first)['content_id'])->toBe($this->world['content']->id)
        ->and($practiceFirst->practice($curriculum, $version, $this->world['catalogue']['m2']->learning_misconception_id))->toBeNull();

    $learnFirst = new ConceptMaterial(app(LessonPlacement::class));
    expect($learnFirst->learn($curriculum, $version, $this->first)['content_id'])->toBe($this->world['content']->id)
        ->and($learnFirst->practice($curriculum, $version, $m1))->toMatchArray([
            'content_id' => $this->practice['content_id'],
            'content_version_id' => $this->practice['version']->id,
            'estimated_minutes' => 5,
            'learning_concept_id' => $this->first,
        ]);
});

it('never presents a practice run as content_unplaced', function () {
    p5MakeRecurring($this, $this->world);
    $runId = p5StartPractice($this, $this->world, $this->world['catalogue']['m1']->learning_misconception_id)->assertCreated()->json('data.id');

    p4ShowRun($this, $this->world, $runId)->assertOk()->assertJsonPath('data.status', 'explaining')->assertJsonPath('data.closed_reason', null);
    p4Check($this, $this->world, $runId, 1)->assertOk()->assertJsonPath('data.status', 'checking');
});
