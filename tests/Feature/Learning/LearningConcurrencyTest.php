<?php

/*
| Real lock contention for learner writers against vth_platform_test (spec
| §7.1–§7.5, D-167, the D-141 amendment), with committed data
| (CommittedTestData), a second connection (`race`) with a 1-second lock
| wait, and competing commits placed at pinned points of the writer's
| transaction:
|
| - at TransactionBeginning (before the profile lock, holding nothing);
| - P_PROFILE, right after the profile row is locked (before the recheck);
| - P_USER, the recheck's last plain read (after the snapshot, before the
|   enrolment lock);
| - P_ENROL, right after the enrolment's shared lock.
|
| Every case except (11) takes exactly one transaction attempt. Two writes
| of one student cannot run at the same instant in one PHP process: the
| cases that pair two writes of the student prove the serialisation point
| directly (while one writer holds the profile, the other's first statement
| waits and times out) and then run the second write.
*/

require_once __DIR__.'/RemediationHelpers.php';
require_once __DIR__.'/../../Helpers/Race.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Learning\Support\MasteryMachine;
use App\Modules\Learning\Support\VariantSequence;
use App\Support\Database\ConcurrentTransaction;
use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

const P_PROFILE = '/from `learning_profiles` .*for update/';
const P_USER = '/from `users` where `users`\.`id` = \?/';
const P_ENROL = '/from `student_enrollments` .*lock in share mode/';

beforeEach(function () {
    config(['database.connections.race' => config('database.connections.'.config('database.default'))]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
    DB::connection('race')->statement('SET SESSION innodb_lock_wait_timeout = 1');
    $this->w = p4WalkWorld();
});

afterEach(function () {
    $race = DB::connection('race');

    while ($race->transactionLevel() > 0) {
        $race->rollBack();
    }

    DB::purge('race');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
});

if (! function_exists('p4Race')) {
    function p4Race(): ConnectionInterface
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
    function p4Attempts(): Closure
    {
        $count = 0;
        $default = DB::getDefaultConnection();
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$count, $default): void {
            if ($event->connectionName === $default) {
                $count++;
            }
        });

        return function () use (&$count): int {
            return $count;
        };
    }

    /**
     * Runs a callback once, when the next transaction begins on the default
     * connection (the writer holds no lock yet).
     */
    function p4AtTransactionBegin(Closure $then): void
    {
        $fired = false;
        $default = DB::getDefaultConnection();
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$fired, $then, $default): void {
            if (! $fired && $event->connectionName === $default) {
                $fired = true;
                $then();
            }
        });
    }

    /**
     * Records the writer's statements (with the transaction they ran in)
     * and the race's markers into one ordered log.
     *
     * @return Closure(): list<array{sql: string, txn: int}>
     */
    function p4QueryLog(array &$log): void
    {
        $txn = 0;
        $default = DB::getDefaultConnection();
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$txn, $default): void {
            if ($event->connectionName === $default && DB::connection($default)->transactionLevel() === 1) {
                $txn++;
            }
        });
        DB::listen(function (QueryExecuted $query) use (&$log, &$txn, $default): void {
            if ($query->connectionName === $default) {
                $log[] = ['sql' => $query->sql, 'txn' => DB::connection($default)->transactionLevel() > 0 ? $txn : 0];
            }
        });
    }

    /**
     * The index of the first logged statement matching a pattern, or -1.
     *
     * @param  list<array{sql: string, txn: int}>  $log
     */
    function p4LogIndex(array $log, string $pattern, int $from = 0): int
    {
        foreach ($log as $index => $entry) {
            if ($index >= $from && preg_match($pattern, $entry['sql']) === 1) {
                return $index;
            }
        }

        return -1;
    }

    /**
     * Commits on the race connection the response a first request would
     * have stored for a drawn question (the right or a wrong option).
     */
    function p4RaceResponse(ConnectionInterface $race, string $runQuestionId, string $key, bool $right): void
    {
        $drawn = $race->table('learning_run_questions')->where('id', $runQuestionId)->first();
        $option = $race->table('content_check_options')->where('content_check_question_id', $drawn->content_check_question_id)
            ->where('is_correct', $right)->orderBy('position')->first();
        $race->table('learning_responses')->insert([
            'id' => newUlid(), 'learning_run_question_id' => $drawn->id, 'learning_run_id' => $drawn->learning_run_id, 'student_user_id' => $drawn->student_user_id,
            'round_number' => $drawn->round_number, 'content_check_question_id' => $drawn->content_check_question_id, 'question_type' => $drawn->question_type,
            'question_lineage_id' => $drawn->question_lineage_id, 'learning_concept_id' => $drawn->learning_concept_id, 'option_id' => $option->id,
            'number_value' => null, 'arrangement' => null, 'is_correct' => $right, 'is_evidence' => true, 'request_key' => $key,
            'answered_on' => now()->setTimezone('Asia/Dhaka')->toDateString(), 'occurred_at' => learningStamp(),
        ]);
    }

    /**
     * Proves the serialisation point: while the writer holds the student's
     * profile row, another writer's first statement (the same locking read)
     * waits and times out.
     */
    function p4ProfileIsHeld(string $studentId): bool
    {
        try {
            DB::connection('race')->table('learning_profiles')->where('student_user_id', $studentId)->lockForUpdate()->first();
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
     * Opens round 1 of a lesson run of the content and returns the run id
     * and its drawn questions.
     *
     * @return array{0: string, 1: list<array<string, mixed>>}
     */
    function p4RaceRound(mixed $test, array $w, ?string $contentId = null): array
    {
        $runId = p4OpenRound($test, $w, $contentId);

        return [$runId, p4ShowRun($test, $w, $runId)->assertOk()->json('data.round.questions')];
    }
}

it('(1) keeps one answer per drawn question when a second request answers it under another key', function () {
    $w = $this->w;
    [$runId, $questions] = p4RaceRound($this, $w);

    // A non-final question: another request committed the right answer; this one sends a wrong answer.
    afterFirstQuery(P_PROFILE, function () use ($questions): void {
        $race = p4Race();
        p4RaceResponse($race, $questions[0]['id'], learningKey(), true);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0], false))
        ->assertStatus(409)->assertJsonPath('code', 'learning_run.question_answered')->assertJsonPath('run_question_id', $questions[0]['id']);
    expect($attempts())->toBe(1);

    p4Answer($this, $w, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertOk();

    // The round-closing question: the other request committed the same answer; this one is a replay.
    afterFirstQuery(P_PROFILE, function () use ($questions): void {
        $race = p4Race();
        p4RaceResponse($race, $questions[2]['id'], learningKey(), true);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4Answer($this, $w, $runId, $questions[2]['id'], p4AnswerFor($questions[2]))->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect($attempts())->toBe(1);

    foreach ($questions as $question) {
        expect(DB::table('learning_responses')->where('learning_run_question_id', $question['id'])->count())->toBe(1);
    }
});

it('(2) replays the same key sent twice at once, with one row', function () {
    $w = $this->w;
    [$runId, $questions] = p4RaceRound($this, $w);
    $key = learningKey();

    afterFirstQuery(P_PROFILE, function () use ($questions, $key): void {
        $race = p4Race();
        p4RaceResponse($race, $questions[0]['id'], $key, true);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]), $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect($attempts())->toBe(1)
        ->and(DB::table('learning_responses')->where('learning_run_id', $runId)->count())->toBe(1);
});

it('(3) keeps one open run when two starts race for one target', function () {
    $w = $this->w;
    $raced = null;

    p4AtTransactionBegin(function () use ($w, &$raced): void {
        $race = p4Race();
        $row = learningRunRow($w);
        $race->table('learning_runs')->insert($row);
        $race->commit();
        $raced = $row['id'];
    });
    $attempts = p4Attempts();
    p4StartLesson($this, $w)->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.id', $raced);

    expect($attempts())->toBe(1)
        ->and(DB::table('learning_runs')->where('open_target', 'lesson:'.$w['content']->id)->count())->toBe(1);
});

it('(4) answers 404 and writes nothing when the enrolment ends after the snapshot', function () {
    $w = $this->w;
    $runId = p4StartLesson($this, $w)->assertCreated()->json('data.id');
    $profile = DB::table('learning_profiles')->where('student_user_id', $w['student']->id)->value('updated_at');

    afterFirstQuery(P_USER, function () use ($w): void {
        $race = p4Race();
        $race->table('student_enrollments')->where('id', $w['enrollment']->id)->update(['status' => 'completed', 'ended_at' => now(), 'updated_at' => now()]);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4Confuse($this, $w, $runId, 'primary')->assertNotFound();

    expect($attempts())->toBe(1)
        ->and(DB::table('learning_confusions')->count())->toBe(0)
        ->and(DB::table('learning_profiles')->where('student_user_id', $w['student']->id)->value('updated_at'))->toBe($profile);
});

it('(5) refuses with feature_disabled when learning is paused while the writer waits', function () {
    $w = $this->w;
    $runId = p4StartLesson($this, $w)->assertCreated()->json('data.id');

    afterFirstQuery(P_PROFILE, function () use ($w): void {
        $race = p4Race();
        $race->table('institute_feature_states')->where('institute_id', $w['institute']->id)->where('feature_key', 'learning')
            ->update(['enabled' => false, 'changed_at' => now(), 'updated_at' => now()]);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4Confuse($this, $w, $runId, 'primary')->assertForbidden()
        ->assertJsonPath('code', 'institute.feature_disabled')->assertJsonPath('feature', 'learning');

    expect($attempts())->toBe(1)->and(DB::table('learning_confusions')->count())->toBe(0);
});

it('(6) grades an in-flight answer against a version withdrawn after its snapshot, and refuses the next request', function () {
    $w = $this->w;
    [$runId, $questions] = p4RaceRound($this, $w);
    $log = [];
    p4QueryLog($log);

    afterFirstQuery(P_ENROL, function () use ($w, &$log): void {
        $race = p4Race();
        $race->table('content_versions')->where('id', $w['version']->id)->update([
            'status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $w['reviewer']->id, 'updated_at' => now(),
        ]);
        $race->commit();
        $log[] = ['sql' => 'RACE COMMITTED', 'txn' => -1];
    });
    $attempts = p4Attempts();
    p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk();

    $committed = p4LogIndex($log, '/^RACE COMMITTED$/');
    expect($attempts())->toBe(1)
        ->and($committed)->toBeGreaterThan(-1)
        ->and(p4LogIndex($log, '/from `content_versions`/', $committed))->toBeGreaterThan($committed);

    p4Answer($this, $w, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertStatus(409)
        ->assertJsonPath('code', 'learning_run.unavailable')->assertJsonPath('reason', 'content_withdrawn');
});

it('(7) keeps the pin when a lesson publish supersedes the version during an answer, without a deadlock', function () {
    $w = $this->w;
    [$runId, $questions] = p4RaceRound($this, $w);
    $next = contentVersionFor($w['content'], $w['curriculumVersion'], $w['author'], $w['outline']['topics'][0], ['status' => ContentVersionStatus::InReview], $w['reviewer']);

    afterFirstQuery(P_ENROL, function () use ($w, $next): void {
        $race = p4Race();
        $race->table('contents')->where('id', $w['content']->id)->lockForUpdate()->first();
        $race->table('content_versions')->where('id', $w['version']->id)->update(['status' => 'superseded', 'superseded_at' => now(), 'updated_at' => now()]);
        $race->table('content_versions')->where('id', $next->id)->update(['status' => 'published', 'published_at' => now(), 'published_by_user_id' => $w['reviewer']->id, 'updated_at' => now()]);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk();

    expect($attempts())->toBe(1)
        ->and(DB::table('learning_runs')->where('id', $runId)->value('content_version_id'))->toBe($w['version']->id)
        ->and(ContentVersion::query()->findOrFail($next->id)->status)->toBe(ContentVersionStatus::Published);
    // The superseded pinned version still answers.
    p4Answer($this, $w, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertOk();
});

it('(8) answers 404 without a deadlock when the session closes under an answer, and when it closed before', function () {
    $w = $this->w;
    [$runId, $questions] = p4RaceRound($this, $w);

    afterFirstQuery(P_PROFILE, function () use ($w): void {
        $race = p4Race();
        $race->table('institutes')->where('id', $w['institute']->id)->lockForUpdate()->first();
        $race->table('academic_sessions')->where('id', $w['session']->id)->update(['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()]);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertNotFound();
    expect($attempts())->toBe(1)->and(DB::table('learning_responses')->count())->toBe(0);

    // Reopened, then closed before the request: 404 as well.
    DB::table('academic_sessions')->where('id', $w['session']->id)->update(['status' => 'active', 'closed_at' => null]);
    p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk();
    DB::table('academic_sessions')->where('id', $w['session']->id)->update(['status' => 'closed', 'closed_at' => now()]);
    p4Answer($this, $w, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertNotFound();
});

it('(9) serialises two runs of one student updating one concept, with exact counters', function () {
    $w = $this->w;
    $other = p4Content($w, ContentKind::Lesson, null, [$w['outline']['concepts']['first']], [], 'আরেকটি পাঠ');
    p4WalkQuestions($other['version'], $w['B'], 3);
    [$first, $firstQuestions] = p4RaceRound($this, $w);
    [$second, $secondQuestions] = p4RaceRound($this, $w, $other['content']->id);

    foreach ([[$first, $firstQuestions], [$second, $secondQuestions]] as [$runId, $questions]) {
        p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk();
        p4Answer($this, $w, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertOk();
    }

    $held = null;
    afterFirstQuery(P_PROFILE, function () use ($w, &$held): void {
        $held = p4ProfileIsHeld($w['student']->id);
    });
    $attempts = p4Attempts();
    p4Answer($this, $w, $first, $firstQuestions[2]['id'], p4AnswerFor($firstQuestions[2]))->assertOk()->assertJsonPath('data.run.status', 'completed');
    p4Answer($this, $w, $second, $secondQuestions[2]['id'], p4AnswerFor($secondQuestions[2]))->assertOk()->assertJsonPath('data.run.status', 'completed');

    $row = DB::table('learning_concept_mastery')->where('student_user_id', $w['student']->id)->where('learning_concept_id', $w['B'])->first();
    $fold = MasteryMachine::fold(DB::table('learning_concept_evidence')->where('student_user_id', $w['student']->id)->orderBy('occurred_at')->orderBy('id')->get())[$w['B']];

    expect($held)->toBeTrue()
        ->and($attempts())->toBe(2)
        ->and((int) $row->rounds_passed)->toBe(2)
        ->and(DB::table('learning_concept_evidence')->where('learning_concept_id', $w['B'])->count())->toBe(2)
        ->and($row->state)->toBe($fold['state'])
        ->and((int) $row->rounds_passed)->toBe($fold['rounds_passed'])
        ->and($row->last_evidence_id)->toBe($fold['last_evidence_id']);
});

it('(10) keeps one active walk when two walk starts race', function () {
    $w = $this->w;
    $raced = newUlid();

    p4AtTransactionBegin(function () use ($w, $raced): void {
        $race = p4Race();
        $race->table('learning_remediations')->insert([
            'id' => $raced, 'student_user_id' => $w['student']->id, 'institute_id' => $w['institute']->id, 'academic_session_id' => $w['session']->id,
            'session_class_id' => $w['class']->id, 'student_enrollment_id' => $w['enrollment']->id, 'class_subject_id' => $w['classSubject']->id,
            'academic_level_id' => $w['classSubject']->academic_level_id, 'subject_id' => $w['classSubject']->subject_id, 'curriculum_id' => $w['curriculum']->id,
            'curriculum_version_id' => $w['curriculumVersion']->id, 'root_learning_concept_id' => $w['C'], 'status' => 'active',
            'current_learning_concept_id' => $w['B'], 'current_action' => 'probe', 'current_depth' => 1, 'current_attempt' => 1, 'probes_used' => 0,
            'start_key' => learningKey(), 'started_at' => learningStamp(), 'created_at' => learningStamp(), 'updated_at' => learningStamp(),
        ]);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4StartWalk($this, $w, $w['C'])->assertOk()->assertHeader('Idempotent-Replayed', 'false')->assertJsonPath('data.id', $raced);

    expect($attempts())->toBe(1)
        ->and(DB::table('learning_remediations')->where('status', 'active')->count())->toBe(1);
});

it('(11) answers 409 resource.conflict after bounded retries while the profile row is held', function () {
    $w = $this->w;
    $runId = p4StartLesson($this, $w)->assertCreated()->json('data.id');
    $race = p4Race();
    $race->table('learning_profiles')->where('student_user_id', $w['student']->id)->lockForUpdate()->first();

    $attempts = p4Attempts();
    p4Confuse($this, $w, $runId, 'primary')->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    $race->rollBack();

    expect($attempts())->toBe(ConcurrentTransaction::ATTEMPTS)
        ->and(DB::table('learning_confusions')->count())->toBe(0);
});

it('(12) pins the placed version when a lesson start races a publish, and writes nothing when it races a withdrawal', function () {
    $w = $this->w;
    $next = contentVersionFor($w['content'], $w['curriculumVersion'], $w['author'], $w['outline']['topics'][0], ['status' => ContentVersionStatus::InReview], $w['reviewer']);
    $log = [];
    p4QueryLog($log);

    afterFirstQuery(P_ENROL, function () use ($w, $next): void {
        $race = p4Race();
        $race->table('contents')->where('id', $w['content']->id)->lockForUpdate()->first();
        $race->table('content_versions')->where('id', $w['version']->id)->update(['status' => 'superseded', 'superseded_at' => now(), 'updated_at' => now()]);
        $race->table('content_versions')->where('id', $next->id)->update(['status' => 'published', 'published_at' => now(), 'published_by_user_id' => $w['reviewer']->id, 'updated_at' => now()]);
        $race->commit();
    });
    $attempts = p4Attempts();
    $runId = p4StartLesson($this, $w)->assertCreated()->json('data.id');

    expect($attempts())->toBe(1)
        // Exactly one run was started, pinned to the version placed in its snapshot.
        ->and(DB::table('learning_runs')->where('content_id', $w['content']->id)->whereIn('status', ['explaining', 'checking'])->pluck('content_version_id')->all())->toBe([$w['version']->id]);

    $insert = p4LogIndex($log, '/insert into `learning_runs`/');
    $locks = array_map(fn (string $table): int => p4LogIndex($log, '/from `'.$table.'` where .*lock in share mode/', p4LogIndex($log, P_ENROL)), ['curricula', 'curriculum_versions', 'contents', 'content_versions']);
    expect($insert)->toBeGreaterThan(-1)
        ->and(min($locks))->toBeGreaterThan(-1)
        ->and($locks)->toBe(array_values(array_unique($locks)))
        ->and($locks[0] < $locks[1] && $locks[1] < $locks[2] && $locks[2] < $locks[3] && $locks[3] < $insert)->toBeTrue();
    expect(DB::table('learning_runs')->where('id', $runId)->value('content_version_id'))->toBe($w['version']->id);

    // A withdrawal of the placed version while C's lesson start waits: 404, no run row.
    afterFirstQuery(P_ENROL, function () use ($w): void {
        $race = p4Race();
        $race->table('contents')->where('id', $w['cContent']->id)->lockForUpdate()->first();
        $race->table('content_versions')->where('id', $w['cVersion']->id)->update([
            'status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $w['reviewer']->id, 'updated_at' => now(),
        ]);
        $race->commit();
    });
    $attempts = p4Attempts();
    p4StartLesson($this, $w, $w['cContent']->id)->assertNotFound();

    expect($attempts())->toBe(1)
        ->and(DB::table('learning_runs')->where('content_id', $w['cContent']->id)->count())->toBe(0);
});

it('(13) answers a confusion tap from the latest state when another tap committed before its profile lock', function () {
    $w = $this->w;
    p4Paragraph($w['version'], 'simpler_words', 1, 'সহজ কথায় ব্যাখ্যা');
    $runId = p4StartLesson($this, $w)->assertCreated()->json('data.id');
    $tap = function (string $from, string $to) use ($runId, $w): void {
        p4AtTransactionBegin(function () use ($runId, $w, $from, $to): void {
            $race = p4Race();
            $run = $race->table('learning_runs')->where('id', $runId)->first();
            $race->table('learning_confusions')->insert([
                'id' => newUlid(), 'learning_run_id' => $runId, 'student_user_id' => $w['student']->id, 'content_version_id' => $run->content_version_id,
                'trigger_kind' => 'learner', 'from_variant' => $from, 'to_variant' => $to, 'block_lineage_id' => null, 'request_key' => learningKey(),
                'occurred_at' => learningStamp(),
            ]);
            $race->table('learning_runs')->where('id', $runId)->update([
                'current_variant' => $to, 'variants_seen_mask' => $run->variants_seen_mask | VariantSequence::bit($to),
                'explain_again_count' => $run->explain_again_count + 1, 'last_activity_at' => learningStamp(), 'updated_at' => learningStamp(),
            ]);
            $race->commit();
        });
    };

    // The raced tap moved the run to simpler_words; a tap from simpler_words is current: 200.
    $tap('primary', 'simpler_words');
    $attempts = p4Attempts();
    p4Confuse($this, $w, $runId, 'simpler_words')->assertOk()->assertJsonPath('data.run.current_variant', 'simpler_words');
    expect($attempts())->toBe(1)->and(DB::table('learning_confusions')->where('learning_run_id', $runId)->count())->toBe(2);

    // A stale tap (from primary) after a raced one: 409 invalid_step, nothing written.
    $tap('simpler_words', 'simpler_words');
    $attempts = p4Attempts();
    p4Confuse($this, $w, $runId, 'primary')->assertStatus(409)->assertJsonPath('code', 'learning_run.invalid_step');
    expect($attempts())->toBe(1)->and(DB::table('learning_confusions')->where('learning_run_id', $runId)->count())->toBe(3);
});

it('(14) creates a first-ever profile outside the writer\'s transaction, and never locks a users row inside it', function () {
    $w = $this->w;
    $newcomer = studentMemberOf($w['institute'], 'sp4newcomer');
    enrollmentFor($w['section'], membershipOf($newcomer, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active]);
    $log = [];
    p4QueryLog($log);
    $attempts = p4Attempts();

    p4StartLesson($this, [...$w, 'student' => $newcomer])->assertCreated();

    $insert = p4LogIndex($log, '/insert ignore into `learning_profiles`/');
    $lock = p4LogIndex($log, P_PROFILE);
    expect($insert)->toBeGreaterThan(-1)
        ->and($log[$insert]['txn'])->toBeGreaterThan(0)
        ->and($log[$lock]['txn'])->toBeGreaterThan($log[$insert]['txn'])
        ->and($attempts())->toBe(2);

    foreach ($log as $entry) {
        if ($entry['txn'] === $log[$lock]['txn']) {
            expect(preg_match('/insert .*`learning_profiles`/', $entry['sql']))->toBe(0, $entry['sql'])
                ->and(preg_match('/from `users` .*(for update|lock in share mode)/', $entry['sql']))->toBe(0, $entry['sql']);
        }
    }
});

it('(15) writes exactly the rewards of each transaction when two lesson runs close at once', function () {
    $w = $this->w;
    $seed = p4CompletedRun($w, [], now()->subDays(3));
    foreach (range(1, 4) as $index) {
        starFor($seed, 'lesson_finished', learningTestUlid('seeded-'.$index), ['local_date' => now()->subDays(3)->toDateString(), 'occurred_at' => learningStamp(now()->subDays(3))]);
    }
    badgeFor($seed, 'first_lesson', ['local_date' => now()->subDays(3)->toDateString(), 'occurred_at' => learningStamp(now()->subDays(3))]);

    $other = p4Content($w, ContentKind::Lesson, null, [$w['outline']['concepts']['first']], [], 'আরেকটি পাঠ');
    p4WalkQuestions($other['version'], $w['B'], 3);
    [$first, $firstQuestions] = p4RaceRound($this, $w);
    [$second, $secondQuestions] = p4RaceRound($this, $w, $other['content']->id);

    foreach ([[$first, $firstQuestions], [$second, $secondQuestions]] as [$runId, $questions]) {
        p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk();
        p4Answer($this, $w, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertOk();
    }

    $held = null;
    afterFirstQuery(P_PROFILE, function () use ($w, &$held): void {
        $held = p4ProfileIsHeld($w['student']->id);
    });
    $one = p4Answer($this, $w, $first, $firstQuestions[2]['id'], p4AnswerFor($firstQuestions[2]))->assertOk()->json('data.rewards');
    $two = p4Answer($this, $w, $second, $secondQuestions[2]['id'], p4AnswerFor($secondQuestions[2]))->assertOk()->json('data.rewards');

    expect($held)->toBeTrue()
        ->and(collect($one['awards'])->pluck('reason')->all())->toContain('lesson_finished')
        ->and(collect($one['badges'])->pluck('key')->all())->toBe(['lessons_5'])
        ->and(collect($two['awards'])->pluck('reason')->all())->toContain('lesson_finished')
        ->and($two['badges'])->toBe([])
        ->and(DB::table('learning_star_events')->where('reason', 'lesson_finished')->whereIn('learning_run_id', [$first, $second])->count())->toBe(2)
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'lessons_5')->count())->toBe(1)
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'lessons_5')->value('learning_run_id'))->toBe($first);
});

it('(16) awards one streak badge when the first activity of a day is sent twice', function () {
    $w = $this->w;
    // A Thursday 10:00 in Dhaka 8 to 14 days ahead: after the world's real-clock stamp, as learner instants only
    // move forward (D-170) and a fixed past date would be clamped, and far enough that the world's own completed run
    // (real yesterday) is never the Monday before it, so the streak is exactly Tuesday, Wednesday and Thursday.
    $this->travelTo(now()->setTimezone('Asia/Dhaka')->next(CarbonInterface::THURSDAY)->addWeek()->setTime(10, 0)->utc());
    p4CompletedRun($w, [], now()->subDays(2));
    p4CompletedRun($w, [], now()->subDay());
    [$runId, $questions] = p4RaceRound($this, $w);

    $held = null;
    afterFirstQuery(P_PROFILE, function () use ($w, &$held): void {
        $held = p4ProfileIsHeld($w['student']->id);
    });
    $one = p4Answer($this, $w, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk()->json('data.rewards.badges');
    $two = p4Answer($this, $w, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertOk()->json('data.rewards.badges');

    $first = DB::table('learning_responses')->where('learning_run_question_id', $questions[0]['id'])->value('occurred_at');
    expect($held)->toBeTrue()
        ->and(collect($one)->pluck('key')->all())->toBe(['streak_3'])
        ->and($two)->toBe([])
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'streak_3')->count())->toBe(1)
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'streak_3')->value('occurred_at'))->toBe($first);
});
