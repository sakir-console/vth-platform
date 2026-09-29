<?php

/*
| Per-actor scoping of the learner reads and writes (Phase 4, spec §4.2,
| §4.3, D-158): the student's own current enrolment at the path institute
| only (planned, ended, another institute, another session class → 404;
| the home and progress answer `current_class: null`), active class
| subjects of that class, placed lessons only, their own runs only; the
| permission and the feature before any lookup.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
    p4Question($this->world['version'], 'choice', 1, $this->concept);
});

it('answers every scoped learner route for the current enrolment', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');

    p4Home($this, $this->world)->assertOk()->assertJsonPath('data.current_class.enrollment_id', $this->world['enrollment']->id);
    p4Subject($this, $this->world)->assertOk()->assertJsonPath('data.class_subject.id', $this->world['classSubject']->id);
    p4Progress($this, $this->world)->assertOk()->assertJsonCount(1, 'data.subjects');
    p4ShowRun($this, $this->world, $runId)->assertOk();
    p4Rewards($this, $this->world)->assertOk();
});

it('treats a planned or ended enrolment as no current class', function (string $status) {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $run = learningRunFor($this->world, ['start_key' => learningKey(), 'content_id' => $this->world['content']->id, 'status' => 'completed', 'outcome' => 'passed', 'round_number' => 1,
        'ended_at' => learningStamp(), 'ended_on' => now()->toDateString()]);
    starFor($run, 'lesson_finished', $this->world['content']->id, ['amount' => 3]);
    $this->world['enrollment']->forceFill([
        'status' => EnrollmentStatus::from($status),
        'activated_at' => $status === 'planned' ? null : $this->world['enrollment']->activated_at,
        'ended_at' => $status === 'planned' ? null : now(),
    ])->save();

    p4Home($this, $this->world)->assertOk()
        ->assertJsonPath('data.current_class', null)
        ->assertJsonPath('data.continue_run', null)
        ->assertJsonPath('data.subjects', [])
        ->assertJsonPath('data.refreshers_due', [])
        ->assertJsonPath('data.remediations', [])
        ->assertJsonPath('data.foundation_offers', [])
        ->assertJsonPath('data.rewards.stars_total', 3);
    p4Progress($this, $this->world)->assertOk()->assertJsonPath('data.current_class', null)->assertJsonPath('data.subjects', []);
    p4Rewards($this, $this->world)->assertOk()->assertJsonPath('data.stars.total', 3);

    p4Subject($this, $this->world)->assertNotFound();
    p4ShowRun($this, $this->world, $runId)->assertNotFound();
    p4StartLesson($this, $this->world)->assertNotFound();
    p4Check($this, $this->world, $runId)->assertNotFound();
    p4Media($this, $this->world, $runId, newUlid())->assertNotFound();
})->with(['planned' => 'planned', 'completed' => 'completed']);

it('answers 404 in another session class, including for the runs of the earlier class', function () {
    $runId = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $old = $this->world['classSubject'];
    $next = p4NewClass($this->world);

    p4ShowRun($this, $next, $runId)->assertNotFound();
    p4Confuse($this, $next, $runId, 'primary')->assertNotFound();
    p4Subject($this, $next, $old->id)->assertNotFound();
    p4Home($this, $next)->assertOk()->assertJsonPath('data.current_class.enrollment_id', $next['enrollment']->id)->assertJsonPath('data.continue_run', null);
});

it('answers 404 for an institute that is not the student\'s', function () {
    $other = p4World('01822222222', '012346', 'sp4other', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    $foreign = [...$this->world, 'institute' => $other['institute'], 'classSubject' => $other['classSubject']];

    p4Home($this, $foreign)->assertNotFound();
    p4Rewards($this, $foreign)->assertNotFound();
    p4Subject($this, $foreign)->assertNotFound();
    p4StartLesson($this, $foreign)->assertNotFound();
});

it('answers 404 for a class subject that is inactive or of another class, and for a lesson that is not placed', function () {
    $nextYear = academicSessionFor($this->world['institute'], $this->world['admin'], ['status' => AcademicSessionStatus::Draft, 'name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
    $elsewhere = classSubjectFor(sessionClassFor($nextYear, $this->world['admin']), $this->world['admin'], 'mathematics');
    p4Subject($this, $this->world, $elsewhere->id)->assertNotFound();
    p4StartLesson($this, [...$this->world, 'classSubject' => $elsewhere])->assertNotFound();
    $bangla = classSubjectFor($this->world['class'], $this->world['admin'], 'bangla');
    p4Subject($this, $this->world, $bangla->id)->assertOk()->assertJsonPath('data.curriculum', null)->assertJsonPath('data.lesson_progress', []);
    p4Subject($this, $this->world, 'not-a-ulid')->assertNotFound();

    $draft = p4Content($this->world, ContentKind::Lesson, $this->world['outline']['topics'][1], [], ['status' => ContentVersionStatus::Draft]);
    p4StartLesson($this, $this->world, $draft['content']->id)->assertNotFound();
    p4StartLesson($this, $this->world, newUlid())->assertNotFound();

    $this->world['classSubject']->forceFill(['status' => AcademicRecordStatus::Archived, 'archived_at' => now(), 'archived_by_user_id' => $this->world['admin']->id])->save();
    p4Subject($this, $this->world)->assertNotFound();
    p4StartLesson($this, $this->world)->assertNotFound();
    p4Home($this, $this->world)->assertOk()->assertJsonCount(1, 'data.subjects')->assertJsonPath('data.subjects.0.subject.key', 'bangla');
});

it('never reaches another student\'s run, even a classmate\'s in the same class', function () {
    $mine = p4StartLesson($this, $this->world)->assertCreated()->json('data.id');
    $classmate = studentMemberOf($this->world['institute'], 'sp4classmate');
    enrollmentFor($this->world['section'], membershipOf($classmate, $this->world['institute']), $this->world['admin'], ['status' => EnrollmentStatus::Active]);
    learnerFor($classmate);
    $theirs = [...$this->world, 'student' => $classmate];

    p4ShowRun($this, $theirs, $mine)->assertNotFound();
    p4Check($this, $theirs, $mine)->assertNotFound();
    p4Media($this, $theirs, $mine, newUlid())->assertNotFound();
    p4Home($this, $theirs)->assertOk()->assertJsonPath('data.continue_run', null);
    expect(DB::table('learning_runs')->where('id', $mine)->value('status'))->toBe('explaining');
});

it('checks the permission and the feature before any lookup', function () {
    p4EnableLearning($this->world['institute'], $this->world['admin'], false);

    foreach ([p4Home($this, $this->world), p4Subject($this, $this->world, newUlid()), p4Rewards($this, $this->world), p4ShowRun($this, $this->world, newUlid())] as $response) {
        $response->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled')->assertJsonPath('feature', 'learning');
    }

    p4EnableLearning($this->world['institute'], $this->world['admin']);
    [$teacher] = instructorMember($this->world['institute']);
    actAs($this, $teacher);
    $this->getJson(p4Path($this->world))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    actAs($this, $this->world['admin']);
    $this->getJson(p4Path($this->world, '/progress'))->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->postJson(p4Path($this->world, "/class-subjects/{$this->world['classSubject']->id}/lessons/{$this->world['content']->id}/runs"), ['request_key' => learningKey()])
        ->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
});
