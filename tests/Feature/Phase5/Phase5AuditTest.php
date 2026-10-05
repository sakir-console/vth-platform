<?php

/*
| Audit of staff access to child-level data and of the assessment lifecycle
| (Phase 5, spec §4.6, D-217): the exact rows (event, subject, actor,
| institute, allow-listed properties) of T1, T2, T12–T15 and T6, T8–T11,
| `enrollment_ids` equal to the children of the response in roll order (T1,
| T12, T13), one row per request, none on a replay or a refusal, none on
| T3, T4, T5, T7, T16, O1, O2, C1, learner or guardian requests; and
| fail-closed: when the audit insert throws, T1, T2 and T12–T14 answer 500
| without child data and T15 answers 500 with the sheet unchanged.
|
| AuditRecorder is a final class, so the "double that throws" is a model
| listener that makes its insert of an AuditLog throw: the exception leaves
| AuditRecorder::record() exactly as a failing insert would.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld();
    // Roll numbers '10', '9' and none: the roll order is the second child, the first, then the third.
    foreach (['10', '9', null] as $index => $roll) {
        DB::table('student_enrollments')->where('id', $this->w['enrollments'][$index]->id)->update(['roll_number' => $roll]);
    }
    $this->rollOrder = [$this->w['enrollments'][1]->id, $this->w['enrollments'][0]->id, $this->w['enrollments'][2]->id];
    $this->paper = p5aPublished($this->w, ['delivery' => 'paper'], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3]]);
    $this->get = fn (string $suffix): TestResponse => p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, $suffix));
    $this->marks = fn (): array => array_map(fn ($item): array => ['item_id' => $item->id, 'no_answer' => true], p5aItems($this->paper));
});

if (! function_exists('p5auRows')) {
    /**
     * The audit rows of an event, oldest first, as comparable arrays.
     *
     * @return list<array<string, mixed>>
     */
    function p5auRows(string $event): array
    {
        return DB::table('audit_logs')->where('event', $event)->orderBy('occurred_at')->orderBy('id')->get()
            ->map(fn (object $row): array => [
                'actor_type' => $row->actor_type,
                'actor_user_id' => $row->actor_user_id,
                'subject_type' => $row->subject_type,
                'subject_id' => $row->subject_id,
                'institute_id' => $row->institute_id,
                'properties' => json_decode((string) $row->properties, true),
            ])->all();
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    function p5auRow(array $w, string $subjectType, string $subjectId, array $properties): array
    {
        return [
            'actor_type' => 'user', 'actor_user_id' => $w['instructor']->id, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'institute_id' => $w['institute']->id, 'properties' => $properties,
        ];
    }

    /**
     * Makes every audit insert throw, as a failing AuditRecorder would.
     */
    function p5auFailAudit(): void
    {
        Event::listen('eloquent.creating: '.AuditLog::class, function (): void {
            throw new RuntimeException('The audit store is unavailable.');
        });
    }

    /**
     * @param  array<string, mixed>  $w
     */
    function p5auNoChildData(TestResponse $response, array $w): void
    {
        $body = (string) $response->getContent();

        foreach ($w['enrollments'] as $index => $enrollment) {
            expect($body)->not->toContain($enrollment->id)
                ->and($body)->not->toContain($w['students'][$index]->id)
                ->and($body)->not->toContain($w['students'][$index]->display_name)
                ->and($body)->not->toContain(trim((string) json_encode($w['students'][$index]->display_name), '"'));
        }

        expect($body)->not->toContain('sp5kid')->and($body)->not->toContain('"data"');
    }
}

it('audits the class insights and the child page once per view, with the roster in roll order', function () {
    $w = $this->w;
    $students = ($this->get)('/insights')->assertOk()->json('data.students');
    $named = array_column(array_column($students, 'student'), 'enrollment_id');

    expect($named)->toBe($this->rollOrder)
        ->and(p5auRows('class_insights.viewed'))->toEqual([p5auRow($w, 'instructor_assignment', $w['assignment']->id, [
            'assignment_id' => $w['assignment']->id, 'class_section_id' => $w['section']->id, 'class_subject_id' => $w['classSubject']->id,
            'student_count' => 3, 'misconception_count' => 0, 'enrollment_ids' => $named,
        ])]);

    ($this->get)('/insights/students/'.$w['enrollments'][2]->id)->assertOk();
    expect(p5auRows('class_insights.student_viewed'))->toEqual([p5auRow($w, 'user', $w['students'][2]->id, [
        'assignment_id' => $w['assignment']->id, 'class_subject_id' => $w['classSubject']->id,
        'enrollment_id' => $w['enrollments'][2]->id, 'student_user_id' => $w['students'][2]->id,
    ])]);

    // Refusals write nothing.
    ($this->get)('/insights?sort=name')->assertStatus(422);
    ($this->get)('/insights/students/'.newUlid())->assertNotFound();
    p5aAsInstructor($this, $w)->getJson(institutePath($w['institute'], '/my-classes/'.newUlid().'/insights'))->assertNotFound();
    expect(p5auRows('class_insights.viewed'))->toHaveCount(1)->and(p5auRows('class_insights.student_viewed'))->toHaveCount(1);
});

it('audits every lifecycle transition once, never a replay or a refusal', function () {
    $w = $this->w;
    $key = learningKey();
    $created = p5aCreate($this, $w, ['create_key' => $key])->assertCreated()->json('data');
    p5aCreate($this, $w, ['create_key' => $key])->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    $id = $created['id'];
    $base = ['assessment_id' => $id, 'assignment_id' => $w['assignment']->id, 'delivery' => 'in_app'];

    expect(p5auRows('assessment.created'))->toEqual([p5auRow($w, 'assessment', $id, [...$base, 'to_status' => 'draft', 'version' => 1])]);

    $saved = p5aSave($this, $w, $id, 1)->assertOk()->json('data');
    p5aSave($this, $w, $id, 1)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    expect(p5auRows('assessment.updated'))->toEqual([p5auRow($w, 'assessment', $id, [...$base, 'item_count' => 3, 'version' => $saved['version']])]);

    $published = p5aTransition($this, $w, $id, 'publish', $saved['version'])->assertOk()->json('data');
    p5aTransition($this, $w, $id, 'publish', $published['version'])->assertStatus(409);
    expect(p5auRows('assessment.published'))->toEqual([p5auRow($w, 'assessment', $id, [
        ...$base, 'item_count' => 3, 'from_status' => 'draft', 'to_status' => 'published', 'version' => $published['version'],
    ])]);

    $closed = p5aTransition($this, $w, $id, 'close', $published['version'])->assertOk()->json('data');
    expect(p5auRows('assessment.closed'))->toEqual([p5auRow($w, 'assessment', $id, [
        ...$base, 'item_count' => 3, 'from_status' => 'published', 'to_status' => 'closed', 'version' => $closed['version'],
    ])]);

    $draft = p5aCreate($this, $w, ['delivery' => 'paper'])->assertCreated()->json('data');
    $cancelled = p5aTransition($this, $w, $draft['id'], 'cancel', $draft['version'])->assertOk()->json('data');
    expect(p5auRows('assessment.cancelled'))->toEqual([p5auRow($w, 'assessment', $draft['id'], [
        'assessment_id' => $draft['id'], 'assignment_id' => $w['assignment']->id, 'delivery' => 'paper',
        'item_count' => 0, 'from_status' => 'draft', 'to_status' => 'cancelled', 'version' => $cancelled['version'],
    ])])
        ->and(DB::table('audit_logs')->where('event', 'like', 'assessment.%')->count())->toBe(6);
});

it('audits the results, the paper roster, one sheet and every sheet save', function () {
    $w = $this->w;
    $paper = $this->paper;
    $child = $w['enrollments'][0];
    $base = ['assessment_id' => $paper->id, 'assignment_id' => $w['assignment']->id];
    $sheetPath = '/assessments/'.$paper->id.'/paper-sheets/'.$child->id;

    $first = p5aSaveSheet($this, $w, $paper->id, $child->id, ['version' => null, 'absent' => false, 'marks' => ($this->marks)()])->assertOk()->json('data');
    p5aSaveSheet($this, $w, $paper->id, $child->id, ['version' => null, 'absent' => false, 'marks' => ($this->marks)()])->assertStatus(409);
    $second = p5aSaveSheet($this, $w, $paper->id, $child->id, ['version' => $first['version'], 'absent' => true])->assertOk()->json('data');
    $sheetRow = fn (string $status, int $marks, int $from, int $to): array => p5auRow($w, 'assessment', $paper->id, [
        ...$base, 'enrollment_id' => $child->id, 'student_user_id' => $w['students'][0]->id,
        'sheet_status' => $status, 'mark_count' => $marks, 'from_version' => $from, 'to_version' => $to,
    ]);

    expect(p5auRows('assessment_paper_sheet.saved'))->toEqual([$sheetRow('entered', 3, 0, 1), $sheetRow('absent', 0, 1, 2)])
        ->and($second['version'])->toBe(2);

    $roster = ($this->get)('/assessments/'.$paper->id.'/paper-sheets')->assertOk()->json('data.children');
    $rosterIds = array_column(array_column($roster, 'student'), 'enrollment_id');
    expect($rosterIds)->toBe($this->rollOrder)
        ->and(p5auRows('assessment_paper_sheets.viewed'))->toEqual([p5auRow($w, 'assessment', $paper->id, [...$base, 'student_count' => 3, 'enrollment_ids' => $rosterIds])]);

    ($this->get)($sheetPath)->assertOk();
    expect(p5auRows('assessment_paper_sheet.viewed'))->toEqual([p5auRow($w, 'assessment', $paper->id, [
        ...$base, 'enrollment_id' => $child->id, 'student_user_id' => $w['students'][0]->id,
    ])]);

    $children = ($this->get)('/assessments/'.$paper->id.'/results')->assertOk()->json('data.children');
    $resultIds = array_column(array_column($children, 'student'), 'enrollment_id');
    expect($resultIds)->toBe($this->rollOrder)
        ->and(p5auRows('assessment_results.viewed'))->toEqual([p5auRow($w, 'assessment', $paper->id, [...$base, 'student_count' => 3, 'enrollment_ids' => $resultIds])]);

    // Refusals: an unknown child, an in-app check's paper sheets, a draft's results.
    $inApp = p5aPublished($w);
    $draft = p5AssessmentFor($w);
    ($this->get)('/assessments/'.$paper->id.'/paper-sheets/'.newUlid())->assertNotFound();
    ($this->get)('/assessments/'.$inApp->id.'/paper-sheets')->assertNotFound();
    ($this->get)('/assessments/'.$draft->id.'/results')->assertStatus(409);
    expect(p5auRows('assessment_paper_sheet.viewed'))->toHaveCount(1)
        ->and(p5auRows('assessment_paper_sheets.viewed'))->toHaveCount(1)
        ->and(p5auRows('assessment_results.viewed'))->toHaveCount(1)
        ->and(p5auRows('assessment_paper_sheet.saved'))->toHaveCount(2);
});

it('audits no bank, print, practice sheet, list, aggregate, Studio, learner or guardian request', function () {
    $w = $this->w;
    p5PracticeVersionFor($w, $w['catalogue']['m1']);
    $inApp = p5aPublished($w);
    $guardian = guardianUser('01955555556');
    guardianLinkFor($guardian, $w['student'], $w['institute']);
    $before = DB::table('audit_logs')->count();

    ($this->get)('/misconceptions/'.$w['catalogue']['m1']->learning_misconception_id.'/practice-sheet')->assertOk();
    ($this->get)('/question-bank')->assertOk();
    ($this->get)('/assessments')->assertOk();
    ($this->get)('/assessments/'.$inApp->id)->assertOk();
    ($this->get)('/assessments/'.$inApp->id.'/print?copy=key')->assertOk();
    actAs($this, $w['admin']->refresh())->getJson(institutePath($w['institute'], '/oversight/learning'))->assertOk();
    actAs($this, $w['admin']->refresh())->getJson(institutePath($w['institute'], '/oversight/assessments'))->assertOk();
    actAs($this, $w['author']->refresh())->getJson('/api/v1/admin/misconceptions?curriculum_id='.$w['curriculum']->id)->assertOk();

    p5aAsStudent($this, $w)->getJson(p5aStudentPath($w))->assertOk();
    $started = p5aStart($this, $w, $inApp->id)->assertCreated()->json('data');
    p5aAnswer($this, $w, $inApp->id, $started['questions'][0]['item_id'], ['option_key' => 1])->assertOk();
    p5aSubmit($this, $w, $inApp->id)->assertOk();
    p5aAsStudent($this, $w)->getJson(p5aStudentPath($w, '/'.$inApp->id))->assertOk();
    actAs($this, $guardian->refresh())->getJson('/api/v1/guardian/children/'.$w['student']->id.'/weekly-summary')->assertOk();

    expect(DB::table('audit_logs')->count())->toBe($before);
});

it('answers 500 without child data when the audit of a read fails', function () {
    $w = $this->w;
    $paper = $this->paper;
    p5SheetFor($w, $paper, $w['enrollments'][0], ['status' => 'absent']);
    $before = DB::table('audit_logs')->count();
    p5auFailAudit();

    foreach ([
        '/insights',
        '/insights/students/'.$w['enrollments'][0]->id,
        '/assessments/'.$paper->id.'/results',
        '/assessments/'.$paper->id.'/paper-sheets',
        '/assessments/'.$paper->id.'/paper-sheets/'.$w['enrollments'][0]->id,
    ] as $suffix) {
        p5auNoChildData(($this->get)($suffix)->assertStatus(500), $w);
    }

    expect(DB::table('audit_logs')->count())->toBe($before);
});

it('answers 500 and keeps the sheet unchanged when the audit of a save fails', function () {
    $w = $this->w;
    $child = $w['enrollments'][0];
    $sheet = p5SheetFor($w, $this->paper, $child, ['status' => 'absent']);
    $before = DB::table('audit_logs')->count();
    p5auFailAudit();

    p5auNoChildData(p5aSaveSheet($this, $w, $this->paper->id, $child->id, ['version' => 1, 'absent' => false, 'marks' => ($this->marks)()])->assertStatus(500), $w);
    p5aSaveSheet($this, $w, $this->paper->id, $w['enrollments'][1]->id, ['version' => null, 'absent' => true])->assertStatus(500);

    $row = DB::table('assessment_paper_sheets')->where('id', $sheet->id)->first();
    expect($row->status)->toBe('absent')
        ->and((int) $row->version)->toBe(1)
        ->and(DB::table('assessment_paper_marks')->count())->toBe(0)
        ->and(DB::table('assessment_paper_sheets')->count())->toBe(1)
        ->and(DB::table('audit_logs')->count())->toBe($before);
});
