<?php

/*
| The student's progress page (Phase 4, spec §6.10, §8.2 L3, §9.1
| LearnerProgress): the exact shape; lessons finished out of the placed
| contents of content kind `lesson` (a refresher is never counted; a lesson
| finished only inside a walk is), the same count as the home and the
| guardian card; concept states over the current version.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentKind;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concepts = $this->world['outline']['concepts'];
    p4Question($this->world['version'], 'choice', 1, $this->concepts['first']->id);
});

it('answers the exact LearnerProgress shape and counts lessons of content kind lesson only', function () {
    $second = p4Content($this->world, ContentKind::Lesson, $this->world['outline']['topics'][1], [$this->concepts['first']]);
    $refresher = p4Content($this->world, ContentKind::Refresher, null, [$this->concepts['first']]);
    $walk = remediationFor($this->world);
    // The world's lesson was finished only inside a walk; the second lesson is not finished; the refresher was read.
    p4CompletedRun($this->world, ['learning_remediation_id' => $walk->id, 'focus_learning_concept_id' => $this->concepts['first']->id]);
    p4CompletedRun($this->world, ['content_id' => $second['content']->id, 'content_version_id' => $second['version']->id, 'outcome' => 'not_yet']);
    p4CompletedRun($this->world, ['content_id' => $refresher['content']->id, 'content_version_id' => $refresher['version']->id, 'content_anchor' => 'concept', 'outcome' => 'read']);
    p4DueConcept($this->world, $this->concepts['first']->id, 'provisional');

    $response = p4Progress($this, $this->world)->assertOk()->assertHeader('Pragma', 'no-cache')->assertExactJsonStructure(['data' => [
        'today',
        'current_class' => ['enrollment_id', 'session' => ['id', 'name'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'section' => ['id', 'name']],
        'subjects' => ['*' => [
            'class_subject_id', 'subject' => P4_SUBJECT, 'lessons' => ['finished', 'placed'],
            'concepts' => ['*' => ['concept' => P4_CONCEPT_REF, 'state', 'review_due_on', 'has_prerequisites']],
        ]],
    ]]);

    $response->assertJsonPath('data.subjects.0.class_subject_id', $this->world['classSubject']->id)
        ->assertJsonPath('data.subjects.0.lessons', ['finished' => 1, 'placed' => 2])
        ->assertJsonPath('data.subjects.0.concepts.0.state', 'provisional')
        ->assertJsonPath('data.subjects.0.concepts.0.concept.learning_concept_id', $this->concepts['first']->id)
        ->assertJsonCount(3, 'data.subjects.0.concepts');

    p4Home($this, $this->world)->assertJsonPath('data.subjects.0.lessons_finished', 1)
        ->assertJsonPath('data.subjects.0.curriculum.lesson_count', 3);

    $guardian = guardianUser();
    guardianLinkFor($guardian, $this->world['student'], $this->world['institute']);
    p4GuardianCard($this, $guardian, $this->world['student'])->assertOk()->assertJsonPath('data.week.lessons_finished', 1);
});

it('keeps a lesson finished while it is opened again', function () {
    p4CompletedRun($this->world, ['outcome' => 'read']);
    p4StartLesson($this, $this->world)->assertCreated();

    p4Subject($this, $this->world)->assertJsonPath('data.lesson_progress.'.$this->world['content']->id, 'started');
    p4Progress($this, $this->world)->assertJsonPath('data.subjects.0.lessons', ['finished' => 1, 'placed' => 1]);
});

it('answers without subjects when there is no current class', function () {
    $next = p4NewClass($this->world);
    $next['enrollment']->forceFill(['status' => 'completed', 'ended_at' => now()])->save();

    p4Progress($this, $next)->assertOk()->assertExactJsonStructure(['data' => ['today', 'current_class', 'subjects']])
        ->assertJsonPath('data.current_class', null)->assertJsonPath('data.subjects', []);
});
