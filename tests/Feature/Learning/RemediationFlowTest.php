<?php

/*
| The foundation walk through the API (Phase 4, spec §6.8, §6.14 star 5,
| §8.2 L11–L14, D-164, C28): the worked example (C requires B, B requires
| A, A a Class 2 foundation concept), skips, stale walks ended by L13 and
| L14, leaving, resolution leaving mastery untouched, the cooldown under a
| frozen clock, strictly increasing learner instants (W0), the replay
| invariant after every call, and the foundation_fixed star and badge,
| also when L13 itself resolves the walk.
*/

require_once __DIR__.'/RemediationHelpers.php';

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    // One frozen instant for every test: learner instants still strictly increase (W0, §3.0).
    $this->travelTo('2026-10-07 04:00:00.000000');
    $this->world = p4WalkWorld(['c' => 9]);
});

it('walks the worked example of §6.8 through the API and fixes the foundation', function () {
    $w = $this->world;

    // 1. C struggling → start → probe B.
    $walk = p4StartWalk($this, $w, $w['C'])->assertCreated()->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonStructure(['data' => [...P4_WALK_BASE, 'next' => P4_WALK_NEXT]])
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.resolution', null)
        ->assertJsonPath('data.stale', false)
        ->assertJsonPath('data.root.learning_concept_id', $w['C'])
        ->assertJsonPath('data.steps', [])
        ->assertJsonPath('data.path.0.learning_concept_id', $w['C'])
        ->assertJsonPath('data.next.action', 'probe')
        ->assertJsonPath('data.next.concept.learning_concept_id', $w['B'])
        ->assertJsonPath('data.next.depth', 1)
        ->assertJsonPath('data.next.attempt', 1)
        ->assertJsonPath('data.next.open_run_id', null)
        ->assertJsonPath('data.ended_at', null)
        ->json('data');
    expect(array_keys($walk))->toBe(['id', 'class_subject_id', 'subject', 'status', 'resolution', 'root', 'stale', 'path', 'steps', 'next', 'started_at', 'ended_at']);
    $id = $walk['id'];
    p4AssertPointerReplays($id);

    // 2. probe B fails → probe_failed(B); push B; probe A.
    $step = p4WalkStep($this, $w, $id)->assertCreated()->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.run.kind', 'probe')
        ->assertJsonPath('data.run.mode', 'check_only')
        ->assertJsonPath('data.run.status', 'checking')
        ->assertJsonPath('data.run.remediation_id', $id)
        ->assertJsonPath('data.run.focus_concept.learning_concept_id', $w['B'])
        ->assertJsonPath('data.run.lesson', null)
        ->assertJsonPath('data.remediation.next.open_run_id', fn (?string $open): bool => $open !== null)
        ->json('data');
    expect(array_keys($step))->toBe(['run', 'remediation'])
        ->and($step['run']['round']['questions'])->toHaveCount((int) config('vth.learning.probe_size'));
    p4AssertPointerReplays($id);
    p4FinishWalkRun($this, $w, $step['run']['id'], false)->assertJsonPath('data.run.status', 'completed')->assertJsonPath('data.run.outcome', 'not_yet');
    p4AssertPointerReplays($id);
    p4ShowWalk($this, $w, $id)->assertOk()
        ->assertJsonPath('data.next.action', 'probe')
        ->assertJsonPath('data.next.concept.learning_concept_id', $w['A'])
        ->assertJsonPath('data.next.concept.role', 'foundation')
        ->assertJsonPath('data.next.concept.level_number', 2)
        ->assertJsonPath('data.next.depth', 2)
        ->assertJsonPath('data.path.1.learning_concept_id', $w['B']);

    // 3. probe A fails → probe_failed(A); push A; A has no candidates → learn A.
    $probeA = p4WalkStep($this, $w, $id)->assertCreated()->assertJsonPath('data.run.focus_concept.learning_concept_id', $w['A'])->json('data.run.id');
    p4FinishWalkRun($this, $w, $probeA, false);
    p4AssertPointerReplays($id);
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'learn')
        ->assertJsonPath('data.next.concept.learning_concept_id', $w['A'])
        ->assertJsonPath('data.next.depth', 2)
        ->assertJsonPath('data.next.attempt', 1)
        ->assertJsonCount(3, 'data.path');

    // 4. learn A passes → learn_passed(A); pop; learn B.
    $learnA = p4WalkStep($this, $w, $id)->assertCreated()
        ->assertJsonPath('data.run.kind', 'lesson')
        ->assertJsonPath('data.run.mode', 'full')
        ->assertJsonPath('data.run.status', 'explaining')
        ->assertJsonPath('data.run.content_id', $w['aContent']->id)
        ->assertJsonPath('data.run.focus_concept.learning_concept_id', $w['A'])
        ->json('data.run.id');

    p4FinishWalkRun($this, $w, $learnA, true)->assertJsonPath('data.run.outcome', 'passed');
    p4AssertPointerReplays($id);
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'learn')->assertJsonPath('data.next.concept.learning_concept_id', $w['B'])
        ->assertJsonPath('data.next.depth', 1);

    // 5. learn B passes → learn_passed(B); pop; relearn C.
    $learnB = p4WalkStep($this, $w, $id)->assertCreated()->assertJsonPath('data.run.content_id', $w['content']->id)->json('data.run.id');
    p4FinishWalkRun($this, $w, $learnB, true);
    p4AssertPointerReplays($id);
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'relearn_root')->assertJsonPath('data.next.concept.learning_concept_id', $w['C'])
        ->assertJsonPath('data.next.depth', 0)->assertJsonCount(1, 'data.path');

    // 6. relearn C passes → root_passed(C) → resolved / foundation_fixed.
    $relearn = p4WalkStep($this, $w, $id)->assertCreated()->assertJsonPath('data.run.content_id', $w['cContent']->id)->json('data.run.id');
    p4FinishWalkRun($this, $w, $relearn, true)
        ->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.rewards.awards', fn (array $awards): bool => in_array(['reason' => 'foundation_fixed', 'amount' => 3], $awards, true));
    p4AssertPointerReplays($id);

    expect(p4WalkSteps($id))->toBe([
        ['probe_failed', $w['B'], 1],
        ['probe_failed', $w['A'], 2],
        ['learn_passed', $w['A'], 2],
        ['learn_passed', $w['B'], 1],
        ['root_passed', $w['C'], 0],
    ]);

    p4ShowWalk($this, $w, $id)->assertOk()
        ->assertJsonStructure(['data' => [...P4_WALK_BASE, 'steps' => ['*' => P4_WALK_STEP]]])
        ->assertJsonPath('data.status', 'resolved')
        ->assertJsonPath('data.resolution', 'foundation_fixed')
        ->assertJsonPath('data.next', null)
        ->assertJsonPath('data.stale', false)
        ->assertJsonPath('data.steps.4.outcome', 'root_passed')
        ->assertJsonPath('data.ended_at', fn (?string $at): bool => $at !== null);

    $star = DB::table('learning_star_events')->where('reason', 'foundation_fixed')->get();
    $badge = DB::table('learning_badge_awards')->where('badge_key', 'foundation_fixed')->get();
    expect($star)->toHaveCount(1)->and($star[0]->learning_run_id)->toBe($relearn)->and($star[0]->award_ref)->toBe($w['C'])
        ->and($star[0]->learning_remediation_id)->toBe($id)
        ->and($badge)->toHaveCount(1)->and($badge[0]->learning_run_id)->toBe($relearn);

    // Every step with a run names a distinct completed run of the walk.
    $runs = DB::table('learning_remediation_steps')->where('learning_remediation_id', $id)->pluck('learning_run_id')->all();
    expect($runs)->toBe([$step['run']['id'], $probeA, $learnA, $learnB, $relearn]);

    // The walk page and the home: no active walk left, the walk is not offered again while C is not struggling.
    p4Home($this, $w)->assertJsonPath('data.remediations', []);
});

it('replays an L13 key, and refuses it for another target', function () {
    $w = $this->world;
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    $key = learningKey();
    $run = p4WalkStep($this, $w, $id, $key)->assertCreated()->json('data.run.id');

    p4WalkStep($this, $w, $id, $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.run.id', $run);
    // Without a key replay, the open usable run of the walk is resumed.
    p4WalkStep($this, $w, $id)->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.run.id', $run);
    p4StartLesson($this, $w, null, $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');

    expect(DB::table('learning_runs')->where('learning_remediation_id', $id)->count())->toBe(1);
});

it('skips mastered prerequisites, prerequisites without material and prerequisites past the depth limit', function () {
    $w = $this->world;

    // A mastered: after probe B fails, A is skipped as mastered and B is taught.
    p4MasteryState($w, $w['A'], 'mastered');
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    p4FinishWalkRun($this, $w, p4WalkStep($this, $w, $id)->json('data.run.id'), false);
    expect(p4WalkSteps($id))->toBe([['probe_failed', $w['B'], 1], ['skipped_mastered', $w['A'], 2]]);
    p4AssertPointerReplays($id);
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'learn')->assertJsonPath('data.next.concept.learning_concept_id', $w['B']);
    p4LeaveWalk($this, $w, $id)->assertOk();

    // A without material (its lesson withdrawn): skipped_no_material.
    DB::table('learning_concept_mastery')->where('learning_concept_id', $w['A'])->delete();
    p4WalkWithdraw($w, $w['aVersion']);
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    p4FinishWalkRun($this, $w, p4WalkStep($this, $w, $id)->json('data.run.id'), false);
    expect(p4WalkSteps($id))->toBe([['probe_failed', $w['B'], 1], ['skipped_no_material', $w['A'], 2]]);
    p4AssertPointerReplays($id);
    p4LeaveWalk($this, $w, $id)->assertOk();

    // Depth limit 1: A (depth 2) is skipped_depth.
    config(['vth.learning.remediation_max_depth' => 1]);
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    p4FinishWalkRun($this, $w, p4WalkStep($this, $w, $id)->json('data.run.id'), false);
    expect(p4WalkSteps($id))->toBe([['probe_failed', $w['B'], 1], ['skipped_depth', $w['A'], 2]]);
    p4AssertPointerReplays($id);

    // Two failed learn attempts on B → moved_on(B) → relearn C.
    $learn = p4WalkStep($this, $w, $id)->assertCreated()->json('data.run.id');
    p4FinishWalkRun($this, $w, $learn, false);
    p4AssertPointerReplays($id);
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'learn')->assertJsonPath('data.next.attempt', 2);
    $learn = p4WalkStep($this, $w, $id)->assertCreated()->json('data.run.id');
    p4FinishWalkRun($this, $w, $learn, false);
    p4AssertPointerReplays($id);
    expect(array_slice(p4WalkSteps($id), 2))->toBe([['learn_failed', $w['B'], 1], ['learn_failed', $w['B'], 1], ['moved_on', $w['B'], 1]]);
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'relearn_root');
});

it('ends a stale walk on L13 and on L14 with the ending committed', function () {
    $w = $this->world;
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    $probe = p4WalkStep($this, $w, $id)->assertCreated()->json('data.run.id');

    $republished = republishOutline($w['curriculum'], $w['author'], $w['reviewer']);
    p4ShowWalk($this, $w, $id)->assertOk()->assertJsonPath('data.stale', true)->assertJsonPath('data.status', 'active');

    p4WalkStep($this, $w, $id)->assertOk()
        ->assertJsonPath('data.run', null)
        ->assertJsonPath('data.remediation.status', 'superseded')
        ->assertJsonPath('data.remediation.resolution', 'curriculum_changed')
        ->assertJsonPath('data.remediation.stale', false)
        ->assertJsonPath('data.remediation.next', null);
    $row = DB::table('learning_remediations')->where('id', $id)->first();
    expect($row->status)->toBe('superseded')->and($row->current_action)->toBeNull()
        ->and(DB::table('learning_runs')->where('id', $probe)->value('closed_reason'))->toBe('remediation_ended')
        ->and(DB::table('learning_remediation_steps')->where('learning_remediation_id', $id)->count())->toBe(0);

    // L13 again: the walk is no longer active.
    p4WalkStep($this, $w, $id)->assertStatus(409)->assertJsonPath('code', 'learning_remediation.inactive')->assertJsonPath('status', 'superseded');

    // L14 on a walk still pinned to the old version ends it by its staleness, not as `left`.
    $old = remediationFor($w, ['root_learning_concept_id' => $w['C'], 'current_learning_concept_id' => $w['B'], 'start_key' => learningKey()]);
    p4LeaveWalk($this, $w, $old->id)->assertOk()->assertHeaderMissing('Idempotent-Replayed')
        ->assertJsonPath('data.status', 'superseded')
        ->assertJsonPath('data.resolution', 'curriculum_changed');

    // An archived class subject (the enrolment still current): abandoned / enrollment_changed.
    $current = remediationFor($w, ['curriculum_version_id' => $republished['version']->id, 'root_learning_concept_id' => $w['C'],
        'current_learning_concept_id' => $w['B'], 'start_key' => learningKey()]);
    DB::table('class_subjects')->where('id', $w['classSubject']->id)->update(['status' => 'archived', 'archived_at' => now(), 'archived_by_user_id' => $w['admin']->id]);
    p4ShowWalk($this, $w, $current->id)->assertOk()->assertJsonPath('data.stale', true);
    p4LeaveWalk($this, $w, $current->id)->assertOk()
        ->assertJsonPath('data.status', 'abandoned')
        ->assertJsonPath('data.resolution', 'enrollment_changed');
});

it('leaves a walk: abandoned / left, its open run expired, idempotently', function () {
    $w = $this->world;
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    $probe = p4WalkStep($this, $w, $id)->assertCreated()->json('data.run.id');
    $mastery = DB::table('learning_concept_mastery')->orderBy('learning_concept_id')->get()->toArray();
    $evidence = DB::table('learning_concept_evidence')->count();

    $left = p4LeaveWalk($this, $w, $id)->assertOk()->assertHeaderMissing('Idempotent-Replayed')
        ->assertJsonPath('data.status', 'abandoned')
        ->assertJsonPath('data.resolution', 'left')
        ->assertJsonPath('data.next', null)
        ->json('data');
    expect(DB::table('learning_runs')->where('id', $probe)->first())->status->toBe('expired')->closed_reason->toBe('remediation_ended');

    $again = p4LeaveWalk($this, $w, $id)->assertOk()->json('data');
    expect($again)->toBe($left)
        ->and(DB::table('learning_concept_mastery')->orderBy('learning_concept_id')->get()->toArray())->toEqual($mastery)
        ->and(DB::table('learning_concept_evidence')->count())->toBe($evidence);

    // The run of a left walk refuses answers.
    $question = p4ShowRun($this, $w, $probe)->assertJsonPath('data.status', 'expired')->json('data');
    expect($question['closed_reason'])->toBe('remediation_ended');

    // A left walk never blocks a new start for the same root.
    p4StartWalk($this, $w, $w['C'])->assertCreated();
});

it('resolves the walk inside L13 when the relearn material vanished after a learn step passed', function () {
    $w = $this->world;
    p4MasteryState($w, $w['A'], 'mastered');
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    p4FinishWalkRun($this, $w, p4WalkStep($this, $w, $id)->json('data.run.id'), false);
    $learn = p4WalkStep($this, $w, $id)->assertCreated()->json('data.run.id');
    p4FinishWalkRun($this, $w, $learn, true)->assertJsonPath('data.run.outcome', 'passed');
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'relearn_root');
    $before = p4ShowRun($this, $w, $learn)->assertOk()->json('data.result.rewards');

    // The root's only lesson is withdrawn; the pinned curriculum version stays current, so the walk is not stale.
    p4WalkWithdraw($w, $w['cVersion']);
    $mastery = DB::table('learning_concept_mastery')->orderBy('learning_concept_id')->get()->toArray();
    $evidence = DB::table('learning_concept_evidence')->count();
    $key = learningKey();

    p4WalkStep($this, $w, $id, $key)->assertOk()
        ->assertJsonPath('data.run', null)
        ->assertJsonPath('data.remediation.status', 'resolved')
        ->assertJsonPath('data.remediation.resolution', 'foundation_fixed')
        ->assertJsonPath('data.remediation.steps.3.outcome', 'root_skipped');
    p4AssertPointerReplays($id);

    $star = DB::table('learning_star_events')->where('reason', 'foundation_fixed')->first();
    $badge = DB::table('learning_badge_awards')->where('badge_key', 'foundation_fixed')->first();
    expect($star->learning_run_id)->toBe($learn)->and($star->award_ref)->toBe($w['C'])
        ->and($badge->learning_run_id)->toBe($learn)
        // Resolution changes no mastery state (C28).
        ->and(DB::table('learning_concept_mastery')->orderBy('learning_concept_id')->get()->toArray())->toEqual($mastery)
        ->and(DB::table('learning_concept_evidence')->count())->toBe($evidence);

    // The learn run's result keeps the rewards of its own completion; the child's rewards count the star.
    p4ShowRun($this, $w, $learn)->assertJsonPath('data.result.rewards', $before);
    expect(collect(p4Rewards($this, $w)->assertOk()->json('data.stars.recent'))->pluck('reason')->all())->toContain('foundation_fixed');

    // A retry of that L13: the walk is no longer active, nothing more is written.
    $counts = [DB::table('learning_star_events')->count(), DB::table('learning_badge_awards')->count(), DB::table('learning_remediation_steps')->count()];
    p4WalkStep($this, $w, $id, $key)->assertStatus(409)->assertJsonPath('code', 'learning_remediation.inactive')->assertJsonPath('status', 'resolved');
    expect([DB::table('learning_star_events')->count(), DB::table('learning_badge_awards')->count(), DB::table('learning_remediation_steps')->count()])->toBe($counts);

    // A later walk for the same root, resolved foundation_fixed, earns no second star or badge.
    $later = remediationFor($w, ['root_learning_concept_id' => $w['C'], 'current_learning_concept_id' => $w['C'], 'current_action' => 'relearn_root',
        'current_depth' => 0, 'current_attempt' => 1, 'probes_used' => 1, 'start_key' => learningKey()]);
    $done = p4CompletedRun($w, ['learning_remediation_id' => $later->id, 'focus_learning_concept_id' => $w['B']]);
    DB::table('learning_remediation_steps')->insert([
        ['id' => newUlid(), 'learning_remediation_id' => $later->id, 'student_user_id' => $w['student']->id, 'subject_id' => $later->subject_id,
            'curriculum_version_id' => $later->curriculum_version_id, 'seq' => 1, 'learning_concept_id' => $w['B'], 'depth' => 1, 'outcome' => 'probe_failed',
            'learning_run_id' => p4CompletedRun($w, ['learning_remediation_id' => $later->id, 'kind' => 'probe', 'mode' => 'check_only', 'current_variant' => null, 'variants_seen_mask' => 0,
                'focus_learning_concept_id' => $w['B'], 'outcome' => 'not_yet', 'max_rounds' => 1])->id, 'occurred_at' => learningStamp()],
        ['id' => newUlid(), 'learning_remediation_id' => $later->id, 'student_user_id' => $w['student']->id, 'subject_id' => $later->subject_id,
            'curriculum_version_id' => $later->curriculum_version_id, 'seq' => 2, 'learning_concept_id' => $w['A'], 'depth' => 2, 'outcome' => 'skipped_mastered',
            'learning_run_id' => null, 'occurred_at' => learningStamp()],
        ['id' => newUlid(), 'learning_remediation_id' => $later->id, 'student_user_id' => $w['student']->id, 'subject_id' => $later->subject_id,
            'curriculum_version_id' => $later->curriculum_version_id, 'seq' => 3, 'learning_concept_id' => $w['B'], 'depth' => 1, 'outcome' => 'learn_passed',
            'learning_run_id' => $done->id, 'occurred_at' => learningStamp()],
    ]);
    p4AssertPointerReplays($later->id);

    p4WalkStep($this, $w, $later->id)->assertOk()->assertJsonPath('data.remediation.resolution', 'foundation_fixed');
    expect(DB::table('learning_star_events')->where('reason', 'foundation_fixed')->count())->toBe(1)
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'foundation_fixed')->count())->toBe(1);
});

it('holds the cooldown after a walk ends root_still_hard until failed evidence from a later transaction, under one frozen instant', function () {
    $w = $this->world;

    // B's probe passes, so the walk goes straight to C's relearn, which fails both rounds.
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    p4FinishWalkRun($this, $w, p4WalkStep($this, $w, $id)->json('data.run.id'), true);
    p4ShowWalk($this, $w, $id)->assertJsonPath('data.next.action', 'relearn_root');
    $relearn = p4WalkStep($this, $w, $id)->assertCreated()->json('data.run.id');
    p4FinishWalkRun($this, $w, $relearn, false)->assertJsonPath('data.run.outcome', 'not_yet');
    p4AssertPointerReplays($id);

    $row = DB::table('learning_remediations')->where('id', $id)->first();
    $lastFailed = DB::table('learning_concept_evidence')->where('learning_concept_id', $w['C'])->where('passed', false)->max('occurred_at');
    expect($row->status)->toBe('resolved')->and($row->resolution)->toBe('root_still_hard')
        ->and(p4WalkSteps($id)[1][0])->toBe('root_failed')
        ->and(DB::table('learning_concept_mastery')->where('learning_concept_id', $w['C'])->value('state'))->toBe('struggling')
        // The failed relearn evidence has the same instant as the walk's end, so it never lifts the cooldown.
        ->and(substr((string) $lastFailed, 0, 26))->toBe(substr((string) $row->ended_at, 0, 26))
        ->and(DB::table('learning_star_events')->where('reason', 'foundation_fixed')->count())->toBe(0);

    p4StartWalk($this, $w, $w['C'])->assertStatus(422)->assertJsonPath('code', 'learning_remediation.not_needed')->assertJsonPath('reason', 'cooldown');
    p4Home($this, $w)->assertJsonPath('data.foundation_offers', []);

    // A plain lesson run of C fails with fresh lineages: failed evidence of a later transaction lifts the cooldown.
    $run = p4StartLesson($this, $w, $w['cContent']->id)->assertCreated()->json('data.id');
    p4FinishWalkRun($this, $w, $run, false, false);
    $failedAt = DB::table('learning_concept_evidence')->where('learning_concept_id', $w['C'])->where('passed', false)->max('occurred_at');
    expect((string) $failedAt > (string) $row->ended_at)->toBeTrue();

    p4Home($this, $w)->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $w['C']);
    p4StartWalk($this, $w, $w['C'])->assertCreated();
});

it('stores strictly increasing learner instants under a frozen clock (W0)', function () {
    $w = $this->world;

    $walk = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    $run = p4WalkStep($this, $w, $walk)->assertCreated()->json('data.run.id');

    $started = (string) DB::table('learning_remediations')->where('id', $walk)->value('started_at');
    $runAt = (string) DB::table('learning_runs')->where('id', $run)->value('started_at');
    $profile = (string) DB::table('learning_profiles')->where('student_user_id', $w['student']->id)->value('updated_at');

    expect($runAt > $started)->toBeTrue()
        ->and($profile)->toBe($runAt)
        ->and(DB::table('learning_run_questions')->where('learning_run_id', $run)->value('created_at'))->toBe($runAt);
});
