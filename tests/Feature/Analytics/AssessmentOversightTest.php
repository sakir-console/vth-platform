<?php

/*
| The Institute Admin's oversight of class checks (Phase 5, O2, spec §5.7
| Assessment oversight; D-212, D-214): the active session's published,
| closed and cancelled checks (never drafts), newest `opens_on` first, then
| id, paginated; participation as a CountBand against the section's active
| enrolment (5 of 12 exact, 8 of 12 suppressed, a section of four always
| suppressed); no results, scores or children.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5AO_ROW = [
    'id', 'title', 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'section' => ['id', 'name'], 'subject' => ['id', 'key', 'name', 'name_en'],
    'delivery', 'status', 'phase', 'opens_on', 'closes_on', 'item_count', 'created_by' => ['display_name'], 'participation' => ['value', 'suppressed'],
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld(12);
    $this->list = fn (string $query = '') => actAs($this, $this->w['admin']->refresh())->getJson(institutePath($this->w['institute'], '/oversight/assessments'.$query));
});

it('lists published, closed and cancelled checks with participation bands, never drafts or results', function () {
    $w = $this->w;
    $inApp = p5aPublished($w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-21']);
    $paper = p5aPublished($w, ['delivery' => 'paper', 'status' => 'closed', 'opens_on' => '2026-10-16', 'closes_on' => '2026-10-17', 'closed_at' => now(), 'closed_by_user_id' => $w['instructor']->id], [$w['q'][0], $w['q'][2], $w['q'][3]]);
    $cancelled = p5AssessmentFor($w, ['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $w['instructor']->id]);
    p5AssessmentFor($w); // a draft: never listed

    // In-app: five children answered (one only opened an attempt: not counted).
    foreach (range(0, 4) as $index) {
        p5AnswerFor(p5AttemptFor($inApp, $w['enrollments'][$index]), p5aItems($inApp)[0]);
    }
    p5AttemptFor($inApp, $w['enrollments'][5]);

    // Paper: eight entered sheets (complement four) and an absent one.
    foreach (range(0, 7) as $index) {
        $sheet = p5SheetFor($w, $paper, $w['enrollments'][$index]);

        foreach (p5aItems($paper) as $item) {
            p5MarkFor($sheet, $item);
        }
    }
    p5SheetFor($w, $paper, $w['enrollments'][8], ['status' => 'absent']);

    $response = ($this->list)()
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure(['data' => ['*' => P5AO_ROW], 'meta' => ['current_page', 'last_page', 'per_page', 'total', 'from', 'to'], 'min_group_size']);
    $rows = $response->json('data');
    expect($response->json('min_group_size'))->toBe(5);

    expect(array_map(fn (array $row): array => [$row['id'], $row['delivery'], $row['status'], $row['phase'], $row['participation']], $rows))->toBe([
        [$inApp->id, 'in_app', 'published', 'open', ['value' => 5, 'suppressed' => false]],
        [$paper->id, 'paper', 'closed', 'closed', ['value' => null, 'suppressed' => true]],
        [$cancelled->id, 'in_app', 'cancelled', 'cancelled', ['value' => 0, 'suppressed' => false]],
    ])
        ->and($rows[0])->toMatchArray([
            'title' => 'পরীক্ষামূলক যাচাই', 'opens_on' => '2026-10-19', 'closes_on' => '2026-10-21', 'item_count' => 3,
            'section' => ['id' => $w['section']->id, 'name' => 'ক'], 'created_by' => ['display_name' => $w['instructor']->display_name],
        ])
        ->and($rows[0]['level']['level_number'])->toBe(3)
        ->and($rows[0]['subject']['key'])->toBe('bangla')
        ->and($response->json('meta'))->toBe(['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 3, 'from' => 1, 'to' => 3]);

    foreach (p5aKeys($response->json()) as $key) {
        expect($key)->not->toMatch('/^(result|results|correct|answered|score|average|children|students?|enrollment_ids?|student_user_id|display_name_of_child)$/');
    }

    $json = (string) $response->getContent();
    foreach ($w['enrollments'] as $index => $enrollment) {
        expect($json)->not->toContain($enrollment->id)->and($json)->not->toContain($w['students'][$index]->id);
    }
    expect($json)->not->toContain('sp5kid')
        ->and(DB::table('audit_logs')->where('event', 'like', 'assessment%')->count())->toBe(0);
});

it('counts the children of the section now, and always hides a section of fewer than five', function () {
    $w = $this->w;
    $check = p5aPublished($w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-21']);

    foreach (range(0, 5) as $index) {
        p5AnswerFor(p5AttemptFor($check, $w['enrollments'][$index]), p5aItems($check)[0]);
    }

    // Six of twelve: exact; one of them moves away: five of eleven, still exact.
    expect(($this->list)()->json('data.0.participation'))->toBe(['value' => 6, 'suppressed' => false]);
    $other = sectionFor($w['class'], $w['admin'], 'খ');
    p5aMove($w['enrollments'][5], $other, $w['admin']);
    expect(($this->list)()->json('data.0.participation'))->toBe(['value' => 5, 'suppressed' => false]);

    // Section খ has four children (the moved one and three more) and its own check: always hidden.
    foreach (range(1, 3) as $n) {
        $student = studentMemberOf($w['institute'], 'sp5ao_b'.$n);
        enrollmentFor($other, membershipOf($student, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active, 'roll_number' => (string) $n]);
    }
    $assignment = assignmentFor($other, $w['classSubject'], $w['instructorMembership'], $w['admin'], ['status' => InstructorAssignmentStatus::Active]);
    $small = p5AssessmentFor($w, [
        'status' => 'published', 'class_section_id' => $other->id, 'instructor_assignment_id' => $assignment->id,
        'opens_on' => '2026-10-20', 'closes_on' => '2026-10-22',
    ]);

    $rows = ($this->list)()->json('data');
    expect(array_column($rows, 'id'))->toBe([$small->id, $check->id])
        ->and($rows[0]['participation'])->toBe(['value' => null, 'suppressed' => true])
        ->and($rows[0]['section'])->toBe(['id' => $other->id, 'name' => 'খ']);
});

it('applies and states a tightened small-group threshold', function () {
    config(['vth.analytics.min_group_size' => 7]);
    $w = $this->w;
    $check = p5aPublished($w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-21']);

    foreach (range(0, 5) as $index) {
        p5AnswerFor(p5AttemptFor($check, $w['enrollments'][$index]), p5aItems($check)[0]);
    }

    // Six of twelve is exact at five but hidden at seven; the page carries the threshold its legend names.
    $response = ($this->list)()->assertOk();
    expect($response->json('min_group_size'))->toBe(7)
        ->and($response->json('data.0.participation'))->toBe(['value' => null, 'suppressed' => true]);
});

it('orders by opens_on then id, newest first, and paginates', function () {
    $w = $this->w;
    $older = p5aPublished($w, ['opens_on' => '2026-10-15', 'closes_on' => '2026-10-16']);
    $a = p5aPublished($w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-21']);
    $b = p5aPublished($w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-20']);
    [$first, $second] = strcmp($a->id, $b->id) > 0 ? [$a, $b] : [$b, $a];

    $page1 = ($this->list)('?per_page=2')->assertOk();
    expect(array_column($page1->json('data'), 'id'))->toBe([$first->id, $second->id])
        ->and($page1->json('meta'))->toBe(['current_page' => 1, 'last_page' => 2, 'per_page' => 2, 'total' => 3, 'from' => 1, 'to' => 2]);

    $page2 = ($this->list)('?per_page=2&page=2')->assertOk();
    expect(array_column($page2->json('data'), 'id'))->toBe([$older->id])
        ->and($page2->json('data.0.phase'))->toBe('ended');
});

it('accepts only page and per_page', function (string $query, string $key) {
    ($this->list)($query)->assertStatus(422)->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors([$key]);
})->with([
    'status' => ['?status=published', 'status'],
    'sort' => ['?sort=title', 'sort'],
    'order' => ['?order=desc', 'order'],
    'institute_id' => ['?institute_id=01jaaaaaaaaaaaaaaaaaaaaaaa', 'institute_id'],
    'per_page above 50' => ['?per_page=51', 'per_page'],
    'page zero' => ['?page=0', 'page'],
]);

it('answers an empty page without an active session', function () {
    DB::table('academic_sessions')->where('id', $this->w['session']->id)->update(['status' => 'closed', 'closed_at' => now()]);

    ($this->list)()->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});
