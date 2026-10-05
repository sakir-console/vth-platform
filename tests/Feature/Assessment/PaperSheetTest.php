<?php

/*
| Paper mark entry (Phase 5, T13–T15, spec §5.6 Paper sheets, §6.1, §6.4,
| §6.6; D-209, D-210, D-217): letters by authored order, Bengali digits,
| "no answer", absent flips, every T15 validation code, version conflicts,
| closed and draft or cancelled checks, in-app checks (404), the roster and
| one sheet with their audit rows, `next_enrollment_id`, a child who moved
| away and back (the same sheet re-pointed to the current enrolment), and
| no learner row or profile lock.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Content\Models\ContentVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5PS_ROW = [
    'id', 'title', 'delivery', 'status', 'phase', 'opens_on', 'closes_on', 'item_count',
    'participation' => ['not_started', 'in_progress', 'submitted', 'ended_unsubmitted', 'not_entered', 'entered', 'absent'],
    'created_by' => ['display_name'], 'updated_at',
];

const P5PS_SHEET = [
    'assessment' => P5PS_ROW,
    'student' => ['enrollment_id', 'display_name', 'roll_number'],
    'status', 'version',
    'items' => ['*' => ['item_id', 'position', 'type', 'prompt', 'lang', 'options' => ['*' => ['letter', 'text']]]],
    'marks' => ['*' => ['item_id', 'option_letter', 'number', 'no_answer', 'correct']],
    'result' => ['correct', 'answered', 'total'],
    'entered_by' => ['display_name'],
    'updated_at', 'next_enrollment_id',
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld();
    $this->paper = p5aPublished($this->w, ['delivery' => 'paper'], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3]]);
    [$this->choice, $this->number, $this->blank] = p5aItems($this->paper);
    $this->sheetPath = fn (int $index, string $suffix = ''): string => p5aPath($this->w, '/assessments/'.$this->paper->id.'/paper-sheets/'.$this->w['enrollments'][$index]->id.$suffix);
});

it('saves a sheet whole, graded by authored letters, Bengali digits and "no answer", and audits it', function () {
    DB::enableQueryLog();
    DB::flushQueryLog();

    $sheet = p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, [
        'version' => null,
        'absent' => false,
        'marks' => [
            ['item_id' => strtoupper($this->choice->id), 'option_letter' => 'B'],
            ['item_id' => $this->number->id, 'number' => '১২'],
            ['item_id' => $this->blank->id, 'no_answer' => true],
        ],
    ])->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJsonStructure(['data' => P5PS_SHEET])->json('data');

    $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
    DB::disableQueryLog();

    expect($sheet)->toMatchArray([
        'status' => 'entered', 'version' => 1,
        'student' => ['enrollment_id' => $this->w['enrollments'][0]->id, 'display_name' => $this->w['students'][0]->display_name, 'roll_number' => '1'],
        'result' => ['correct' => 1, 'answered' => 2, 'total' => 3],
        'entered_by' => ['display_name' => $this->w['instructor']->display_name],
        'next_enrollment_id' => $this->w['enrollments'][1]->id,
    ])
        ->and($sheet['marks'])->toBe([
            ['item_id' => $this->choice->id, 'option_letter' => 'B', 'number' => null, 'no_answer' => false, 'correct' => false],
            ['item_id' => $this->number->id, 'option_letter' => null, 'number' => 12, 'no_answer' => false, 'correct' => true],
            ['item_id' => $this->blank->id, 'option_letter' => null, 'number' => null, 'no_answer' => true, 'correct' => false],
        ])
        ->and($sheet['items'][0]['options'])->toBe([['letter' => 'A', 'text' => 'উত্তর 1'], ['letter' => 'B', 'text' => 'উত্তর 2']])
        ->and($sheet['assessment']['participation'])->toMatchArray(['entered' => 1, 'not_entered' => 2])
        ->and($sheet['updated_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');

    $row = DB::table('assessment_paper_sheets')->first();
    expect($row->student_enrollment_id)->toBe($this->w['enrollments'][0]->id)
        ->and($row->entered_by_user_id)->toBe($this->w['instructor']->id)
        ->and(DB::table('assessment_paper_marks')->where('assessment_paper_sheet_id', $row->id)->value('option_id'))->not->toBeNull()
        ->and(DB::table('assessment_paper_marks')->count())->toBe(3)
        ->and(str_contains($queries, 'learning_profiles'))->toBeFalse()
        ->and(DB::table('learning_misconception_observations')->count() + DB::table('learning_concept_evidence')->count() + DB::table('learning_star_events')->count())->toBe(0);

    $audit = DB::table('audit_logs')->where('event', 'assessment_paper_sheet.saved')->get();
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->subject_type)->toBe('assessment')
        ->and($audit[0]->subject_id)->toBe($this->paper->id)
        ->and(json_decode((string) $audit[0]->properties, true))->toEqual([
            'assessment_id' => $this->paper->id, 'assignment_id' => $this->w['assignment']->id,
            'enrollment_id' => $this->w['enrollments'][0]->id, 'student_user_id' => $this->w['students'][0]->id,
            'sheet_status' => 'entered', 'mark_count' => 3, 'from_version' => 0, 'to_version' => 1,
        ]);
});

it('answers every mark validation code at its path and writes nothing', function () {
    $save = fn (array $marks) => p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, ['version' => null, 'absent' => false, 'marks' => $marks]);
    $all = fn (array $override = []) => array_replace([
        ['item_id' => $this->choice->id, 'option_letter' => 'A'],
        ['item_id' => $this->number->id, 'number' => 12],
        ['item_id' => $this->blank->id, 'option_letter' => 'A'],
    ], $override);

    $save([['item_id' => $this->choice->id, 'option_letter' => 'A']])->assertStatus(422)->assertJsonPath('errors.marks.0', __('assessment.validation.marks_incomplete'));
    $save([...$all(), ['item_id' => $this->choice->id, 'option_letter' => 'B']])->assertStatus(422)->assertJsonValidationErrors(['marks']);
    $save($all([2 => ['item_id' => newUlid(), 'option_letter' => 'A']]))->assertStatus(422)->assertJsonPath('errors', ['marks.2.item_id' => [__('assessment.validation.item_not_in_assessment')]]);
    $save($all([0 => ['item_id' => $this->choice->id, 'option_letter' => 'A', 'no_answer' => true]]))->assertStatus(422)->assertJsonPath('errors', ['marks.0' => [__('assessment.validation.mark_one_answer')]]);
    $save($all([0 => ['item_id' => $this->choice->id]]))->assertStatus(422)->assertJsonPath('errors', ['marks.0' => [__('assessment.validation.mark_one_answer')]]);
    $save($all([0 => ['item_id' => $this->choice->id, 'option_letter' => 'C']]))->assertStatus(422)->assertJsonPath('errors', ['marks.0.option_letter' => [__('assessment.validation.letter_not_in_question')]]);
    $save($all([1 => ['item_id' => $this->number->id, 'option_letter' => 'A']]))->assertStatus(422)->assertJsonPath('errors', ['marks.1.option_letter' => [__('assessment.validation.mark_type')]]);
    $save($all([0 => ['item_id' => $this->choice->id, 'number' => 3]]))->assertStatus(422)->assertJsonPath('errors', ['marks.0.number' => [__('assessment.validation.mark_type')]]);
    $save($all([1 => ['item_id' => $this->number->id, 'number' => '১২ক']]))->assertStatus(422)->assertJsonPath('errors', ['marks.1.number' => [__('assessment.validation.number_format')]]);
    $save($all([1 => ['item_id' => $this->number->id, 'number' => '12345678']]))->assertStatus(422)->assertJsonValidationErrors(['marks.1.number']);
    $save($all([0 => ['item_id' => $this->choice->id, 'option_letter' => 'E']]))->assertStatus(422)->assertJsonValidationErrors(['marks.0.option_letter']);
    $save($all([0 => ['item_id' => $this->choice->id, 'option_letter' => 'A', 'note' => 'x']]))->assertStatus(422)->assertJsonValidationErrors(['marks.0.note']);

    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, ['version' => null, 'absent' => true, 'marks' => $all()])
        ->assertStatus(422)->assertJsonValidationErrors(['marks']);
    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, ['absent' => false, 'marks' => $all()])
        ->assertStatus(422)->assertJsonValidationErrors(['version']);
    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, ['version' => null, 'absent' => false])
        ->assertStatus(422)->assertJsonValidationErrors(['marks']);
    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, ['version' => null, 'absent' => false, 'marks' => $all(), 'enrollment_id' => $this->w['enrollments'][1]->id, 'score' => 3])
        ->assertStatus(422)->assertJsonValidationErrors(['enrollment_id', 'score']);

    // A voided item is refused, and the complete sheet then needs only the live items.
    ContentVersion::query()->whereKey($this->w['set']['version']->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by_user_id' => $this->w['reviewer']->id]);
    $save([['item_id' => $this->choice->id, 'option_letter' => 'A']])->assertStatus(422)->assertJsonPath('errors', ['marks.0.item_id' => [__('assessment.validation.item_voided')]]);

    expect(DB::table('assessment_paper_sheets')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('event', 'assessment_paper_sheet.saved')->count())->toBe(0);
});

it('flips a sheet between entered and absent and pins its version', function () {
    $marks = [
        ['item_id' => $this->choice->id, 'option_letter' => 'A'],
        ['item_id' => $this->number->id, 'number' => 7],
        ['item_id' => $this->blank->id, 'option_letter' => 'B'],
    ];
    $first = p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][1]->id, ['version' => null, 'absent' => false, 'marks' => $marks])->assertOk()->json('data');
    expect($first['result'])->toBe(['correct' => 1, 'answered' => 3, 'total' => 3]);

    // A second "new" sheet, and a stale version, answer 409 with the stored version.
    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][1]->id, ['version' => null, 'absent' => true])
        ->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', 1);
    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][1]->id, ['version' => 4, 'absent' => true])
        ->assertStatus(409)->assertJsonPath('version', 1);
    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][2]->id, ['version' => 1, 'absent' => true])
        ->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', null);

    $absent = p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][1]->id, ['version' => 1, 'absent' => true])->assertOk()->json('data');
    expect($absent)->toMatchArray(['status' => 'absent', 'version' => 2, 'marks' => [], 'result' => null])
        ->and(DB::table('assessment_paper_marks')->count())->toBe(0);

    $again = p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][1]->id, ['version' => 2, 'absent' => false, 'marks' => $marks])->assertOk()->json('data');
    expect($again)->toMatchArray(['status' => 'entered', 'version' => 3])
        ->and(DB::table('assessment_paper_marks')->count())->toBe(3)
        ->and(DB::table('assessment_paper_sheets')->count())->toBe(1);

    $properties = DB::table('audit_logs')->where('event', 'assessment_paper_sheet.saved')->orderBy('id')->pluck('properties')->map(fn ($p) => json_decode((string) $p, true))->all();
    expect(array_map(fn (array $p): array => [$p['sheet_status'], $p['mark_count'], $p['from_version'], $p['to_version']], $properties))
        ->toBe([['entered', 3, 0, 1], ['absent', 0, 1, 2], ['entered', 3, 2, 3]]);
});

it('takes marks from the opening day until the teacher closes the check, also after closes_on', function () {
    $later = p5aPublished($this->w, ['delivery' => 'paper', 'opens_on' => '2026-10-21', 'closes_on' => '2026-10-22'], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3]]);
    $path = p5aPath($this->w, '/assessments/'.$later->id.'/paper-sheets/'.$this->w['enrollments'][0]->id);

    p5aAsInstructor($this, $this->w)->putJson($path, ['version' => null, 'absent' => true])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.not_open')->assertJsonPath('phase', 'upcoming')->assertJsonPath('opens_on', '2026-10-21');

    $this->travelTo('2026-10-25 06:00:00');
    p5aAsInstructor($this, $this->w)->putJson($path, ['version' => null, 'absent' => true])->assertOk();

    DB::table('assessments')->where('id', $later->id)->update(['status' => 'closed', 'closed_at' => now(), 'closed_by_user_id' => $this->w['instructor']->id]);
    p5aAsInstructor($this, $this->w)->putJson($path, ['version' => 1, 'absent' => true])
        ->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', 'closed');
    p5aAsInstructor($this, $this->w)->getJson($path)->assertOk()->assertJsonPath('data.status', 'absent');
    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$later->id.'/paper-sheets'))->assertOk();
});

it('answers 404 on an in-app check and 409 on a draft or cancelled paper check', function () {
    $inApp = p5aPublished($this->w);
    $base = p5aPath($this->w, '/assessments/'.$inApp->id.'/paper-sheets');
    p5aAsInstructor($this, $this->w)->getJson($base)->assertNotFound();
    p5aAsInstructor($this, $this->w)->getJson($base.'/'.$this->w['enrollments'][0]->id)->assertNotFound();
    p5aAsInstructor($this, $this->w)->putJson($base.'/'.$this->w['enrollments'][0]->id, ['version' => null, 'absent' => true])->assertNotFound();

    $draft = p5AssessmentFor($this->w, ['delivery' => 'paper']);
    $cancelled = p5aPublished($this->w, ['delivery' => 'paper', 'status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $this->w['instructor']->id]);

    foreach ([$draft, $cancelled] as $check) {
        $base = p5aPath($this->w, '/assessments/'.$check->id.'/paper-sheets');
        p5aAsInstructor($this, $this->w)->getJson($base)->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', $check->status->value);
        p5aAsInstructor($this, $this->w)->getJson($base.'/'.$this->w['enrollments'][0]->id)->assertStatus(409)->assertJsonPath('status', $check->status->value);
        p5aAsInstructor($this, $this->w)->putJson($base.'/'.$this->w['enrollments'][0]->id, ['version' => null, 'absent' => true])
            ->assertStatus(409)->assertJsonPath('code', 'assessment.invalid_transition')->assertJsonPath('status', $check->status->value);
    }

    expect(DB::table('audit_logs')->where('event', 'like', 'assessment_paper_sheet%')->count())->toBe(0);
});

it('lists the roster with sheet statuses, shows one sheet, and audits both reads', function () {
    p5SheetFor($this->w, $this->paper, $this->w['enrollments'][2], ['status' => 'absent', 'version' => 3]);

    $roster = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$this->paper->id.'/paper-sheets'))
        ->assertOk()
        ->assertExactJsonStructure(['data' => ['assessment' => P5PS_ROW, 'children' => ['*' => ['student' => ['enrollment_id', 'display_name', 'roll_number'], 'status', 'version']]]])
        ->json('data');
    expect(array_map(fn (array $child): array => [$child['student']['enrollment_id'], $child['status'], $child['version']], $roster['children']))->toBe([
        [$this->w['enrollments'][0]->id, 'not_entered', null],
        [$this->w['enrollments'][1]->id, 'not_entered', null],
        [$this->w['enrollments'][2]->id, 'absent', 3],
    ]);

    $sheet = p5aAsInstructor($this, $this->w)->getJson(($this->sheetPath)(0))->assertOk()->json('data');
    expect($sheet)->toMatchArray(['status' => 'not_entered', 'version' => null, 'marks' => [], 'result' => null, 'entered_by' => null, 'updated_at' => null, 'next_enrollment_id' => $this->w['enrollments'][1]->id]);

    $rows = DB::table('audit_logs')->whereIn('event', ['assessment_paper_sheets.viewed', 'assessment_paper_sheet.viewed'])->orderBy('id')->get();
    expect($rows->pluck('event')->all())->toBe(['assessment_paper_sheets.viewed', 'assessment_paper_sheet.viewed'])
        ->and(json_decode((string) $rows[0]->properties, true))->toEqual([
            'assessment_id' => $this->paper->id, 'assignment_id' => $this->w['assignment']->id, 'student_count' => 3,
            'enrollment_ids' => array_map(fn ($e) => $e->id, $this->w['enrollments']),
        ])
        ->and(json_decode((string) $rows[1]->properties, true))->toEqual([
            'assessment_id' => $this->paper->id, 'assignment_id' => $this->w['assignment']->id,
            'enrollment_id' => $this->w['enrollments'][0]->id, 'student_user_id' => $this->w['students'][0]->id,
        ]);

    // A child of another section, or an enrolment that ended: 404, nothing audited.
    $other = sectionFor($this->w['class'], $this->w['admin'], 'খ');
    $outsider = studentMemberOf($this->w['institute'], 'sp5outside');
    $outside = enrollmentFor($other, membershipOf($outsider, $this->w['institute']), $this->w['admin'], ['status' => EnrollmentStatus::Active]);
    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$this->paper->id.'/paper-sheets/'.$outside->id))->assertNotFound();
    p5aSaveSheet($this, $this->w, $this->paper->id, $outside->id, ['version' => null, 'absent' => true])->assertNotFound();
    expect(DB::table('audit_logs')->whereIn('event', ['assessment_paper_sheets.viewed', 'assessment_paper_sheet.viewed', 'assessment_paper_sheet.saved'])->count())->toBe(2);
});

it('points to the next child without a sheet, wrapping, and to nobody once every child has one', function () {
    p5SheetFor($this->w, $this->paper, $this->w['enrollments'][1], ['status' => 'absent']);

    $saved = p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][2]->id, ['version' => null, 'absent' => true])->assertOk()->json('data');
    expect($saved['next_enrollment_id'])->toBe($this->w['enrollments'][0]->id);

    $last = p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, ['version' => null, 'absent' => true])->assertOk()->json('data');
    expect($last['next_enrollment_id'])->toBeNull();
});

it('finds the same sheet for a child who moved away and back, and re-points it to the current enrolment', function () {
    p5aSaveSheet($this, $this->w, $this->paper->id, $this->w['enrollments'][0]->id, ['version' => null, 'absent' => true])->assertOk();
    $other = sectionFor($this->w['class'], $this->w['admin'], 'খ');
    $away = p5aMove($this->w['enrollments'][0], $other, $this->w['admin']);

    p5aAsInstructor($this, $this->w)->getJson(($this->sheetPath)(0))->assertNotFound();
    $roster = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$this->paper->id.'/paper-sheets'))->assertOk()->json('data.children');
    expect($roster)->toHaveCount(2);

    $back = p5aMove($away, $this->w['section'], $this->w['admin'], '1');
    $sheet = p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/assessments/'.$this->paper->id.'/paper-sheets/'.$back->id))->assertOk()->json('data');
    expect($sheet)->toMatchArray(['status' => 'absent', 'version' => 1]);

    p5aSaveSheet($this, $this->w, $this->paper->id, $back->id, ['version' => 1, 'absent' => true])->assertOk()->assertJsonPath('data.version', 2);
    expect(DB::table('assessment_paper_sheets')->count())->toBe(1)
        ->and(DB::table('assessment_paper_sheets')->value('student_enrollment_id'))->toBe($back->id);
});
