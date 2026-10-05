<?php

/*
| One subject of the student's class (Phase 4, spec §6.10, §8.2 L2, §9.1
| LearnerSubject): the exact shape; the textbook page search (1–999,
| Bengali digits); the status of every placed content by the precedence
| passed → started → read → not_yet → new, plain and walk runs alike;
| the concept states in version order.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concepts = $this->world['outline']['concepts'];
    p4Question($this->world['version'], 'choice', 1, $this->concepts['first']->id);
});

it('answers the exact LearnerSubject shape', function () {
    p4DueConcept($this->world, $this->concepts['first']->id);
    p4DueConcept($this->world, $this->concepts['second']->id, 'struggling');

    $response = p4Subject($this, $this->world)->assertOk()->assertHeader('Pragma', 'no-cache')->assertExactJsonStructure(['data' => [
        'class_subject', 'textbook_page', 'curriculum', 'lesson_progress',
        'concepts' => ['*' => ['concept' => P4_CONCEPT_REF, 'state', 'review_due_on', 'has_prerequisites']],
        'refreshers_due' => ['*' => ['class_subject_id', 'subject' => P4_SUBJECT, 'concept' => P4_CONCEPT_REF, 'due_on', 'estimated_minutes']],
        'remediation',
        'foundation_offers' => ['*' => ['class_subject_id', 'subject' => P4_SUBJECT, 'concept' => P4_CONCEPT_REF]],
        // Phase 5 (spec §7.3): the mistakes that keep coming back (none here; PracticeOfferTest pins their shape).
        'mistakes',
    ]]);

    $response->assertJsonPath('data.mistakes', [])
        ->assertJsonPath('data.class_subject.id', $this->world['classSubject']->id)
        ->assertJsonPath('data.textbook_page', null)
        ->assertJsonPath('data.curriculum.version_id', $this->world['curriculumVersion']->id)
        ->assertJsonPath('data.lesson_progress', [$this->world['content']->id => 'not_yet'])
        ->assertJsonPath('data.remediation', null)
        ->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $this->concepts['second']->id);

    expect(array_map(fn (array $row): array => [$row['concept']['learning_concept_id'], $row['state'], $row['review_due_on'], $row['has_prerequisites']], $response->json('data.concepts')))->toBe([
        [$this->concepts['first']->id, 'learning', now()->subDay()->toDateString(), false],
        [$this->concepts['second']->id, 'struggling', now()->subDay()->toDateString(), true],
        [$this->concepts['foundation']->id, 'not_started', null, false],
    ]);
});

it('narrows the tree to a textbook page written in Bengali digits, and refuses pages outside 1–999', function () {
    p4Subject($this, $this->world, null, ['textbook_page' => '৫'])->assertOk()
        ->assertJsonPath('data.textbook_page', 5)
        ->assertJsonPath('data.lesson_progress', [$this->world['content']->id => 'new'])
        ->assertJsonCount(1, 'data.curriculum.chapters.0.topics');
    p4Subject($this, $this->world, null, ['textbook_page' => '999'])->assertOk()->assertJsonPath('data.textbook_page', 999);

    foreach (['0', '১০০০', 'abc', '-3'] as $page) {
        p4Subject($this, $this->world, null, ['textbook_page' => $page])->assertStatus(422)
            ->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors('textbook_page');
    }
});

it('gives every placed content its status by precedence, plain and walk runs alike', function () {
    $topics = $this->world['outline']['topics'];
    $contents = [];

    foreach (['passed', 'started', 'read', 'not_yet', 'idle', 'walk', 'fresh'] as $index => $name) {
        $contents[$name] = p4Content($this->world, ContentKind::Lesson, $topics[$index % 2], [$this->concepts['first']], [], 'পাঠ '.$name);
    }

    $refresher = p4Content($this->world, ContentKind::Refresher, null, [$this->concepts['first']]);
    $run = fn (string $name, array $state) => learningRunFor($this->world, [
        'content_id' => $contents[$name]['content']->id, 'content_version_id' => $contents[$name]['version']->id, 'start_key' => learningKey(), ...$state,
    ]);
    $done = fn (string $outcome): array => ['status' => 'completed', 'outcome' => $outcome, 'round_number' => 1, 'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()];

    // passed beats an open run and a not_yet; started beats read; read beats not_yet.
    $run('passed', $done('not_yet'));
    $run('passed', $done('passed'));
    $run('passed', []);
    $run('started', $done('read'));
    $run('started', []);
    $run('read', $done('not_yet'));
    $run('read', $done('read'));
    $run('not_yet', $done('not_yet'));
    // An idle open run is not `started`.
    $run('idle', $done('not_yet'));
    $run('idle', ['last_activity_at' => learningStamp(now()->subHours(30))]);
    // A walk's open run is reached from the walk page; its completed run counts like a plain one.
    $walk = remediationFor($this->world);
    $run('walk', ['learning_remediation_id' => $walk->id, 'focus_learning_concept_id' => $this->concepts['first']->id]);
    $walkLesson = p4Content($this->world, ContentKind::Lesson, $topics[0], [$this->concepts['first']], [], 'হাঁটার পাঠ');
    learningRunFor($this->world, ['content_id' => $walkLesson['content']->id, 'content_version_id' => $walkLesson['version']->id, 'start_key' => learningKey(),
        'learning_remediation_id' => $walk->id, 'focus_learning_concept_id' => $this->concepts['first']->id, ...$done('passed')]);
    learningRunFor($this->world, ['content_id' => $refresher['content']->id, 'content_version_id' => $refresher['version']->id, 'content_anchor' => 'concept', 'start_key' => learningKey(), ...$done('read')]);

    $statuses = p4Subject($this, $this->world)->assertOk()->json('data.lesson_progress');

    $expected = [
        $this->world['content']->id => 'new',
        $contents['passed']['content']->id => 'passed',
        $contents['started']['content']->id => 'started',
        $contents['read']['content']->id => 'read',
        $contents['not_yet']['content']->id => 'not_yet',
        $contents['idle']['content']->id => 'not_yet',
        $contents['walk']['content']->id => 'new',
        $contents['fresh']['content']->id => 'new',
        $walkLesson['content']->id => 'passed',
        $refresher['content']->id => 'read',
    ];
    ksort($expected);
    ksort($statuses);
    expect($statuses)->toBe($expected);

    // Every placed content, even under a page filter that hides it from the tree.
    $paged = p4Subject($this, $this->world, null, ['textbook_page' => 5])->json('data.lesson_progress');
    ksort($paged);
    expect($paged)->toBe($expected);

    // lessons_finished counts content kind `lesson` passed or read, the walk's lesson included, never the refresher.
    // lessons_placed is out of the same lessons (nine), never the refresher that the library's lesson_count includes;
    // the progress page (L3) counts the same nine.
    p4Home($this, $this->world)->assertJsonPath('data.subjects.0.lessons_finished', 4)
        ->assertJsonPath('data.subjects.0.lessons_placed', 9)
        ->assertJsonPath('data.subjects.0.curriculum.lesson_count', 10);
    p4Progress($this, $this->world)->assertJsonPath('data.subjects.0.lessons', ['finished' => 4, 'placed' => 9]);
    expect(DB::table('learning_runs')->count())->toBe(13);
});
