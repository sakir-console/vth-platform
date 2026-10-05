<?php

/*
| The lifecycle of a class check (Phase 5, T5, T7, T9–T11, spec §5.6
| Publish/Close/Cancel, §6.1; D-207, D-221, D-225): publish (problems under
| locks, the open limit), close (only once it opened), cancel (a draft, or
| a published check without responses; C6 keeps published_at), the final
| states, the version pin, the list and its status filter, team teachers
| of the same section and class subject, and another section's teacher
| (404). Every transition is audited.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Assessment\Models\Assessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00'); // Tuesday noon in Dhaka
    $this->w = p5aWorld();
});

it('publishes a complete draft, freezes its items and audits the transition', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');

    // An empty draft cannot be published: its problems are listed.
    p5aTransition($this, $this->w, $created['id'], 'publish', 1)
        ->assertStatus(422)
        ->assertJsonPath('code', 'assessment.incomplete')
        ->assertJsonPath('problems', [
            ['code' => 'items_too_few', 'position' => null, 'current_question_id' => null],
            ['code' => 'window_missing', 'position' => null, 'current_question_id' => null],
        ]);

    $saved = p5aSave($this, $this->w, $created['id'], 1)->assertOk()->json('data');
    $published = p5aTransition($this, $this->w, $created['id'], 'publish', $saved['version'])->assertOk()->json('data');

    expect($published)->toMatchArray(['status' => 'published', 'phase' => 'open', 'item_count' => 3, 'version' => 3, 'problems' => []])
        ->and($published['published_at'])->not->toBeNull()
        ->and($published['allowed_actions'])->toBe(['save' => false, 'publish' => false, 'close' => true, 'cancel' => true, 'enter_marks' => false, 'results' => true, 'print' => true]);

    $row = DB::table('assessments')->where('id', $created['id'])->first();
    expect($row->status)->toBe('published')
        ->and($row->published_by_user_id)->toBe($this->w['instructor']->id);

    // The items are frozen: a save answers 409 and changes nothing.
    p5aSave($this, $this->w, $created['id'], 3, ['question_ids' => [$this->w['q'][3]->id]])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', 'published');
    expect(DB::table('assessment_items')->where('assessment_id', $created['id'])->count())->toBe(3);

    $audit = DB::table('audit_logs')->where('event', 'assessment.published')->get();
    expect($audit)->toHaveCount(1)
        ->and(json_decode((string) $audit[0]->properties, true))->toEqual([
            'assessment_id' => $created['id'], 'assignment_id' => $this->w['assignment']->id, 'delivery' => 'in_app',
            'item_count' => 3, 'from_status' => 'draft', 'to_status' => 'published', 'version' => 3,
        ]);
});

it('refuses to publish beyond the open limit of a section and class subject', function () {
    foreach (range(1, 5) as $n) {
        p5aPublished($this->w);
    }

    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    $saved = p5aSave($this, $this->w, $created['id'], 1)->assertOk()->json('data');

    p5aTransition($this, $this->w, $created['id'], 'publish', $saved['version'])
        ->assertStatus(422)->assertJsonPath('code', 'assessment.open_limit')->assertJsonPath('max', 5);

    // Closed checks do not count.
    DB::table('assessments')->where('status', 'published')->limit(1)->update(['status' => 'closed', 'closed_at' => now(), 'closed_by_user_id' => $this->w['instructor']->id]);
    p5aTransition($this, $this->w, $created['id'], 'publish', $saved['version'])->assertOk();
});

it('publishes only when the window still opens today or later', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    $saved = p5aSave($this, $this->w, $created['id'], 1)->assertOk()->json('data');
    $this->travelTo('2026-10-21 06:00:00');

    p5aTransition($this, $this->w, $created['id'], 'publish', $saved['version'])
        ->assertStatus(422)->assertJsonPath('code', 'assessment.incomplete')->assertJsonPath('problems.0.code', 'opens_in_past');
});

it('closes a published check only once it opened, and closed is final', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    $saved = p5aSave($this, $this->w, $created['id'], 1, ['opens_on' => '2026-10-22', 'closes_on' => '2026-10-24'])->assertOk()->json('data');
    $published = p5aTransition($this, $this->w, $created['id'], 'publish', $saved['version'])->assertOk()->json('data');

    expect($published['phase'])->toBe('upcoming')
        ->and($published['allowed_actions']['close'])->toBeFalse();

    p5aTransition($this, $this->w, $created['id'], 'close', $published['version'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'assessment.not_open')
        ->assertJsonPath('phase', 'upcoming')
        ->assertJsonPath('opens_on', '2026-10-22')
        ->assertJsonPath('closes_on', '2026-10-24');

    $this->travelTo('2026-10-22 06:00:00');
    $closed = p5aTransition($this, $this->w, $created['id'], 'close', $published['version'])->assertOk()->json('data');

    expect($closed)->toMatchArray(['status' => 'closed', 'phase' => 'closed', 'version' => $published['version'] + 1])
        ->and($closed['closed_at'])->not->toBeNull()
        ->and($closed['allowed_actions'])->toBe(['save' => false, 'publish' => false, 'close' => false, 'cancel' => false, 'enter_marks' => false, 'results' => true, 'print' => true]);

    foreach (['close', 'cancel', 'publish'] as $action) {
        p5aTransition($this, $this->w, $created['id'], $action, $closed['version'])
            ->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', 'closed');
    }

    $audit = DB::table('audit_logs')->where('event', 'assessment.closed')->get();
    expect($audit)->toHaveCount(1)
        ->and(json_decode((string) $audit[0]->properties, true))->toEqual([
            'assessment_id' => $created['id'], 'assignment_id' => $this->w['assignment']->id, 'delivery' => 'in_app',
            'item_count' => 3, 'from_status' => 'published', 'to_status' => 'closed', 'version' => $closed['version'],
        ]);
});

it('cancels a draft, and a published check only while nobody answered', function () {
    $draft = p5aCreate($this, $this->w)->assertCreated()->json('data');
    $cancelled = p5aTransition($this, $this->w, $draft['id'], 'cancel', 1)->assertOk()->json('data');
    expect($cancelled)->toMatchArray(['status' => 'cancelled', 'phase' => 'cancelled', 'published_at' => null])
        ->and($cancelled['cancelled_at'])->not->toBeNull()
        ->and($cancelled['allowed_actions'])->toBe(['save' => false, 'publish' => false, 'close' => false, 'cancel' => false, 'enter_marks' => false, 'results' => false, 'print' => false]);

    // A published check without responses keeps its publication (C6).
    $quiet = p5aPublishedVia($this, $this->w);
    $gone = p5aTransition($this, $this->w, $quiet['id'], 'cancel', $quiet['version'])->assertOk()->json('data');
    expect($gone['status'])->toBe('cancelled')
        ->and($gone['published_at'])->toBe($quiet['published_at'])
        ->and(DB::table('assessments')->where('id', $quiet['id'])->value('published_by_user_id'))->toBe($this->w['instructor']->id);

    // An attempt exists: 409 has_responses.
    $answered = p5aPublishedVia($this, $this->w);
    expect($answered['allowed_actions']['cancel'])->toBeTrue();
    p5AttemptFor(Assessment::query()->findOrFail($answered['id']), $this->w['enrollment']);
    $read = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$answered['id']))->assertOk()->json('data');
    expect($read['allowed_actions']['cancel'])->toBeFalse();
    p5aTransition($this, $this->w, $answered['id'], 'cancel', $answered['version'])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.has_responses');

    // A paper sheet exists: 409 has_responses.
    $paper = p5aPublishedVia($this, $this->w, 'paper');
    p5SheetFor($this->w, Assessment::query()->findOrFail($paper['id']), $this->w['enrollment'], ['status' => 'absent']);
    p5aTransition($this, $this->w, $paper['id'], 'cancel', $paper['version'])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.has_responses');

    // Cancelled is final.
    foreach (['publish', 'close', 'cancel'] as $action) {
        p5aTransition($this, $this->w, $gone['id'], $action, $gone['version'])
            ->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', 'cancelled');
    }

    $audit = DB::table('audit_logs')->where('event', 'assessment.cancelled')->orderBy('id')->get();
    expect($audit)->toHaveCount(2)
        ->and(json_decode((string) $audit[1]->properties, true))->toEqual([
            'assessment_id' => $quiet['id'], 'assignment_id' => $this->w['assignment']->id, 'delivery' => 'in_app',
            'item_count' => 3, 'from_status' => 'published', 'to_status' => 'cancelled', 'version' => $gone['version'],
        ]);
});

it('refuses a stale version on every transition and writes nothing', function () {
    $created = p5aCreate($this, $this->w)->assertCreated()->json('data');
    p5aSave($this, $this->w, $created['id'], 1)->assertOk();

    foreach (['publish', 'close', 'cancel'] as $action) {
        p5aTransition($this, $this->w, $created['id'], $action, 1)
            ->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', 2);
    }

    p5aAsInstructor($this, $this->w)->postJson(p5aPath($this->w, '/assessments/'.$created['id'].'/publish'), ['version' => 2, 'status' => 'published'])
        ->assertStatus(422)->assertJsonValidationErrors(['status']);
    p5aAsInstructor($this, $this->w)->postJson(p5aPath($this->w, '/assessments/'.$created['id'].'/publish'), [])
        ->assertStatus(422)->assertJsonValidationErrors(['version']);

    expect(DB::table('assessments')->where('id', $created['id'])->value('status'))->toBe('draft')
        ->and(DB::table('audit_logs')->where('event', 'assessment.published')->count())->toBe(0);
});

it('lists the checks of the section and class subject, newest first, filtered by status', function () {
    $this->travelTo('2026-10-18 06:00:00');
    $older = p5aCreate($this, $this->w, ['title' => 'প্রথম যাচাই'])->assertCreated()->json('data');
    $this->travelTo('2026-10-19 06:00:00');
    $published = p5aPublishedVia($this, $this->w);
    $this->travelTo('2026-10-20 06:00:00');
    $newest = p5aCreate($this, $this->w, ['title' => 'নতুন যাচাই', 'delivery' => 'paper'])->assertCreated()->json('data');
    p5AttemptFor(Assessment::query()->findOrFail($published['id']), $this->w['enrollment']);

    $page = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure([
            'data' => ['*' => [
                'id', 'title', 'delivery', 'status', 'phase', 'opens_on', 'closes_on', 'item_count',
                'participation' => ['not_started', 'in_progress', 'submitted', 'ended_unsubmitted', 'not_entered', 'entered', 'absent'],
                'created_by' => ['display_name'], 'updated_at',
            ]],
            'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'],
        ])
        ->json();

    expect(array_column($page['data'], 'id'))->toBe([$newest['id'], $published['id'], $older['id']])
        ->and($page['meta'])->toMatchArray(['current_page' => 1, 'last_page' => 1, 'total' => 3, 'from' => 1, 'to' => 3])
        ->and($page['data'][0]['participation'])->toMatchArray(['not_entered' => 3, 'not_started' => 0])
        ->and($page['data'][1]['participation'])->toMatchArray(['not_started' => 2, 'in_progress' => 1, 'not_entered' => 0]);

    $drafts = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments?status=draft&per_page=1&page=2'))->assertOk()->json();
    expect(array_column($drafts['data'], 'id'))->toBe([$older['id']])
        ->and($drafts['meta'])->toMatchArray(['current_page' => 2, 'last_page' => 2, 'per_page' => 1, 'total' => 2]);

    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments?status=open'))->assertStatus(422)->assertJsonValidationErrors(['status']);
    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments?sort=title'))->assertStatus(422)->assertJsonValidationErrors(['sort']);
    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments?per_page=51'))->assertStatus(422)->assertJsonValidationErrors(['per_page']);
});

it('lets team teachers of the same section and class subject manage one check, and nobody else', function () {
    [$colleague, $colleagueMembership] = instructorMember($this->w['institute'], '01977777766');
    $team = assignmentFor($this->w['section'], $this->w['classSubject'], $colleagueMembership, $this->w['admin'], ['status' => InstructorAssignmentStatus::Active]);
    $published = p5aPublishedVia($this, $this->w);

    $teamPath = institutePath($this->w['institute'], '/my-classes/'.$team->id.'/assessments/'.$published['id']);
    $seen = actAs($this, $colleague)->getJson($teamPath)->assertOk()->json('data');
    expect($seen['id'])->toBe($published['id'])
        ->and($seen['assignment']['id'])->toBe($team->id);

    actAs($this, $colleague)->postJson($teamPath.'/cancel', ['version' => $published['version']])->assertOk();
    $audit = DB::table('audit_logs')->where('event', 'assessment.cancelled')->first();
    expect(json_decode((string) $audit->properties, true)['assignment_id'])->toBe($team->id)
        ->and($audit->actor_user_id)->toBe($colleague->id);

    // A teacher of another section of the same class, and the path assignment of another instructor: 404.
    [$other, $otherMembership] = instructorMember($this->w['institute'], '01977777767');
    $otherSection = sectionFor($this->w['class'], $this->w['admin'], 'খ');
    $foreign = assignmentFor($otherSection, $this->w['classSubject'], $otherMembership, $this->w['admin'], ['status' => InstructorAssignmentStatus::Active]);
    actAs($this, $other)->getJson(institutePath($this->w['institute'], '/my-classes/'.$foreign->id.'/assessments/'.$published['id']))->assertNotFound();
    actAs($this, $other)->getJson(p5aPath($this->w, '/assessments/'.$published['id']))->assertNotFound();
    actAs($this, $other)->postJson(p5aPath($this->w, '/assessments'), ['create_key' => learningKey(), 'title' => 'যাচাই', 'delivery' => 'in_app'])->assertNotFound();

    // An ended assignment loses every read and write at once.
    $this->w['assignment']->forceFill(['status' => InstructorAssignmentStatus::Ended, 'ended_at' => now()])->save();
    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments'))->assertNotFound();
    p5aCreate($this, $this->w)->assertNotFound();
});
