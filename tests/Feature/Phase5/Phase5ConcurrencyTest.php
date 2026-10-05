<?php

/*
| Real lock contention of the Phase 5 writers against vth_platform_test
| (spec §6.3–§6.6, D-221), with committed data (CommittedTestData), a
| second connection (`race`) with a 1-second lock wait, and competing
| commits placed at pinned points of the writer's transaction (afterFirstQuery):
|
| - P5C_PROFILE, right after the learner's profile row is locked;
| - P5C_USER, a plain read of the authority re-check (after the snapshot);
| - P5C_ENROL, right after a shared lock on an enrolment;
| - P5C_ASSIGNMENT, right after the assignment's shared lock;
| - P5C_ASSESSMENT, right after the assessment's exclusive lock.
|
| A commit placed after the snapshot models a competing transaction that
| committed while this one waited for a lock: the writer must see it
| through its locking reads. Two writes cannot run at the same instant in
| one PHP process, so a serialisation point is proven directly (while the
| writer holds a lock, the race connection's request for it times out).
| Every case takes exactly one ConcurrentTransaction attempt, except the
| T6 create-key race (two: the one that meets the unique and its single
| re-run), and none deadlocks.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';
require_once __DIR__.'/../../Helpers/Race.php';

use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

const P5C_PROFILE = '/from `learning_profiles` .*for update/';
const P5C_USER = '/from `users` where `users`\.`id` = \?/';
const P5C_ENROL = '/from `student_enrollments` .*lock in share mode/';
const P5C_ASSIGNMENT = '/from `instructor_assignments` where `instructor_assignments`\.`id` = \? limit 1 lock in share mode/';
const P5C_ASSESSMENT = '/from `assessments` where `assessments`\.`id` = \? limit 1 for update/';
const P5C_CURRICULA = '/from `curricula` where `id` = \? limit 1 lock in share mode/';

beforeEach(function () {
    config(['database.connections.race' => config('database.connections.'.config('database.default'))]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    DB::connection('race')->statement('SET SESSION innodb_lock_wait_timeout = 1');
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld();
});

afterEach(function () {
    $race = DB::connection('race');

    while ($race->transactionLevel() > 0) {
        $race->rollBack();
    }

    DB::purge('race');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
});

if (! function_exists('p5cRace')) {
    function p5cRace(): ConnectionInterface
    {
        $race = DB::connection('race');
        $race->beginTransaction();

        return $race;
    }

    /**
     * Counts the transactions begun on the default connection from now on.
     *
     * @return Closure(): int
     */
    function p5cAttempts(): Closure
    {
        $count = 0;
        $default = DB::getDefaultConnection();
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$count, $default): void {
            if ($event->connectionName === $default && DB::connection($default)->transactionLevel() === 1) {
                $count++;
            }
        });

        return function () use (&$count): int {
            return $count;
        };
    }

    /**
     * Records the SQL the default connection starts to run from now on
     * (before it runs, so a statement that waits and times out is listed).
     *
     * @return Closure(): list<string>
     */
    function p5cLog(): Closure
    {
        $log = [];
        $default = DB::getDefaultConnection();
        DB::connection($default)->beforeExecuting(function (string $sql) use (&$log): void {
            $log[] = $sql;
        });

        return function () use (&$log): array {
            return $log;
        };
    }

    /**
     * Proves that the writer holds a lock: the race connection's locking
     * read of the row waits and times out.
     */
    function p5cIsHeld(string $table, string $column, string $value): bool
    {
        try {
            DB::connection('race')->table($table)->where($column, $value)->lockForUpdate()->first();
        } catch (QueryException $exception) {
            return str_contains($exception->getMessage(), 'Lock wait timeout');
        } finally {
            while (DB::connection('race')->transactionLevel() > 0) {
                DB::connection('race')->rollBack();
            }
        }

        return false;
    }

    /**
     * Commits on the race connection what CloseAssessment would leave.
     *
     * @param  array<string, mixed>  $w
     */
    function p5cRaceClose(array $w, string $assessmentId): void
    {
        $race = p5cRace();
        $race->table('assessments')->where('id', $assessmentId)->update([
            'status' => 'closed', 'closed_at' => now(), 'closed_by_user_id' => $w['instructor']->id, 'version' => DB::raw('`version` + 1'), 'updated_at' => now(),
        ]);
        $race->commit();
    }

    /**
     * Commits on the race connection an attempt of a roster child, as
     * StartAttempt would have stored it.
     *
     * @param  array<string, mixed>  $w
     */
    function p5cRaceAttempt(array $w, string $assessmentId, int $index): void
    {
        $race = p5cRace();
        $enrollment = $w['enrollments'][$index];
        $race->table('assessment_attempts')->insert([
            'id' => newUlid(), 'assessment_id' => $assessmentId, 'delivery' => 'in_app', 'institute_id' => $w['institute']->id,
            'class_section_id' => $w['section']->id, 'class_subject_id' => $w['classSubject']->id, 'subject_id' => $w['classSubject']->subject_id,
            'student_user_id' => $enrollment->student_user_id, 'student_enrollment_id' => $enrollment->id, 'status' => 'open', 'start_key' => learningKey(),
            'started_on' => '2026-10-20', 'started_at' => learningStamp(), 'last_activity_at' => learningStamp(), 'created_at' => learningStamp(), 'updated_at' => learningStamp(),
        ]);
        $race->commit();
    }

    /**
     * Commits on the race connection a move of a roster child to another
     * section (ManageEnrollments::move: the enrolment ends as `moved`, a new
     * active enrolment starts there).
     *
     * @param  array<string, mixed>  $w
     */
    function p5cRaceMove(array $w, int $index, string $sectionId): string
    {
        $race = p5cRace();
        $from = (array) $race->table('student_enrollments')->where('id', $w['enrollments'][$index]->id)->first();
        $generated = $race->table('information_schema.columns')->where('table_schema', DB::raw('database()'))->where('table_name', 'student_enrollments')
            ->where('generation_expression', '<>', '')->selectRaw('column_name as name')->pluck('name')->all();
        $from = array_diff_key($from, array_flip($generated));
        $race->table('student_enrollments')->where('id', $from['id'])->update(['status' => 'moved', 'ended_at' => now(), 'version' => $from['version'] + 1]);
        $id = newUlid();
        $race->table('student_enrollments')->insert([
            ...$from, 'id' => $id, 'class_section_id' => $sectionId, 'status' => 'active', 'roll_number' => null, 'previous_enrollment_id' => $from['id'],
            'activated_at' => now(), 'ended_at' => null, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $race->commit();

        return $id;
    }
}

it('(1) makes an answer wait behind the close\'s lock without holding its attempt, then refuses it as closed', function () {
    $w = $this->w;
    $check = p5aPublished($w);
    p5aStart($this, $w, $check->id)->assertCreated();
    $item = p5aItems($check)[0];

    // The teacher's close holds X on the assessment: the answer's assessment S waits (and times out here); no attempt lock was taken.
    $race = p5cRace();
    $race->table('assessments')->where('id', $check->id)->lockForUpdate()->first();
    $log = p5cLog();
    p5aAnswer($this, $w, $check->id, $item->id, ['option_key' => 1])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    $race->rollBack();

    $sql = $log();
    expect(collect($sql)->contains(fn (string $q): bool => preg_match('/from `assessments` where `assessments`\.`id` = \? limit 1 lock in share mode/', $q) === 1))->toBeTrue()
        ->and(collect($sql)->contains(fn (string $q): bool => str_contains($q, 'from `assessment_attempts`') && str_contains($q, 'for update')))->toBeFalse()
        ->and(DB::table('assessment_answers')->count())->toBe(0);

    // The close commits while the answer waits: the answer's locking read sees it.
    afterFirstQuery(P5C_ENROL, fn () => p5cRaceClose($w, $check->id));
    $attempts = p5cAttempts();
    p5aAnswer($this, $w, $check->id, $item->id, ['option_key' => 1])->assertStatus(409)->assertJsonPath('code', 'assessment.attempt_closed');

    expect($attempts())->toBe(1)->and(DB::table('assessment_answers')->count())->toBe(0);
});

it('(2) answers 404 to a start after a cancel, and 409 has_responses to a cancel after a start it did not see', function () {
    $w = $this->w;
    $first = p5aPublished($w);

    afterFirstQuery(P5C_USER, function () use ($w, $first): void {
        $race = p5cRace();
        $race->table('assessments')->where('id', $first->id)->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $w['instructor']->id, 'version' => 2]);
        $race->commit();
    });
    $attempts = p5cAttempts();
    p5aStart($this, $w, $first->id)->assertNotFound();
    expect($attempts())->toBe(1)->and(DB::table('assessment_attempts')->count())->toBe(0);

    $second = p5aPublished($w);
    afterFirstQuery(P5C_ASSIGNMENT, fn () => p5cRaceAttempt($w, $second->id, 1));
    $attempts = p5cAttempts();
    p5aTransition($this, $w, $second->id, 'cancel', 1)->assertStatus(409)->assertJsonPath('code', 'assessment.has_responses');

    expect($attempts())->toBe(1)
        ->and(DB::table('assessments')->where('id', $second->id)->value('status'))->toBe('published');
});

it('(3) refuses the second of two sheet saves of one child, first saves and versioned saves alike', function () {
    $w = $this->w;
    $paper = p5aPublished($w, ['delivery' => 'paper'], [$w['q'][0], $w['q'][2], $w['q'][3]]);
    $child = $w['enrollments'][0];

    // Both with version null: the unique key, through AssessmentIdempotency, with the committed sheet's version.
    afterFirstQuery(P5C_ENROL, function () use ($w, $paper, $child): void {
        $race = p5cRace();
        $race->table('assessment_paper_sheets')->insert([
            'id' => newUlid(), 'assessment_id' => $paper->id, 'delivery' => 'paper', 'institute_id' => $w['institute']->id, 'class_section_id' => $w['section']->id,
            'class_subject_id' => $w['classSubject']->id, 'subject_id' => $w['classSubject']->subject_id, 'student_enrollment_id' => $child->id,
            'student_user_id' => $child->student_user_id, 'status' => 'absent', 'entered_by_membership_id' => $w['instructorMembership']->id,
            'entered_by_user_id' => $w['instructor']->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $race->commit();
    });
    $attempts = p5cAttempts();
    p5aSaveSheet($this, $w, $paper->id, $child->id, ['version' => null, 'absent' => true])
        ->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', 1);
    expect($attempts())->toBe(1)->and(DB::table('assessment_paper_sheets')->count())->toBe(1);

    // Both with version 1: the locked row's version.
    afterFirstQuery(P5C_ENROL, function () use ($paper, $child): void {
        $race = p5cRace();
        $race->table('assessment_paper_sheets')->where('assessment_id', $paper->id)->where('student_user_id', $child->student_user_id)->update(['version' => 2, 'updated_at' => now()]);
        $race->commit();
    });
    $attempts = p5cAttempts();
    p5aSaveSheet($this, $w, $paper->id, $child->id, ['version' => 1, 'absent' => true])
        ->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', 2);

    expect($attempts())->toBe(1)
        ->and(DB::table('assessment_paper_sheets')->value('version'))->toBe(2)
        ->and(DB::table('audit_logs')->where('event', 'assessment_paper_sheet.saved')->count())->toBe(0);
});

it('(4) replays a create key that a twin committed first, after exactly one re-run', function () {
    $w = $this->w;
    $key = learningKey();
    $raced = null;

    afterFirstQuery(P5C_ASSIGNMENT, function () use ($w, $key, &$raced): void {
        $race = p5cRace();
        $row = p5AssessmentRow($w, ['create_key' => $key, 'title' => 'যুক্তবর্ণের ছোট যাচাই']);
        $race->table('assessments')->insert($row);
        $race->commit();
        $raced = $row['id'];
    });
    $attempts = p5cAttempts();
    $response = p5aCreate($this, $w, ['create_key' => $key])->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect($response->json('data.id'))->toBe($raced)
        ->and($attempts())->toBe(2)
        ->and(DB::table('assessments')->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('event', 'assessment.created')->count())->toBe(0);
});

it('(5) pins a new draft to the curriculum version current at its curricula lock, in either order, without a deadlock', function () {
    $w = $this->w;
    $edition = curriculumVersionFor($w['curriculum'], $w['author'], [], $w['reviewer']);
    copyOutline($w['curriculumVersion'], $edition);
    $publish = function (ConnectionInterface $connection) use ($w, $edition): void {
        $connection->table('curriculum_versions')->where('id', $w['curriculumVersion']->id)->update(['status' => 'superseded', 'superseded_at' => now(), 'version' => DB::raw('`version` + 1')]);
        $connection->table('curriculum_versions')->where('id', $edition->id)->update([
            'status' => 'published', 'submitted_at' => now(), 'document_sha256' => str_repeat('b', 64), 'published_at' => now(),
            'published_by_user_id' => $w['reviewer']->id, 'version' => DB::raw('`version` + 1'),
        ]);
    };

    // The create holds `curricula` S: a publish (which X-locks curricula first) waits; the draft pins the old version.
    $held = null;
    afterFirstQuery(P5C_CURRICULA, function () use ($w, &$held): void {
        $held = p5cIsHeld('curricula', 'id', $w['curriculum']->id);
    });
    $attempts = p5cAttempts();
    $before = p5aCreate($this, $w)->assertCreated()->json('data');
    expect($held)->toBeTrue()
        ->and($attempts())->toBe(1)
        ->and($before['curriculum_version_id'])->toBe($w['curriculumVersion']->id);

    // The publish commits while the create waits for its locks: the locking read returns the new edition.
    afterFirstQuery(P5C_ASSIGNMENT, function () use ($publish): void {
        $race = p5cRace();
        $publish($race);
        $race->commit();
    });
    $attempts = p5cAttempts();
    $after = p5aCreate($this, $w)->assertCreated()->json('data');

    expect($attempts())->toBe(1)
        ->and($after['curriculum_version_id'])->toBe($edition->id)
        ->and(DB::table('assessments')->where('id', $before['id'])->value('curriculum_version_id'))->toBe($w['curriculumVersion']->id);
});

it('(6) refuses a publish when a question set was withdrawn after its snapshot', function () {
    $w = $this->w;
    $created = p5aCreate($this, $w)->assertCreated()->json('data');
    $saved = p5aSave($this, $w, $created['id'], $created['version'])->assertOk()->json('data');

    afterFirstQuery(P5C_ASSESSMENT, function () use ($w): void {
        $race = p5cRace();
        $race->table('content_versions')->where('id', $w['set']['version']->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $w['reviewer']->id]);
        $race->commit();
    });
    $attempts = p5cAttempts();
    $response = p5aTransition($this, $w, $created['id'], 'publish', $saved['version'])->assertStatus(422)->assertJsonPath('code', 'assessment.incomplete');

    expect(array_column($response->json('problems'), 'code'))->toContain('question_unavailable')
        ->and($attempts())->toBe(1)
        ->and(DB::table('assessments')->where('id', $created['id'])->value('status'))->toBe('draft');
});

it('(7) refuses a sheet save for a child whose move committed after its snapshot', function () {
    $w = $this->w;
    $paper = p5aPublished($w, ['delivery' => 'paper'], [$w['q'][0], $w['q'][2], $w['q'][3]]);
    $other = sectionFor($w['class'], $w['admin'], 'খ');

    afterFirstQuery(P5C_USER, fn () => p5cRaceMove($w, 0, $other->id));
    $attempts = p5cAttempts();
    p5aSaveSheet($this, $w, $paper->id, $w['enrollments'][0]->id, ['version' => null, 'absent' => true])->assertNotFound();

    expect($attempts())->toBe(1)->and(DB::table('assessment_paper_sheets')->count())->toBe(0);
});

it('(8) answers 404 to an answer whose child moved to another section while it waited on the enrolment', function () {
    $w = $this->w;
    $check = p5aPublished($w);
    p5aStart($this, $w, $check->id)->assertCreated();
    $other = sectionFor($w['class'], $w['admin'], 'খ');

    afterFirstQuery(P5C_PROFILE, fn () => p5cRaceMove($w, 0, $other->id));
    $attempts = p5cAttempts();
    p5aAnswer($this, $w, $check->id, p5aItems($check)[0]->id, ['option_key' => 1])->assertNotFound();

    expect($attempts())->toBe(1)
        ->and(DB::table('assessment_answers')->count())->toBe(0)
        ->and(DB::table('assessment_attempts')->value('status'))->toBe('open');
});

it('(9) answers 404 to a draft save whose assignment ended after its snapshot', function () {
    $w = $this->w;
    $created = p5aCreate($this, $w)->assertCreated()->json('data');

    afterFirstQuery(P5C_USER, function () use ($w): void {
        $race = p5cRace();
        $race->table('instructor_assignments')->where('id', $w['assignment']->id)->update(['status' => InstructorAssignmentStatus::Ended->value, 'ended_at' => now()]);
        $race->commit();
    });
    $attempts = p5cAttempts();
    p5aSave($this, $w, $created['id'], $created['version'])->assertNotFound();

    expect($attempts())->toBe(1)
        ->and(DB::table('assessment_items')->count())->toBe(0)
        ->and((int) DB::table('assessments')->where('id', $created['id'])->value('version'))->toBe($created['version']);
});

it('(10) serialises two practice starts of one student on the profile: one 201, one 200', function () {
    $w = $this->w;
    $m1 = $w['catalogue']['m1'];
    $practice = p5PracticeVersionFor($w, $m1);
    $question = checkQuestionFor($practice, 'choice', 1, $w['outline']['concepts']['first']);
    checkOptionFor($question, 1, true);
    checkOptionFor($question, 2);
    p5aRecurring($w, 0, $m1, '2026-10-17', '2026-10-18');
    $start = fn () => p5aAsStudent($this, $w)->postJson(institutePath($w['institute'], '/learning/class-subjects/'.$w['classSubject']->id.'/practice-runs'), [
        'request_key' => learningKey(), 'learning_misconception_id' => $m1->learning_misconception_id,
    ]);

    $held = null;
    afterFirstQuery(P5C_PROFILE, function () use ($w, &$held): void {
        $held = p5cIsHeld('learning_profiles', 'student_user_id', $w['student']->id);
    });
    $attempts = p5cAttempts();
    $runId = $start()->assertCreated()->json('data.id');
    expect($held)->toBeTrue()->and($attempts())->toBe(1);

    $attempts = p5cAttempts();
    $start()->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.id', $runId);
    expect($attempts())->toBe(1)->and(DB::table('learning_runs')->where('kind', 'practice')->count())->toBe(1);
});

it('(11) answers 404 to an attempt start when the session closed after its snapshot', function () {
    $w = $this->w;
    $check = p5aPublished($w);

    afterFirstQuery(P5C_USER, function () use ($w): void {
        $race = p5cRace();
        $race->table('academic_sessions')->where('id', $w['session']->id)->update(['status' => 'closed', 'closed_at' => now()]);
        $race->table('student_enrollments')->where('academic_session_id', $w['session']->id)->update(['status' => 'completed', 'ended_at' => now()]);
        $race->table('instructor_assignments')->where('academic_session_id', $w['session']->id)->update(['status' => 'ended', 'ended_at' => now()]);
        $race->commit();
    });
    $attempts = p5cAttempts();
    p5aStart($this, $w, $check->id)->assertNotFound();

    expect($attempts())->toBe(1)->and(DB::table('assessment_attempts')->count())->toBe(0);
});
