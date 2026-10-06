<?php

/*
| Owner decision O-12: `vth:learning:erase-departed` erases a child's
| learning and assessment history at an institute one year after the child
| left it (the later of the last enrolment end and the membership end),
| children-first, in batches, idempotently, with one counts-only audit row
| per erasure. Mastery is global per child (D-162): only the departed
| institute's evidence goes, and the projection and the remaining evidence
| log are rebuilt from what remains. Raw builders; the database is
| vth_platform_test (RefreshDatabase, guarded by Tests\TestCase).
*/

require_once __DIR__.'/../../Helpers/Learning.php';
require_once __DIR__.'/../../Helpers/Phase5.php';
require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Models\ContentCheckOption;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Learning\Erasure\EraseInstituteHistory;
use App\Modules\Learning\Erasure\ErasureResult;
use App\Modules\Learning\Erasure\LearnerDeparture;
use App\Modules\Learning\Support\MasteryMachine;
use App\Support\Audit\AuditLog;
use App\Support\Audit\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Every per-child learner table the erasure empties, children-first, then the profile. */
const RT_CHILD_TABLES = [
    'learning_misconception_observations', 'learning_badge_awards', 'learning_star_events', 'learning_remediation_steps',
    'learning_concept_mastery', 'learning_concept_evidence', 'learning_confusions', 'learning_responses', 'learning_run_questions',
    'learning_runs', 'learning_remediations', 'assessment_answers', 'assessment_attempts', 'assessment_paper_marks',
    'assessment_paper_sheets', 'learning_profiles',
];

/** Phase 1/2, curriculum and content records the erasure never touches (R8). */
const RT_KEPT_TABLES = [
    'users', 'user_identities', 'institute_memberships', 'institute_membership_roles', 'student_enrollments', 'student_enrollment_events',
    'guardian_student_links', 'assessments', 'assessment_items', 'curricula', 'curriculum_versions', 'learning_concepts',
    'contents', 'content_versions', 'content_check_questions', 'content_check_options', 'content_check_misconception_links',
];

/**
 * The world's instructor, assignment, misconception link, and a published
 * in-app and paper assessment with one item each, at the world's institute.
 *
 * @param  array<string, mixed>  $world
 * @return array<string, mixed>
 */
function rtKit(array $world): array
{
    $first = $world['outline']['concepts']['first'];
    [$instructor, $membership] = instructorMember($world['institute'], '01977777766');
    $assignment = assignmentFor($world['section'], $world['classSubject'], $membership, $world['admin'], ['status' => InstructorAssignmentStatus::Active]);
    $assessmentWorld = [...$world, 'instructor' => $instructor, 'instructorMembership' => $membership, 'assignment' => $assignment];
    $misconception = p5MisconceptionFor($world['curriculumVersion'], $first, 'rt_mistake', $world['author']);
    $bank = p5QuestionSetFor($assessmentWorld, ['choice', 'choice', 'number'], $first);
    $inApp = p5AssessmentFor($assessmentWorld, ['status' => 'published']);
    $paper = p5AssessmentFor($assessmentWorld, ['status' => 'published', 'delivery' => 'paper']);
    $choice = checkQuestionFor($world['version'], 'choice', 2, $first);
    $right = checkOptionFor($choice, 1, true);
    $wrong = checkOptionFor($choice, 2);

    return [
        'world' => $assessmentWorld,
        'inApp' => $inApp, 'inAppItem' => p5ItemFor($inApp, $bank['questions'][0]),
        'paper' => $paper, 'paperItem' => p5ItemFor($paper, $bank['questions'][1]),
        'choice' => $choice, 'right' => $right,
        'link' => p5LinkFor($choice, $misconception, ContentCheckOption::query()->findOrFail($wrong->id)),
    ];
}

/**
 * One child's history at the world's institute, all at instant $at: a
 * walk (ended), a run of it with a drawn order question and its answer, a
 * confusion, evidence rows per [concept id, passed, round], a walk step, a
 * correct-answer star and the given extra stars, a badge, and, with a kit,
 * an observation, an in-app attempt with an answer and a paper sheet with a
 * mark. Returns the run id.
 *
 * @param  array<string, mixed>  $world
 * @param  array<string, mixed>|null  $kit
 * @param  list<array{0: string, 1: bool, 2: int}>  $evidence
 * @param  list<string>  $stars  extra star reasons: 'foundation_fixed', 'concept_mastered' (of the first evidence row)
 */
function rtHistory(array $world, ?array $kit, CarbonImmutable $at, array $evidence, string $badge, int $position, array $stars = []): string
{
    $first = $world['outline']['concepts']['first'];
    $stamp = learningStamp($at);
    $date = $at->setTimezone('Asia/Dhaka')->toDateString();
    $walk = remediationFor($world, [
        'status' => 'abandoned', 'resolution' => 'enrollment_changed', 'current_learning_concept_id' => null, 'current_action' => null,
        'current_depth' => null, 'current_attempt' => null, 'started_at' => $stamp, 'ended_at' => $stamp, 'created_at' => $stamp, 'updated_at' => $stamp,
    ]);
    $run = learningRunFor($world, [
        'status' => 'checking', 'round_number' => 2, 'focus_learning_concept_id' => $first->id, 'learning_remediation_id' => $walk->id,
        'started_on' => $date, 'started_at' => $stamp, 'last_activity_at' => $stamp, 'created_at' => $stamp, 'updated_at' => $stamp,
    ]);
    $order = checkQuestionFor($world['version'], 'order', $position, $first);
    $response = responseFor(runQuestionFor($run, $order, 1, 1, ['created_at' => $stamp]), ['answered_on' => $date, 'occurred_at' => $stamp]);
    DB::table('learning_confusions')->insert([
        'id' => newUlid(), 'learning_run_id' => $run->id, 'student_user_id' => $run->student_user_id, 'content_version_id' => $run->content_version_id,
        'trigger_kind' => 'check_round', 'from_variant' => 'primary', 'to_variant' => 'primary', 'occurred_at' => $stamp,
    ]);
    $rows = [];

    foreach ($evidence as [$conceptId, $passed, $round]) {
        $rows[] = evidenceFor($run, $conceptId, [
            'round_number' => $round, 'passed' => $passed, 'correct_count' => $passed ? 1 : 0, 'local_date' => $date, 'occurred_at' => $stamp,
        ]);
    }

    DB::table('learning_remediation_steps')->insert([
        'id' => newUlid(), 'learning_remediation_id' => $walk->id, 'student_user_id' => $walk->student_user_id, 'subject_id' => $walk->subject_id,
        'curriculum_version_id' => $walk->curriculum_version_id, 'seq' => 1, 'learning_concept_id' => $first->id, 'depth' => 1, 'outcome' => 'learn_passed',
        'learning_run_id' => $run->id, 'occurred_at' => $stamp,
    ]);
    starFor($run, 'correct_answer', $response->question_lineage_id, [
        'learning_response_id' => $response->id, 'response_correct' => true, 'response_evidence' => true, 'response_lineage_id' => $response->question_lineage_id,
        'local_date' => $date, 'occurred_at' => $stamp,
    ]);

    if (in_array('foundation_fixed', $stars, true)) {
        starFor($run, 'foundation_fixed', $walk->root_learning_concept_id, ['learning_remediation_id' => $walk->id, 'local_date' => $date, 'occurred_at' => $stamp]);
    }

    if (in_array('concept_mastered', $stars, true)) {
        starFor($run, 'concept_mastered', $rows[0]->learning_concept_id, [
            'learning_concept_evidence_id' => $rows[0]->id, 'learning_concept_id' => $rows[0]->learning_concept_id, 'evidence_passed' => true,
            'local_date' => $date, 'occurred_at' => $stamp,
        ]);
    }

    badgeFor($run, $badge, ['local_date' => $date, 'occurred_at' => $stamp]);

    if ($kit !== null) {
        $choice = responseFor(runQuestionFor($run, $kit['choice'], 1, 2, ['created_at' => $stamp]), ['option_id' => $kit['right']->id, 'answered_on' => $date, 'occurred_at' => $stamp]);
        p5ObservationFor($choice, $kit['link'], ['local_date' => $date, 'occurred_at' => $stamp]);
        p5AnswerFor(p5AttemptFor($kit['inApp'], $world['enrollment']), $kit['inAppItem']);
        p5MarkFor(p5SheetFor($kit['world'], $kit['paper'], $world['enrollment']), $kit['paperItem']);
    }

    return $run->id;
}

/**
 * Writes the child's evidence states and mastery rows exactly as the
 * Actions would have: the fold of all the child's evidence (D-162).
 */
function rtSettle(string $studentId): void
{
    $evidence = rtEvidence($studentId);
    $running = [];

    foreach ($evidence as $row) {
        $prior = $running[$row['learning_concept_id']] ?? null;
        $next = MasteryMachine::apply($prior, (bool) $row['passed'], substr((string) $row['local_date'], 0, 10));
        $running[$row['learning_concept_id']] = $next;
        DB::table('learning_concept_evidence')->where('id', $row['id'])->update(['from_state' => $prior['state'] ?? null, 'to_state' => $next['state']]);
    }

    DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->delete();

    foreach (MasteryMachine::fold($evidence) as $conceptId => $projection) {
        DB::table('learning_concept_mastery')->insert([
            'student_user_id' => $studentId, 'learning_concept_id' => $conceptId,
            'subject_id' => DB::table('learning_concepts')->where('id', $conceptId)->value('subject_id'),
            ...$projection, 'created_at' => $projection['last_evidence_at'], 'updated_at' => $projection['last_evidence_at'],
        ]);
    }
}

/**
 * The child's evidence rows in fold order.
 *
 * @return list<array<string, mixed>>
 */
function rtEvidence(string $studentId): array
{
    $rows = DB::table('learning_concept_evidence')->where('student_user_id', $studentId)->get()->map(fn (object $row): array => (array) $row)->all();
    usort($rows, fn (array $a, array $b): int => [str_pad((string) $a['occurred_at'], 26, '0'), $a['id']] <=> [str_pad((string) $b['occurred_at'], 26, '0'), $b['id']]);

    return $rows;
}

/**
 * The stored projection equals the fold of the remaining evidence, and
 * every remaining evidence row's recorded states equal that fold's steps.
 */
function rtAssertConsistent(string $studentId): void
{
    $evidence = rtEvidence($studentId);
    $running = [];

    foreach ($evidence as $row) {
        $prior = $running[$row['learning_concept_id']] ?? null;
        $next = MasteryMachine::apply($prior, (bool) $row['passed'], substr((string) $row['local_date'], 0, 10));
        $running[$row['learning_concept_id']] = $next;
        expect($row['from_state'])->toBe($prior['state'] ?? null)->and($row['to_state'])->toBe($next['state']);
    }

    $stored = DB::table('learning_concept_mastery')->where('student_user_id', $studentId)->get()->keyBy('learning_concept_id');
    $fold = MasteryMachine::fold($evidence);

    expect($stored->keys()->sort()->values()->all())->toBe(collect(array_keys($fold))->sort()->values()->all());

    foreach ($fold as $conceptId => $projection) {
        $row = $stored[$conceptId];
        expect($row->state)->toBe($projection['state'])
            ->and((int) $row->consecutive_failed)->toBe($projection['consecutive_failed'])
            ->and((int) $row->rounds_passed)->toBe($projection['rounds_passed'])
            ->and((int) $row->rounds_failed)->toBe($projection['rounds_failed'])
            ->and($row->provisional_on)->toBe($projection['provisional_on'])
            ->and($row->mastered_on)->toBe($projection['mastered_on'])
            ->and($row->review_due_on)->toBe($projection['review_due_on'])
            ->and($row->last_evidence_id)->toBe($projection['last_evidence_id']);
    }
}

/**
 * Rows per child table of one student (all institutes).
 *
 * @return array<string, int>
 */
function rtCounts(string $studentId): array
{
    return collect(RT_CHILD_TABLES)->mapWithKeys(fn (string $table): array => [$table => $table === 'assessment_paper_marks'
        ? DB::table('assessment_paper_marks as k')->join('assessment_paper_sheets as s', 's.id', '=', 'k.assessment_paper_sheet_id')->where('s.student_user_id', $studentId)->count()
        : DB::table($table)->where('student_user_id', $studentId)->count()])->all();
}

/**
 * Every row of the given tables, for before/after equality.
 *
 * @param  list<string>  $tables
 * @return array<string, string>
 */
function rtSnapshot(array $tables): array
{
    return collect($tables)->mapWithKeys(fn (string $table): array => [$table => md5(json_encode(DB::table($table)->get()->map(fn (object $row): array => (array) $row)->sortBy(fn (array $row): string => json_encode($row))->values()->all()))])->all();
}

/**
 * Ends the child's live enrolment at the world's institute $daysAgo days ago.
 *
 * @param  array<string, mixed>  $world
 */
function rtLeave(array $world, int $daysAgo, string $status = 'withdrawn'): void
{
    DB::table('student_enrollments')->where('id', $world['enrollment']->id)->update(['status' => $status, 'ended_at' => now()->subDays($daysAgo)]);
}

/**
 * The same child enrolled (active) at a second institute, with the same
 * curriculum and lesson; the child's other enrolments must have ended.
 *
 * @param  array<string, mixed>  $world
 * @return array<string, mixed>
 */
function rtSecondInstitute(array $world, User $student): array
{
    [$institute, $admin] = readyInstitute('01822222222', '022222');
    $membership = memberOf($student, $institute, RoleKey::Student);
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    $classSubject = classSubjectFor($class, $admin, 'mathematics');
    $enrollment = enrollmentFor($section, $membership, $admin, ['status' => EnrollmentStatus::Active]);

    return [...$world, 'institute' => $institute, 'admin' => $admin, 'student' => $student, 'session' => $session, 'class' => $class,
        'section' => $section, 'classSubject' => $classSubject, 'enrollment' => $enrollment];
}

function rtErase(array $options = []): int
{
    return Artisan::call('vth:learning:erase-departed', $options);
}

/**
 * @return list<AuditLog>
 */
function rtAudits(): array
{
    return AuditLog::query()->where('event', 'learning.history_erased')->orderBy('occurred_at')->orderBy('id')->get()->all();
}

beforeEach(function () {
    // The approval gate is off by default; these tests exercise an approved erasure.
    // The gate itself is proven by 'erases nothing until the owner enables erasure'.
    config(['vth.retention.erasure_enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-10-05 06:00:00', 'UTC'));
    $this->world = learningWorld();
    $this->first = $this->world['outline']['concepts']['first'];
    $this->second = $this->world['outline']['concepts']['second'];
    $this->kit = rtKit($this->world);
    $this->long = CarbonImmutable::now()->subDays(500);
});

it('keeps a child who left 364 days ago and erases a child who left 366 days ago', function () {
    $stays = $this->world;
    $goes = [...$this->world, 'student' => $student = studentMemberOf($this->world['institute'], 'rtgoes')];
    $goes['enrollment'] = enrollmentFor($this->world['section'], membershipOf($student, $this->world['institute']), $this->world['admin'], ['status' => EnrollmentStatus::Active]);
    learnerFor($student);

    foreach ([$stays, $goes] as $index => $world) {
        rtHistory($world, $this->kit, $this->long, [[$this->first->id, true, 1], [$this->second->id, false, 1]], 'first_lesson', $index + 1, ['foundation_fixed']);
        rtSettle($world['student']->id);
    }

    rtLeave($stays, 364);
    rtLeave($goes, 366);
    $kept = rtCounts($stays['student']->id);
    $untouched = rtSnapshot(RT_KEPT_TABLES);
    config(['vth.retention.erasure_batch_size' => 1]); // every loop runs more than once

    expect(rtErase())->toBe(0);

    expect(rtCounts($stays['student']->id))->toBe($kept)
        ->and(collect($kept)->every(fn (int $count): bool => $count > 0))->toBeTrue()
        ->and(rtCounts($goes['student']->id))->each->toBe(0)
        ->and(rtSnapshot(RT_KEPT_TABLES))->toBe($untouched)
        ->and(rtAudits())->toHaveCount(1)
        ->and(rtAudits()[0]->subject_id)->toBe($goes['student']->id);
});

it('defines leaving as the later of the last enrolment end and the membership end', function (int $endedDaysAgo, ?string $membership, ?int $membershipDaysAgo, bool $erased) {
    $world = $this->world;
    rtHistory($world, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1);
    rtSettle($world['student']->id);
    rtLeave($world, $endedDaysAgo);

    if ($membership !== null) {
        DB::table('institute_memberships')->where('institute_id', $world['institute']->id)->where('user_id', $world['student']->id)->update([
            'status' => $membership, $membership === 'revoked' ? 'revoked_at' : 'suspended_at' => now()->subDays((int) $membershipDaysAgo),
        ]);
    }

    rtErase();

    expect(DB::table('learning_runs')->where('student_user_id', $world['student']->id)->exists())->toBe(! $erased)
        ->and(rtAudits())->toHaveCount($erased ? 1 : 0);
})->with([
    'enrolment ended 400 days ago, membership still active' => [400, null, null, true],
    'enrolment ended 400 days ago, membership revoked 380 days ago' => [400, 'revoked', 380, true],
    'enrolment ended 400 days ago, membership revoked 100 days ago' => [400, 'revoked', 100, false],
    'enrolment ended 400 days ago, membership suspended 10 days ago' => [400, 'suspended', 10, true],
    'enrolment ended 100 days ago, membership revoked 400 days ago' => [100, 'revoked', 400, false],
]);

it('never erases a child who re-enrolled, or whose next enrolment is only planned', function (EnrollmentStatus $status) {
    $world = $this->world;
    rtHistory($world, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1);
    rtSettle($world['student']->id);
    rtLeave($world, 400);
    enrollmentFor($world['section'], membershipOf($world['student'], $world['institute']), $world['admin'], ['status' => $status]);
    $before = rtCounts($world['student']->id);

    expect(rtErase())->toBe(0)
        ->and(rtCounts($world['student']->id))->toBe($before)
        ->and(rtAudits())->toBe([]);
})->with([
    'active' => EnrollmentStatus::Active,
    'planned' => EnrollmentStatus::Planned,
]);

it('erases only the departed institute of a child at two institutes and keeps mastery consistent with the remaining evidence', function () {
    $a = $this->world;
    $student = $a['student'];
    rtHistory($a, $this->kit, $this->long, [[$this->first->id, true, 1], [$this->second->id, false, 1]], 'first_lesson', 1, ['foundation_fixed']);
    rtLeave($a, 366);
    $b = rtSecondInstitute($a, $student);
    $later = CarbonImmutable::now()->subDays(10);
    $bRun = rtHistory($b, null, $later, [[$this->first->id, true, 1]], 'lessons_5', 2, ['concept_mastered']);
    rtSettle($student->id);

    $mastered = DB::table('learning_concept_mastery')->where('student_user_id', $student->id)->where('learning_concept_id', $this->first->id)->first();
    expect($mastered->state)->toBe('mastered')->and((int) $mastered->rounds_passed)->toBe(2)
        ->and(DB::table('learning_concept_mastery')->where('student_user_id', $student->id)->count())->toBe(2);

    $bRows = fn (): array => [
        'runs' => DB::table('learning_runs')->where('institute_id', $b['institute']->id)->pluck('id')->all(),
        'evidence' => DB::table('learning_concept_evidence')->where('learning_run_id', $bRun)->pluck('id')->all(),
        'responses' => DB::table('learning_responses')->where('learning_run_id', $bRun)->pluck('id')->all(),
        'stars' => DB::table('learning_star_events')->where('learning_run_id', $bRun)->pluck('reason')->sort()->values()->all(),
        'badges' => DB::table('learning_badge_awards')->where('learning_run_id', $bRun)->pluck('badge_key')->all(),
        'walks' => DB::table('learning_remediations')->where('institute_id', $b['institute']->id)->pluck('id')->all(),
    ];
    $before = $bRows();

    expect(rtErase())->toBe(0);

    // The departed institute's rows are gone; the other institute's are intact.
    foreach (['learning_runs', 'learning_remediations', 'assessment_attempts', 'assessment_paper_sheets', 'learning_misconception_observations'] as $table) {
        expect(DB::table($table)->where('institute_id', $a['institute']->id)->where('student_user_id', $student->id)->count())->toBe(0, $table);
    }

    expect($bRows())->toBe($before)
        ->and($before['stars'])->toBe(['concept_mastered', 'correct_answer'])
        ->and(DB::table('learning_profiles')->where('student_user_id', $student->id)->exists())->toBeTrue();

    // Mastery: the first concept is provisional again from the remaining (later) pass alone; the second, with no remaining evidence, is not started.
    $first = DB::table('learning_concept_mastery')->where('student_user_id', $student->id)->where('learning_concept_id', $this->first->id)->first();
    expect($first->state)->toBe('provisional')
        ->and((int) $first->rounds_passed)->toBe(1)
        ->and($first->provisional_on)->toBe($later->setTimezone('Asia/Dhaka')->toDateString())
        ->and($first->last_evidence_id)->toBe($before['evidence'][0])
        ->and(DB::table('learning_concept_mastery')->where('student_user_id', $student->id)->where('learning_concept_id', $this->second->id)->exists())->toBeFalse()
        ->and(DB::table('learning_concept_evidence')->where('id', $before['evidence'][0])->first(['from_state', 'to_state']))
        ->toEqual((object) ['from_state' => null, 'to_state' => 'provisional']);
    rtAssertConsistent($student->id);

    $audit = rtAudits()[0];
    expect($audit->institute_id)->toBe($a['institute']->id)
        ->and($audit->properties['mastery_counts'])->toEqualCanonicalizing(['recomputed' => 1, 'removed' => 1, 'evidence_restated' => 1])
        ->and($audit->properties['profile_removed'])->toBeFalse()
        ->and($audit->properties['erasure_outcome'])->toBe('complete');
});

it('erases every learner row and the profile of a child who left every institute, and nothing else', function () {
    $a = $this->world;
    $student = $a['student'];
    $guardian = guardianUser();
    guardianLinkFor($guardian, $student, $a['institute']);
    rtHistory($a, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1, ['foundation_fixed']);
    rtLeave($a, 700);
    $b = rtSecondInstitute($a, $student);
    rtHistory($b, null, CarbonImmutable::now()->subDays(400), [[$this->first->id, true, 1], [$this->second->id, true, 1]], 'lessons_5', 2, ['concept_mastered']);
    rtSettle($student->id);
    rtLeave($b, 366, 'transferred_out');
    $untouched = rtSnapshot(RT_KEPT_TABLES);

    expect(rtErase())->toBe(0)
        ->and(rtCounts($student->id))->each->toBe(0)
        ->and(rtSnapshot(RT_KEPT_TABLES))->toBe($untouched)
        ->and(DB::table('users')->where('id', $student->id)->exists())->toBeTrue()
        ->and(collect(rtAudits())->pluck('institute_id')->sort()->values()->all())->toBe(collect([$a['institute']->id, $b['institute']->id])->sort()->values()->all())
        ->and(collect(rtAudits())->filter(fn (AuditLog $log): bool => $log->properties['profile_removed'] === true))->toHaveCount(1);
});

it('is idempotent: a second run changes and audits nothing', function () {
    $a = $this->world;
    rtHistory($a, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1, ['foundation_fixed']);
    rtLeave($a, 366);
    $b = rtSecondInstitute($a, $a['student']);
    rtHistory($b, null, CarbonImmutable::now()->subDays(10), [[$this->first->id, false, 1]], 'lessons_5', 2);
    rtSettle($a['student']->id);

    expect(rtErase())->toBe(0);
    $after = rtSnapshot([...RT_CHILD_TABLES, ...RT_KEPT_TABLES, 'audit_logs']);

    expect(rtErase())->toBe(0)
        ->and(rtSnapshot([...RT_CHILD_TABLES, ...RT_KEPT_TABLES, 'audit_logs']))->toBe($after)
        ->and(rtAudits())->toHaveCount(1)
        ->and(Artisan::output())->toContain('Processed 0 departed');
});

it('deletes children-first: no row is left pointing at an erased parent', function () {
    expect(EraseInstituteHistory::LEARNER_ORDER)->toBe(array_slice(RT_CHILD_TABLES, 0, 13))
        ->and(EraseInstituteHistory::PAPER_ORDER)->toBe(['assessment_paper_marks', 'assessment_paper_sheets']);

    $a = $this->world;
    rtHistory($a, $this->kit, $this->long, [[$this->first->id, true, 1], [$this->first->id, false, 2]], 'first_lesson', 1, ['foundation_fixed']);
    rtLeave($a, 366);
    $b = rtSecondInstitute($a, $a['student']);
    rtHistory($b, null, CarbonImmutable::now()->subDays(10), [[$this->first->id, true, 1]], 'lessons_5', 2, ['concept_mastered']);
    rtSettle($a['student']->id);
    config(['vth.retention.erasure_batch_size' => 1]);

    expect(rtErase())->toBe(0)
        ->and(rtAudits()[0]->properties['erasure_outcome'])->toBe('complete');

    $orphans = [
        ['learning_misconception_observations', 'learning_run_id', 'learning_runs'],
        ['learning_badge_awards', 'learning_run_id', 'learning_runs'],
        ['learning_star_events', 'learning_run_id', 'learning_runs'],
        ['learning_star_events', 'learning_concept_evidence_id', 'learning_concept_evidence'],
        ['learning_remediation_steps', 'learning_remediation_id', 'learning_remediations'],
        ['learning_concept_mastery', 'last_evidence_id', 'learning_concept_evidence'],
        ['learning_concept_evidence', 'learning_run_id', 'learning_runs'],
        ['learning_confusions', 'learning_run_id', 'learning_runs'],
        ['learning_responses', 'learning_run_question_id', 'learning_run_questions'],
        ['learning_run_questions', 'learning_run_id', 'learning_runs'],
        ['learning_runs', 'learning_remediation_id', 'learning_remediations'],
        ['assessment_answers', 'assessment_attempt_id', 'assessment_attempts'],
        ['assessment_paper_marks', 'assessment_paper_sheet_id', 'assessment_paper_sheets'],
    ];

    foreach ($orphans as [$child, $column, $parent]) {
        $count = DB::table("{$child} as c")->leftJoin("{$parent} as p", 'p.id', '=', "c.{$column}")->whereNotNull("c.{$column}")->whereNull('p.id')->count();
        expect($count)->toBe(0, "{$child}.{$column}");
    }

    foreach (['learning_runs', 'learning_remediations', 'learning_concept_evidence', 'learning_star_events', 'learning_badge_awards'] as $table) {
        expect(DB::table($table)->where('student_user_id', $a['student']->id)->count())->toBeGreaterThan(0, $table);
    }

    rtAssertConsistent($a['student']->id);
});

it('audits each erasure with counts only', function () {
    $a = $this->world;
    $run = rtHistory($a, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1, ['foundation_fixed']);
    rtSettle($a['student']->id);
    rtLeave($a, 366);

    rtErase();

    $logs = rtAudits();
    expect($logs)->toHaveCount(1);
    $log = $logs[0];
    expect($log->actor_type)->toBe('system')
        ->and($log->actor_user_id)->toBeNull()
        ->and($log->subject_type)->toBe('user')
        ->and($log->subject_id)->toBe($a['student']->id)
        ->and($log->institute_id)->toBe($a['institute']->id)
        ->and($log->ip_address)->toBeNull()
        ->and($log->user_agent)->toBeNull()
        ->and(collect($log->properties)->keys()->sort()->values()->all())->toBe(['erased_counts', 'erasure_outcome', 'mastery_counts', 'profile_removed'])
        ->and(array_diff(array_keys($log->properties), AuditRecorder::ALLOWED_PROPERTIES))->toBe([])
        ->and(collect($log->properties['erased_counts'])->keys()->sort()->values()->all())
        ->toBe(collect([...EraseInstituteHistory::LEARNER_ORDER, ...EraseInstituteHistory::PAPER_ORDER])->sort()->values()->all())
        ->and($log->properties['erased_counts'])->each->toBeInt()
        ->and($log->properties['erased_counts']['learning_runs'])->toBe(1)
        ->and($log->properties['erased_counts']['learning_star_events'])->toBe(2)
        ->and($log->properties['erased_counts']['assessment_paper_marks'])->toBe(1)
        ->and($log->properties['erasure_outcome'])->toBe('complete')
        ->and($log->properties['profile_removed'])->toBeTrue();

    // No identifier, date or value of the child's learning is in the row's properties.
    $json = json_encode($log->properties);
    foreach ([$run, $this->first->id, $a['enrollment']->id, $a['student']->id, $this->long->toDateString()] as $value) {
        expect($json)->not->toContain($value);
    }
});

it('counts what is due on a dry run and writes nothing', function () {
    $a = $this->world;
    rtHistory($a, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1);
    rtSettle($a['student']->id);
    rtLeave($a, 366);
    $before = rtSnapshot([...RT_CHILD_TABLES, 'audit_logs']);

    expect(rtErase(['--dry-run' => true]))->toBe(0)
        ->and(rtSnapshot([...RT_CHILD_TABLES, 'audit_logs']))->toBe($before)
        ->and(Artisan::output())->toContain('Dry run: 1 departed')
        ->and(Artisan::output())->not->toContain($a['student']->id);
});

it('stops without erasing when the child re-enrols after the erasure was decided', function () {
    $a = $this->world;
    rtHistory($a, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1);
    rtSettle($a['student']->id);
    rtLeave($a, 366);
    $due = app(LearnerDeparture::class)->due(now());
    expect($due)->toHaveCount(1);

    enrollmentFor($a['section'], membershipOf($a['student'], $a['institute']), $a['admin'], ['status' => EnrollmentStatus::Active]);
    $before = rtCounts($a['student']->id);
    $result = app(EraseInstituteHistory::class)->handle($due[0], LearnerDeparture::cutoff(now()));

    expect($result->outcome)->toBe(ErasureResult::INTERRUPTED)
        ->and($result->total())->toBe(0)
        ->and(rtCounts($a['student']->id))->toBe($before)
        ->and(rtAudits()[0]->properties['erasure_outcome'])->toBe('interrupted');
});

it('erases nothing until the owner enables erasure, while the dry run still counts', function () {
    $world = $this->world;
    rtHistory($world, $this->kit, $this->long, [[$this->first->id, true, 1]], 'first_lesson', 1);
    rtSettle($world['student']->id);
    rtLeave($world, 400);
    $before = rtCounts($world['student']->id);
    config(['vth.retention.erasure_enabled' => false]);

    expect(rtErase())->toBe(0)
        ->and(Artisan::output())->toContain('disabled until the owner approves')
        ->and(rtCounts($world['student']->id))->toBe($before)
        ->and(rtAudits())->toBe([]);

    expect(rtErase(['--dry-run' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('Dry run: 1 departed child-institute pairs are due')
        ->and(rtCounts($world['student']->id))->toBe($before)
        ->and(rtAudits())->toBe([]);

    config(['vth.retention.erasure_enabled' => true]);

    expect(rtErase())->toBe(0)
        ->and(DB::table('learning_runs')->where('student_user_id', $world['student']->id)->exists())->toBeFalse()
        ->and(rtAudits())->toHaveCount(1);
});

it('keeps erasure disabled by default', function () {
    $config = require base_path('config/vth.php');

    expect($config['retention']['erasure_enabled'])->toBeFalse();
})->skip(fn () => getenv('VTH_LEARNER_ERASURE_ENABLED') !== false, 'VTH_LEARNER_ERASURE_ENABLED is set in this environment');

it('schedules the erasure daily without overlapping', function () {
    Artisan::call('schedule:list');
    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'vth:learning:erase-departed'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and(config('vth.retention.learner_history_months'))->toBe(12);
});
