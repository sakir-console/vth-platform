<?php

/*
| Starting a foundation walk (Phase 4, spec §6.8 L11, §4.5, §7.5, D-164):
| the concept conditions and their reasons, an active walk (same root 200,
| another root 409), key replays, a walk ended at creation (201), the offer
| rule, and the walks left behind in an earlier class, at another
| institute or under an older curriculum version, whose endings are
| committed even when the start then refuses.
*/

require_once __DIR__.'/RemediationHelpers.php';

use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4WalkWorld();
});

/**
 * A raw open probe run of a raw walk.
 *
 * @param  array<string, mixed>  $world
 */
function p4OpenProbeOf(array $world, string $walkId, string $conceptId): string
{
    return learningRunFor($world, [
        'kind' => 'probe', 'mode' => 'check_only', 'status' => 'checking', 'current_variant' => null, 'variants_seen_mask' => 0,
        'focus_learning_concept_id' => $conceptId, 'learning_remediation_id' => $walkId, 'max_rounds' => 1, 'round_number' => 0,
    ])->id;
}

/**
 * Republishes the world's curriculum with the prerequisite edges of the
 * worked example copied, and returns the new version.
 *
 * @param  array<string, mixed>  $world
 * @param  list<string>  $skipConceptIds
 */
function p4RepublishWalkOutline(array $world, array $skipConceptIds = []): CurriculumVersion
{
    $version = republishOutline($world['curriculum'], $world['author'], $world['reviewer'], [], $skipConceptIds)['version'];
    $concepts = $world['outline']['concepts'];
    prerequisiteFor($version, $concepts['second'], $concepts['first']);
    prerequisiteFor($version, $concepts['first'], $concepts['foundation']);

    return $version;
}

it('refuses a concept that does not need a walk, with its reason', function () {
    $w = $this->world;

    // not_in_curriculum: a concept outside the current version.
    $outside = learningConceptFor('p4_walk_outside', $w['author']);
    p4StartWalk($this, $w, $outside->id)->assertStatus(422)
        ->assertJsonPath('code', 'learning_remediation.not_needed')->assertJsonPath('reason', 'not_in_curriculum');

    // not_struggling: B has no evidence.
    p4StartWalk($this, $w, $w['B'])->assertStatus(422)->assertJsonPath('reason', 'not_struggling');

    // no_prerequisites: A is struggling but requires nothing.
    p4MasteryState($w, $w['A'], 'struggling');
    p4StartWalk($this, $w, $w['A'])->assertStatus(422)->assertJsonPath('reason', 'no_prerequisites');

    // no_material: C's only prerequisite B is mastered, so there is nothing to check.
    p4MasteryState($w, $w['B'], 'mastered');
    p4StartWalk($this, $w, $w['C'])->assertStatus(422)->assertJsonPath('reason', 'no_material');
    p4Home($this, $w)->assertJsonPath('data.foundation_offers', []);

    // B not mastered but without probe material: still nothing to check.
    DB::table('learning_concept_mastery')->where('learning_concept_id', $w['B'])->delete();
    p4WalkWithdraw($w, $w['version']);
    p4StartWalk($this, $w, $w['C'])->assertStatus(422)->assertJsonPath('reason', 'no_material');

    // Malformed input.
    p4StartWalk($this, $w, 'not-a-ulid')->assertStatus(422)->assertJsonValidationErrors('learning_concept_id');
    p4AsStudent($this, $w);
    $this->postJson(p4Path($w, "/class-subjects/{$w['classSubject']->id}/remediations"), [
        'request_key' => learningKey(), 'learning_concept_id' => $w['C'], 'class_subject_id' => $w['classSubject']->id,
    ])->assertStatus(422)->assertJsonValidationErrors('class_subject_id');

    expect(DB::table('learning_remediations')->count())->toBe(0);
});

it('offers and starts a walk only with a non-mastered, probe-able prerequisite', function () {
    $w = $this->world;
    p4Home($this, $w)->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $w['C']);
    p4Subject($this, $w)->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $w['C']);

    p4StartWalk($this, $w, $w['C'])->assertCreated();
    // An active walk in scope suppresses the offer and shows on the home instead.
    p4Home($this, $w)->assertJsonPath('data.foundation_offers', [])->assertJsonCount(1, 'data.remediations');
});

it('refuses a resolved walk\'s root until a later failed evidence round (cooldown)', function () {
    $w = $this->world;
    $failedAt = DB::table('learning_concept_evidence')->where('learning_concept_id', $w['C'])->where('passed', false)->max('occurred_at');
    remediationFor($w, ['root_learning_concept_id' => $w['C'], 'status' => 'resolved', 'resolution' => 'no_gap_found', 'ended_at' => $failedAt,
        'current_learning_concept_id' => null, 'current_action' => null, 'current_depth' => null, 'current_attempt' => null]);

    p4StartWalk($this, $w, $w['C'])->assertStatus(422)->assertJsonPath('reason', 'cooldown');
    p4Home($this, $w)->assertJsonPath('data.foundation_offers', []);

    // Abandoned and superseded walks never block.
    DB::table('learning_remediations')->update(['status' => 'abandoned', 'resolution' => 'left']);
    p4StartWalk($this, $w, $w['C'])->assertCreated();
});

it('answers an active walk: the same root 200, another root 409 active_exists', function () {
    $w = $this->world;
    $walk = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data');

    p4StartWalk($this, $w, $w['C'])->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.id', $walk['id']);

    p4MasteryState($w, $w['B'], 'struggling');
    p4StartWalk($this, $w, $w['B'])->assertStatus(409)
        ->assertJsonPath('code', 'learning_remediation.active_exists')
        ->assertJsonPath('remediation_id', $walk['id']);

    expect(DB::table('learning_remediations')->count())->toBe(1);
});

it('replays a start key and refuses it for another target', function () {
    $w = $this->world;
    $key = learningKey();
    $first = p4StartWalk($this, $w, $w['C'], $key)->assertCreated()->json('data');

    $replay = p4StartWalk($this, $w, $w['C'], strtoupper($key))->assertOk()->assertHeader('Idempotent-Replayed', 'true')->json('data');
    expect($replay)->toBe($first);

    p4StartWalk($this, $w, $w['B'], $key)->assertStatus(422)->assertJsonPath('code', 'learning.key_reused');
    // Walk keys and run keys are separate key spaces.
    p4StartLesson($this, $w, null, $key)->assertCreated();
});

it('answers 201 with an ended walk when advance() ends it at creation', function () {
    // Forced through the walker's probe limit: with no probe allowed, B is skipped and the root, whose lesson
    // is withdrawn, has no relearn material, so the walk resolves at once as no_gap_found.
    config(['vth.learning.remediation_max_probes' => 0]);
    $w = $this->world;
    p4WalkWithdraw($w, $w['cVersion']);

    p4StartWalk($this, $w, $w['C'])->assertCreated()
        ->assertJsonPath('data.status', 'resolved')
        ->assertJsonPath('data.resolution', 'no_gap_found')
        ->assertJsonPath('data.next', null)
        ->assertJsonPath('data.steps.0.outcome', 'skipped_limit')
        ->assertJsonPath('data.steps.1.outcome', 'root_skipped')
        ->assertJsonPath('data.ended_at', fn (?string $at): bool => $at !== null);

    expect(DB::table('learning_star_events')->count())->toBe(0);
});

it('pins the walk to the current version and scope, with the origin lesson of the root', function () {
    $w = $this->world;
    // A plain lesson run of C's lesson makes it the walk's origin.
    p4StartLesson($this, $w, $w['cContent']->id)->assertCreated();

    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    $row = DB::table('learning_remediations')->where('id', $id)->first();

    expect($row->curriculum_version_id)->toBe($w['curriculumVersion']->id)
        ->and($row->session_class_id)->toBe($w['class']->id)
        ->and($row->student_enrollment_id)->toBe($w['enrollment']->id)
        ->and($row->class_subject_id)->toBe($w['classSubject']->id)
        ->and($row->origin_content_id)->toBe($w['cContent']->id)
        ->and($row->origin_content_anchor)->toBe('topic')
        ->and($row->active_subject_id)->toBe($row->subject_id);
    p4AssertPointerReplays($id);
});

it('ends a walk left active in the previous session\'s class, which blocks neither the offer nor the start (a)', function () {
    $w = $this->world;
    $old = remediationFor($w, ['root_learning_concept_id' => $w['C'], 'current_learning_concept_id' => $w['B']]);
    $probe = p4OpenProbeOf($w, $old->id, $w['B']);
    $next = p4NewClass($w);

    p4Home($this, $next)->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $w['C'])->assertJsonPath('data.remediations', []);
    p4StartWalk($this, $next, $w['C'])->assertCreated()->assertJsonPath('data.class_subject_id', $next['classSubject']->id);

    $row = DB::table('learning_remediations')->where('id', $old->id)->first();
    expect($row->status)->toBe('abandoned')->and($row->resolution)->toBe('enrollment_changed')->and($row->ended_at)->not->toBeNull()
        ->and(DB::table('learning_runs')->where('id', $probe)->first())->status->toBe('expired')->closed_reason->toBe('remediation_ended')
        ->and(DB::table('learning_remediation_steps')->where('learning_remediation_id', $old->id)->count())->toBe(0);
});

it('ends a walk left active at another institute (b)', function () {
    $w = $this->world;
    $old = remediationFor($w, ['root_learning_concept_id' => $w['C'], 'current_learning_concept_id' => $w['B']]);
    $probe = p4OpenProbeOf($w, $old->id, $w['B']);
    $b = p4Transfer($w);

    p4Home($this, $b)->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $w['C']);
    p4StartWalk($this, $b, $w['C'])->assertCreated();

    expect(DB::table('learning_remediations')->where('id', $old->id)->value('resolution'))->toBe('enrollment_changed')
        ->and(DB::table('learning_runs')->where('id', $probe)->value('closed_reason'))->toBe('remediation_ended')
        ->and(DB::table('learning_remediations')->where('status', 'active')->value('institute_id'))->toBe($b['institute']->id);
});

it('ends a stale walk after a new curriculum version as superseded (c)', function () {
    $w = $this->world;
    $old = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');
    $probe = p4WalkStep($this, $w, $old)->assertCreated()->json('data.run.id');
    $version = p4RepublishWalkOutline($w);

    p4StartWalk($this, $w, $w['C'])->assertCreated()->assertJsonPath('data.status', 'active');

    expect(DB::table('learning_remediations')->where('id', $old)->first())->status->toBe('superseded')->resolution->toBe('curriculum_changed')
        ->and(DB::table('learning_runs')->where('id', $probe)->value('closed_reason'))->toBe('remediation_ended')
        ->and(DB::table('learning_remediations')->where('status', 'active')->value('curriculum_version_id'))->toBe($version->id);
});

it('commits the endings of walks left behind even when the start then refuses (d)', function () {
    $w = $this->world;

    // A walk left in the previous class, then a start for a root that is not struggling.
    $old = remediationFor($w, ['root_learning_concept_id' => $w['C'], 'current_learning_concept_id' => $w['B']]);
    $probe = p4OpenProbeOf($w, $old->id, $w['B']);
    $next = p4NewClass($w);

    p4StartWalk($this, $next, $w['B'])->assertStatus(422)->assertJsonPath('code', 'learning_remediation.not_needed')->assertJsonPath('reason', 'not_struggling');
    expect(DB::table('learning_remediations')->where('id', $old->id)->first())->status->toBe('abandoned')->resolution->toBe('enrollment_changed')
        ->and(DB::table('learning_runs')->where('id', $probe)->first())->status->toBe('expired')->closed_reason->toBe('remediation_ended');
    $current = p4StartWalk($this, $next, $w['C'])->assertCreated()->json('data.id');

    // A stale walk after a new curriculum version, then a start for a root outside the current version.
    $staleProbe = p4WalkStep($this, $next, $current)->assertCreated()->json('data.run.id');
    p4RepublishWalkOutline($next);
    $outside = learningConceptFor('p4_walk_outside', $w['author']);

    p4StartWalk($this, $next, $outside->id)->assertStatus(422)->assertJsonPath('reason', 'not_in_curriculum');
    expect(DB::table('learning_remediations')->where('id', $current)->first())->status->toBe('superseded')->resolution->toBe('curriculum_changed')
        ->and(DB::table('learning_runs')->where('id', $staleProbe)->value('closed_reason'))->toBe('remediation_ended');

    // A following valid start does not hit learning_remediations_active_unique.
    p4StartWalk($this, $next, $w['C'])->assertCreated();
    expect(DB::table('learning_remediations')->where('status', 'active')->count())->toBe(1);
});

it('answers 404 for a class subject outside the current class, and for another student\'s walk', function () {
    $w = $this->world;
    $id = p4StartWalk($this, $w, $w['C'])->assertCreated()->json('data.id');

    $other = p4World('01855555555', '012349', 'sp4other', $w['author'], $w['reviewer'], $w['outline']);
    p4StartWalk($this, $w, $w['C'], null, $other['classSubject']->id)->assertNotFound();
    p4ShowWalk($this, $other, $id)->assertNotFound();
    p4WalkStep($this, $other, $id)->assertNotFound();
    p4LeaveWalk($this, $other, $id)->assertNotFound();

    expect(DB::table('learning_remediations')->where('id', $id)->value('status'))->toBe('active');
});
