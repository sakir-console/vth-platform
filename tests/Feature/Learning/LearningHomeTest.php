<?php

/*
| The learning home (Phase 4, spec §6.7, §6.8, §6.10, §6.14, §8.2 L1, §9.1
| LearningHome): the exact shape; the run to continue (the most recent open
| usable run); refreshers due filtered by the current version and by
| review material, capped with their total; foundation offers; walks in
| scope and not stale only; the child's own reward summary.
*/

require_once __DIR__.'/LearnerHelpers.php';

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday 09:00 in Dhaka, frozen before the world is built: learner instants only move forward (D-170), so
    // the dated travels below must not start from a world stamped on the real clock.
    $this->travelTo('2026-10-07 03:00:00');
    $this->world = p4World();
    $this->concepts = $this->world['outline']['concepts'];
    p4Question($this->world['version'], 'choice', 1, $this->concepts['first']->id);
});

it('answers the exact LearningHome shape with every list filled', function () {
    $this->travelTo('2026-10-07 04:00:00');
    p4DueConcept($this->world, $this->concepts['first']->id);
    p4DueConcept($this->world, $this->concepts['second']->id, 'struggling');
    $run = p4CompletedRun($this->world);
    starFor($run, 'lesson_finished', $this->world['content']->id, ['amount' => 3]);
    $open = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');

    $response = p4Home($this, $this->world)->assertOk()->assertHeader('Pragma', 'no-cache')->assertExactJsonStructure(['data' => [
        'today',
        'current_class' => ['enrollment_id', 'session' => ['id', 'name'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'section' => ['id', 'name']],
        'continue_run' => ['id', 'kind', 'class_subject_id', 'subject' => P4_SUBJECT, 'content_id', 'title', 'lang', 'focus_concept', 'focus_misconception', 'last_activity_at'],
        'subjects' => ['*' => ['class_subject_id', 'subject' => P4_SUBJECT, 'curriculum', 'lessons_placed', 'lessons_finished', 'concepts' => ['not_started', 'learning', 'provisional', 'mastered', 'struggling']]],
        'refreshers_due' => ['*' => ['class_subject_id', 'subject' => P4_SUBJECT, 'concept' => P4_CONCEPT_REF, 'due_on', 'estimated_minutes']],
        'refreshers_due_total',
        'remediations',
        'foundation_offers' => ['*' => ['class_subject_id', 'subject' => P4_SUBJECT, 'concept' => P4_CONCEPT_REF]],
        // Phase 5 (spec §7.3): the practice offers (none in this world; their shape is pinned by PracticeOfferTest).
        'practice_offers',
        'rewards' => ['stars_total', 'streak', 'studied_today'],
    ]]);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertJsonPath('data.today', '2026-10-07')
        ->assertJsonPath('data.current_class.enrollment_id', $this->world['enrollment']->id)
        ->assertJsonPath('data.continue_run.id', $open)
        ->assertJsonPath('data.continue_run.title', 'পরীক্ষামূলক পাঠ')
        ->assertJsonPath('data.continue_run.lang', 'bn')
        ->assertJsonPath('data.continue_run.focus_concept', null)
        ->assertJsonPath('data.continue_run.focus_misconception', null)
        ->assertJsonPath('data.practice_offers', [])
        ->assertJsonPath('data.subjects.0.class_subject_id', $this->world['classSubject']->id)
        ->assertJsonPath('data.subjects.0.curriculum.lesson_count', 1)
        ->assertJsonPath('data.subjects.0.lessons_placed', 1)
        ->assertJsonPath('data.subjects.0.lessons_finished', 1)
        ->assertJsonPath('data.subjects.0.concepts', ['not_started' => 1, 'learning' => 1, 'provisional' => 0, 'mastered' => 0, 'struggling' => 1])
        // The struggling concept has no material of its own: no refresher, but an offer (its prerequisite can be probed).
        // The struggling concept has no material of its own: no refresher, but an offer (its prerequisite can be probed).
        ->assertJsonPath('data.refreshers_due.0.class_subject_id', $this->world['classSubject']->id)
        ->assertJsonPath('data.refreshers_due.0.due_on', '2026-10-06')
        ->assertJsonPath('data.refreshers_due.0.estimated_minutes', 3)
        ->assertJsonPath('data.refreshers_due.0.concept.learning_concept_id', $this->concepts['first']->id)
        ->assertJsonPath('data.refreshers_due_total', 1)
        ->assertJsonPath('data.remediations', [])
        ->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $this->concepts['second']->id)
        ->assertJsonPath('data.rewards', ['stars_total' => 3, 'streak' => 2, 'studied_today' => true]);
});

it('lists refreshers of the current version with material only, by due date then version order, three with the total', function () {
    $version = $this->world['curriculumVersion'];
    $extra = learningConceptFor('test_extra_idea', $this->world['author']);
    $bare = learningConceptFor('test_bare_idea', $this->world['author']);
    $outside = learningConceptFor('test_outside_idea', $this->world['author']);
    versionConceptFor($version, $extra);
    versionConceptFor($version, $bare);

    foreach ([$this->concepts['second'], $this->concepts['foundation'], $extra] as $concept) {
        contentConceptFor($this->world['version'], $concept);
        p4Question($this->world['version'], 'choice', count(DB::table('content_check_questions')->get()) + 1, $concept->id);
    }

    foreach ([$this->concepts['first'], $this->concepts['second'], $this->concepts['foundation'], $extra, $bare, $outside] as $concept) {
        p4DueConcept($this->world, $concept->id);
    }

    $due = fn (string $id, string $on) => DB::table('learning_concept_mastery')->where('learning_concept_id', $id)->update(['review_due_on' => $on]);
    $due($this->concepts['first']->id, now()->subDays(1)->toDateString());
    $due($this->concepts['second']->id, now()->subDays(3)->toDateString());
    $due($this->concepts['foundation']->id, now()->subDays(1)->toDateString());
    $due($extra->id, now()->subDays(2)->toDateString());
    $due($bare->id, now()->subDays(5)->toDateString());
    $due($outside->id, now()->subDays(5)->toDateString());

    $home = p4Home($this, $this->world)->assertOk();

    expect(array_column(array_column($home->json('data.refreshers_due'), 'concept'), 'learning_concept_id'))
        ->toBe([$this->concepts['second']->id, $extra->id, $this->concepts['first']->id]);
    $home->assertJsonPath('data.refreshers_due_total', 4);

    $subject = p4Subject($this, $this->world)->assertOk();
    expect(array_column(array_column($subject->json('data.refreshers_due'), 'concept'), 'learning_concept_id'))
        ->toBe([$this->concepts['second']->id, $extra->id, $this->concepts['first']->id, $this->concepts['foundation']->id]);
});

it('continues the most recent open usable run only', function () {
    $second = p4Content($this->world, topic: $this->world['outline']['topics'][1], concepts: [$this->concepts['second']]);
    $first = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $this->travel(2)->minutes();
    $latest = p4StartLesson($this, $this->world, $second['content']->id)->assertCreated()->json('data.id');

    p4Home($this, $this->world)->assertJsonPath('data.continue_run.id', $latest)->assertJsonPath('data.continue_run.kind', 'lesson');

    // The latest becomes unusable (its content is unplaced): the earlier one is continued.
    DB::table('content_versions')->where('id', $second['version']->id)->update([
        'status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->world['reviewer']->id,
    ]);
    p4Home($this, $this->world)->assertJsonPath('data.continue_run.id', $first);

    $this->travel(25)->hours();
    p4Home($this, $this->world)->assertJsonPath('data.continue_run', null);
});

it('lists walks of the current class that are not stale, and offers nothing while one is active', function () {
    p4DueConcept($this->world, $this->concepts['second']->id, 'struggling');
    p4Home($this, $this->world)->assertJsonCount(1, 'data.foundation_offers');

    $walk = remediationFor($this->world);
    $home = p4Home($this, $this->world)->assertOk()->assertExactJsonStructure(['data' => [
        'today', 'current_class', 'continue_run', 'subjects', 'refreshers_due', 'refreshers_due_total',
        'remediations' => ['*' => ['id', 'class_subject_id', 'subject' => P4_SUBJECT, 'root' => P4_CONCEPT_REF, 'next_concept' => P4_CONCEPT_REF, 'started_at']],
        'foundation_offers', 'practice_offers', 'rewards',
    ]]);
    $home->assertJsonPath('data.remediations.0.id', $walk->id)
        ->assertJsonPath('data.remediations.0.root.learning_concept_id', $this->concepts['second']->id)
        ->assertJsonPath('data.remediations.0.next_concept.learning_concept_id', $this->concepts['first']->id)
        ->assertJsonPath('data.foundation_offers', []);
    p4Subject($this, $this->world)->assertJsonPath('data.remediation.id', $walk->id)->assertJsonPath('data.foundation_offers', []);

    // A new curriculum version makes the walk stale: it is no longer listed and no longer blocks the offer.
    $next = republishOutline($this->world['curriculum'], $this->world['author'], $this->world['reviewer'])['version'];
    prerequisiteFor($next, $this->concepts['second'], $this->concepts['first']);
    p4Home($this, $this->world)->assertJsonPath('data.remediations', [])->assertJsonCount(1, 'data.foundation_offers');
    p4Subject($this, $this->world)->assertJsonPath('data.remediation', null);
    expect(DB::table('learning_remediations')->where('id', $walk->id)->value('status'))->toBe('active');
});

it('never lists a walk left in an earlier class', function () {
    remediationFor($this->world);
    $next = p4NewClass($this->world);

    p4Home($this, $next)->assertOk()->assertJsonPath('data.remediations', []);
    p4Subject($this, $next)->assertOk()->assertJsonPath('data.remediation', null);
});
