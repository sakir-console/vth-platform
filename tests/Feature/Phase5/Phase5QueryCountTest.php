<?php

/*
| Query counts of the Phase 5 reads (spec §5.7, D-218, §10.1): the class
| insights (T1), the child page (T2), the bank (T4), the results (T12), the
| institute overview (O1), the guardian's weekly summary (G1) and the
| learner home and subject page with practice offers (L1, L2) run the same
| number of queries for 3 roster children (or placed contents, or learner
| rows) as for 30, counted over the whole request as LearningQueryCountTest
| does (DB::flushQueryLog() before the call: authentication, membership,
| feature and permission queries and the audit insert included). Each
| count is also pinned as a maximum recorded from the first green run
| (P5QC_MAX), so a later increase fails and needs a stated reason.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Curriculum\Models\CurriculumVersionMisconception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * The query counts of the first green run (2026-10-01, MySQL 8.4.3), kept
 * as maxima: each count is constant in the class size (and in the number of
 * placed contents and learner rows), so any increase is a new query per
 * request that must be explained here. L1 and L2 include the Phase 4 home
 * and subject reads; T1, T2 and T12 include the audit insert.
 */
const P5QC_MAX = [
    'T1' => 49,
    'T2' => 52,
    'T4' => 39,
    'T12' => 47,
    'O1' => 36,
    'G1' => 42,
    'L1' => 77,
    'L2' => 77,
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    config(['vth.analytics.reads_per_minute' => 100000, 'vth.learning.reads_per_minute' => 100000]);
});

if (! function_exists('p5qcQueries')) {
    /**
     * The number of queries of one request.
     *
     * @param  callable(): TestResponse  $request
     */
    function p5qcQueries(callable $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request()->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /**
     * Learning, check and sheet rows of one roster child (index into the
     * roster): struggling with the first concept, M1 recurring (on two
     * shared lessons questions), M2 seen, a confusion tap, all three answers
     * of the in-app check (the linked wrong option first) and an entered
     * paper sheet.
     *
     * @param  array<string, mixed>  $w
     */
    function p5qcGrowChild(array $w, int $index): void
    {
        p5aStruggling($w, $index, $w['outline']['concepts']['first']->id, '2026-10-17');
        p5aObserve($w, $index, $w['catalogue']['m1'], '2026-10-15', true, $w['lessonQuestions'][0]);
        p5aObserve($w, $index, $w['catalogue']['m1'], '2026-10-18', true, $w['lessonQuestions'][1]);
        p5aObserve($w, $index, $w['catalogue']['m2'], '2026-10-19', true, $w['lessonQuestions'][2]);
        p5aConfusion($w, $index, '2026-10-19', 2);

        $attempt = p5AttemptFor($w['inApp'], $w['enrollments'][$index]);
        [$choice, $other, $number] = p5aItems($w['inApp']);
        p5AnswerFor($attempt, $choice, ['option_id' => p5aOption($w['q'][0], 2)->id, 'is_correct' => false]);
        p5AnswerFor($attempt, $other);
        p5AnswerFor($attempt, $number, ['number_value' => 7, 'is_correct' => false]);

        $sheet = p5SheetFor($w, $w['paper'], $w['enrollments'][$index]);
        foreach (p5aItems($w['paper']) as $item) {
            p5MarkFor($sheet, $item);
        }
    }

    /**
     * Grows the roster of the world's section to $size children.
     *
     * @param  array<string, mixed>  $w
     * @return array<string, mixed>
     */
    function p5qcGrowRoster(array $w, int $size): array
    {
        for ($roll = count($w['enrollments']) + 1; $roll <= $size; $roll++) {
            $student = studentMemberOf($w['institute'], 'sp5qc'.$roll);
            $w['students'][] = $student;
            $w['enrollments'][] = enrollmentFor($w['section'], membershipOf($student, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active, 'roll_number' => (string) $roll]);
            learnerFor($student);
            p5qcGrowChild($w, $roll - 1);
        }

        return $w;
    }

    /**
     * @param  array<string, mixed>  $w
     * @return array<string, callable(): TestResponse>
     */
    function p5qcStaffRequests(TestCase $test, array $w): array
    {
        return [
            'T1' => fn (): TestResponse => p5aAsInstructor($test, $w)->getJson(p5aPath($w, '/insights')),
            'T2' => fn (): TestResponse => p5aAsInstructor($test, $w)->getJson(p5aPath($w, '/insights/students/'.$w['enrollments'][0]->id)),
            'T12' => fn (): TestResponse => p5aAsInstructor($test, $w)->getJson(p5aPath($w, '/assessments/'.$w['inApp']->id.'/results')),
            'O1' => fn (): TestResponse => actAs($test, $w['admin']->refresh())->getJson(institutePath($w['institute'], '/oversight/learning')),
        ];
    }
}

it('runs a fixed number of queries on the class insights, the child page, the results and the overview', function () {
    $w = p5aWorld(3);
    p5PracticeVersionFor($w, $w['catalogue']['m1']);
    $w['lessonQuestions'] = [p5aLessonQuestion($w, $w['catalogue']['m1']), p5aLessonQuestion($w, $w['catalogue']['m1']), p5aLessonQuestion($w, $w['catalogue']['m2'])];
    $w['inApp'] = p5aPublished($w, ['opens_on' => '2026-10-18', 'closes_on' => '2026-10-21']);
    $w['paper'] = p5aPublished($w, ['delivery' => 'paper', 'opens_on' => '2026-10-18', 'closes_on' => '2026-10-21'], [$w['q'][0], $w['q'][2], $w['q'][3]]);

    foreach (range(0, 2) as $index) {
        p5qcGrowChild($w, $index);
    }

    $requests = p5qcStaffRequests($this, $w);
    foreach ($requests as $request) {
        $request()->assertOk();
    }
    $three = array_map(fn (callable $request): int => p5qcQueries($request), $requests);

    // O1 shows a class of fewer than five children by its enrolment only (D-214), which skips its
    // subject queries: its baseline is the smallest class it reports in full.
    $w = p5qcGrowRoster($w, 5);
    $three['O1'] = p5qcQueries(p5qcStaffRequests($this, $w)['O1']);

    $w = p5qcGrowRoster($w, 30);
    $requests = p5qcStaffRequests($this, $w);
    $thirty = array_map(fn (callable $request): int => p5qcQueries($request), $requests);

    // The data really grew: every child shows up.
    $insights = $requests['T1']()->json('data');
    expect($insights['students'])->toHaveCount(30)
        ->and($insights['misconceptions'][0]['recurring_ids'])->toHaveCount(30)
        ->and($requests['T12']()->json('data.children'))->toHaveCount(30)
        ->and($requests['O1']()->json('data.classes.0.enrolled'))->toBe(30);

    expect($thirty)->toBe($three);

    foreach ($three as $route => $count) {
        expect($count)->toBeLessThanOrEqual(P5QC_MAX[$route], "{$route} runs {$count} queries");
    }
});

it('runs a fixed number of queries on the bank for 3 and 30 placed question sets', function () {
    $w = p5aWorld(3);
    $bank = fn (): TestResponse => p5aAsInstructor($this, $w)->getJson(p5aPath($w, '/question-bank?per_page=50'));
    p5QuestionSetFor($w, ['choice', 'number']);
    p5QuestionSetFor($w, ['blank', 'order']);
    $bank()->assertOk();
    $three = p5qcQueries($bank);

    foreach (range(4, 30) as $n) {
        p5QuestionSetFor($w, ['choice', 'match'], $n % 2 === 0 ? $w['outline']['concepts']['first'] : $w['outline']['concepts']['second']);
    }
    $thirty = p5qcQueries($bank);

    expect($bank()->json('meta.total'))->toBe(4 + 2 * 2 + 27 * 2)
        ->and($thirty)->toBe($three)
        ->and($three)->toBeLessThanOrEqual(P5QC_MAX['T4']);
});

it('runs a fixed number of queries on the guardian\'s weekly summary and the learner home and subject page with offers', function () {
    $w = p5aWorld(3);
    $guardian = guardianUser('01955555559');
    guardianLinkFor($guardian, $w['student'], $w['institute']);
    $catalogue = $w['catalogue'];
    $q = fn (CurriculumVersionMisconception $m): array => [p5aLessonQuestion($w, $m), p5aLessonQuestion($w, $m)];
    $questions = ['m1' => $q($catalogue['m1']), 'm2' => $q($catalogue['m2']), 'm3' => $q($catalogue['m3'])];
    $requests = [
        'G1' => fn (): TestResponse => actAs($this, $guardian->refresh())->getJson('/api/v1/guardian/children/'.$w['student']->id.'/weekly-summary'),
        'L1' => fn (): TestResponse => p5aAsStudent($this, $w)->getJson(institutePath($w['institute'], '/learning')),
        'L2' => fn (): TestResponse => p5aAsStudent($this, $w)->getJson(institutePath($w['institute'], '/learning/class-subjects/'.$w['classSubject']->id)),
    ];
    $grow = function (string $key, array $dates) use ($w, $catalogue, $questions): void {
        foreach ($dates as $n => $date) {
            p5aObserve($w, 0, $catalogue[$key], $date, true, $questions[$key][$n % 2]);
        }
        p5aStruggling($w, 0, $w['outline']['concepts']['first']->id, $dates[0]);
        p5aConfusion($w, 0, $dates[0]);
    };

    p5PracticeVersionFor($w, $catalogue['m1']);
    $grow('m1', ['2026-10-17', '2026-10-18']);
    foreach ($requests as $request) {
        $request()->assertOk();
    }
    $one = array_map(fn (callable $request): int => p5qcQueries($request), $requests);
    expect($requests['L1']()->json('data.practice_offers'))->toHaveCount(1);

    // Three recurring mistakes with material and ten times the rows.
    p5PracticeVersionFor($w, $catalogue['m2']);
    p5PracticeVersionFor($w, $catalogue['m3']);
    $grow('m2', ['2026-10-17', '2026-10-18', '2026-10-19', '2026-10-20']);
    $grow('m3', ['2026-10-18', '2026-10-19', '2026-10-20', '2026-10-17']);
    foreach (range(1, 8) as $n) {
        $grow('m1', ['2026-10-1'.($n % 3 + 7), '2026-10-19', '2026-10-20']);
    }
    $many = array_map(fn (callable $request): int => p5qcQueries($request), $requests);

    expect($requests['L1']()->json('data.practice_offers'))->toHaveCount(3)
        ->and($requests['L2']()->json('data.mistakes'))->toHaveCount(3)
        ->and($requests['G1']()->json('data.subjects.0.returning_mistakes'))->toHaveCount(2);

    expect($many)->toBe($one);

    foreach ($one as $route => $count) {
        expect($count)->toBeLessThanOrEqual(P5QC_MAX[$route], "{$route} runs {$count} queries");
    }
});
