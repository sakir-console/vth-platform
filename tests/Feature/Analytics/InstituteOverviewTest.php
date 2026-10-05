<?php

/*
| The Institute Admin's learning overview (Phase 5, O1, spec §5.7 Institute
| overview; D-212, D-214, D-216, D-218, D-235): the active session only,
| classes with their sections merged, CountBands against the class (1–4
| children, or a complement of 1–4, hidden; 0 and the whole class exact), a
| class under five children shown by its enrolment only, struggling and
| recurring lists only for listable entries, `data_since` applied, activity
| from learning runs and learning answers only (never class checks), and no
| child id or name anywhere in the JSON.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Institute\Access\FeatureKey;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5IO_BAND = ['value', 'suppressed'];

const P5IO_SHAPE = [
    'session' => ['id', 'name'], 'today', 'data_since', 'min_group_size', 'learning_paused',
    'classes' => ['*' => [
        'session_class_id', 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'enrolled', 'suppressed',
        'subjects' => ['*' => [
            'class_subject_id', 'subject' => ['id', 'key', 'name', 'name_en'],
            'active_7d' => P5IO_BAND, 'finished_lesson_7d' => P5IO_BAND,
            'struggling_concepts' => ['*' => ['concept' => ['name', 'lang'], 'children']],
            'recurring_misconceptions' => ['*' => ['title', 'lang', 'children']],
            'assessments' => ['published', 'closed'],
        ]],
    ]],
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->overview = fn (array $w) => actAs($this, $w['admin']->refresh())->getJson(institutePath($w['institute'], '/oversight/learning'));
    $this->subject = fn (array $w) => ($this->overview)($w)->assertOk()->json('data.classes.0.subjects.0');
});

it('answers the exact overview, with bands of the class that suppress one to four children on either side', function () {
    $w = p5aWorld(32);
    $band = fn (): array => ($this->subject)($w)['active_7d'];
    $finished = fn (): array => ($this->subject)($w)['finished_lesson_7d'];

    $data = ($this->overview)($w)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure(['data' => P5IO_SHAPE])
        ->json('data');

    expect($data)->toMatchArray([
        'session' => ['id' => $w['session']->id, 'name' => $w['session']->name],
        'today' => '2026-10-20', 'data_since' => '2025-10-20', 'min_group_size' => 5, 'learning_paused' => false,
    ])
        ->and($data['classes'])->toHaveCount(1)
        ->and($data['classes'][0])->toMatchArray(['session_class_id' => $w['class']->id, 'enrolled' => 32, 'suppressed' => false])
        ->and($data['classes'][0]['subjects'][0])->toMatchArray([
            'class_subject_id' => $w['classSubject']->id,
            'active_7d' => ['value' => 0, 'suppressed' => false],
            'finished_lesson_7d' => ['value' => 0, 'suppressed' => false],
            'struggling_concepts' => [], 'recurring_misconceptions' => [],
            'assessments' => ['published' => 0, 'closed' => 0],
        ]);

    // A run eight days ago is outside the seven-day window.
    p5aRun($w, 0, '2026-10-13');
    expect($band())->toBe(['value' => 0, 'suppressed' => false]);

    p5aRun($w, 0, '2026-10-14');
    expect($band())->toBe(['value' => null, 'suppressed' => true]);

    foreach ([1, 2, 3] as $index) {
        p5aRun($w, $index, '2026-10-19');
    }
    expect($band())->toBe(['value' => null, 'suppressed' => true]);

    p5aRun($w, 4, '2026-10-20');
    expect($band())->toBe(['value' => 5, 'suppressed' => false])
        ->and($finished())->toBe(['value' => 5, 'suppressed' => false]);

    // 28 of 32 active (a complement of 4): suppressed; the five who finished a lesson stay exact.
    for ($index = 5; $index < 28; $index++) {
        p5aRun($w, $index, '2026-10-18', ['outcome' => 'not_yet']);
    }
    expect($band())->toBe(['value' => null, 'suppressed' => true])
        ->and($finished())->toBe(['value' => 5, 'suppressed' => false]);

    for ($index = 28; $index < 32; $index++) {
        p5aRun($w, $index, '2026-10-17', ['outcome' => 'not_yet']);
    }
    expect($band())->toBe(['value' => 32, 'suppressed' => false])
        ->and($finished())->toBe(['value' => 5, 'suppressed' => false]);
});

it('suppresses six active children of seven, the complement being one', function () {
    $w = p5aWorld(7);

    foreach (range(0, 5) as $index) {
        p5aRun($w, $index, '2026-10-19');
    }

    expect(($this->subject)($w)['active_7d'])->toBe(['value' => null, 'suppressed' => true]);

    p5aRun($w, 6, '2026-10-19');
    expect(($this->subject)($w)['active_7d'])->toBe(['value' => 7, 'suppressed' => false]);
});

it('merges the sections of a class, hides a class under five and shows the active session only', function () {
    $w = p5aWorld(3);
    $other = sectionFor($w['class'], $w['admin'], 'খ');

    foreach (['sp5io_b1', 'sp5io_b2'] as $username) {
        $student = studentMemberOf($w['institute'], $username);
        enrollmentFor($other, membershipOf($student, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active]);
    }

    // Class 4 of four children (a test catalog level, rolled back with the test): its enrolment only.
    $level4 = newUlid();
    DB::table('academic_levels')->insert(['id' => $level4, 'key' => 'p5io_class_4', 'board' => 'nctb', 'level_number' => 4, 'name' => 'চতুর্থ শ্রেণি', 'name_en' => 'Class 4', 'sort_order' => 4, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('academic_level_subjects')->insert(['id' => newUlid(), 'academic_level_id' => $level4, 'subject_id' => subjectId('bangla'), 'is_compulsory' => true, 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $class4 = sessionClassFor($w['session'], $w['admin'], ['academic_level_id' => $level4]);
    $section4 = sectionFor($class4, $w['admin']);
    classSubjectFor($class4, $w['admin'], 'bangla');

    foreach (range(1, 4) as $n) {
        $student = studentMemberOf($w['institute'], 'sp5io_c'.$n);
        enrollmentFor($section4, membershipOf($student, $w['institute']), $w['admin'], ['status' => EnrollmentStatus::Active]);
    }

    // A planned enrolment and a draft session's class count nowhere.
    $planned = studentMemberOf($w['institute'], 'sp5io_planned');
    enrollmentFor($other, membershipOf($planned, $w['institute']), $w['admin']);
    $draft = academicSessionFor($w['institute'], $w['admin'], ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
    sessionClassFor($draft, $w['admin']);

    $classes = ($this->overview)($w)->assertOk()->json('data.classes');

    expect(array_map(fn (array $class): array => [$class['session_class_id'], $class['level']['level_number'], $class['enrolled'], $class['suppressed'], count($class['subjects'])], $classes))->toBe([
        [$w['class']->id, 3, 5, false, 1],
        [$class4->id, 4, 4, true, 0],
    ]);
});

it('answers no classes without an active session', function () {
    [$institute, $admin] = readyInstitute('01811111166', '066666');
    p5FeatureAt($institute, FeatureKey::ClassInsights, true, now()->subDay());

    actAs($this, $admin)->getJson(institutePath($institute, '/oversight/learning'))
        ->assertOk()
        ->assertJsonPath('data.session', null)
        ->assertJsonPath('data.classes', [])
        ->assertJsonPath('data.data_since', '2026-10-19');
});

it('lists struggling concepts and recurring mistakes only when at least five children are on each side', function () {
    $w = p5aWorld(10);
    $first = $w['outline']['concepts']['first']->id;
    $second = $w['outline']['concepts']['second']->id;
    [$m1, $m2] = [$w['catalogue']['m1'], $w['catalogue']['m2']];
    $q = [
        'm1' => [p5aLessonQuestion($w, $m1), p5aLessonQuestion($w, $m1)],
        'm2' => [p5aLessonQuestion($w, $m2), p5aLessonQuestion($w, $m2)],
    ];
    $recurring = function (int $index, string $key) use ($w, $q): void {
        p5aObserve($w, $index, $w['catalogue'][$key], '2026-10-15', true, $q[$key][0]);
        p5aObserve($w, $index, $w['catalogue'][$key], '2026-10-17', true, $q[$key][1]);
    };

    // Four children struggle with the first concept: not listable.
    foreach (range(0, 3) as $index) {
        p5aStruggling($w, $index, $first, '2026-10-18');
    }
    // Five struggle with the second: listed. M2 recurs for five; M1 for all ten (the whole class: dropped).
    foreach (range(0, 4) as $index) {
        p5aStruggling($w, $index, $second, '2026-10-18');
        $recurring($index, 'm2');
    }
    foreach (range(0, 9) as $index) {
        $recurring($index, 'm1');
    }

    $subject = ($this->subject)($w);

    expect($subject['struggling_concepts'])->toBe([['concept' => ['name' => 'পরীক্ষামূলক ধারণা', 'lang' => 'bn'], 'children' => 5]])
        ->and($subject['recurring_misconceptions'])->toBe([['title' => 'পরীক্ষামূলক ভুল খ', 'lang' => 'bn', 'children' => 5]]);

    // A fifth child struggling with the first concept makes it listable; both have five, version order breaks the tie.
    p5aStruggling($w, 9, $first, '2026-10-19');
    expect(array_column(($this->subject)($w)['struggling_concepts'], 'children'))->toBe([5, 5]);
});

it('folds and counts nothing recorded before class_insights was switched on', function () {
    $w = p5aWorld(10);
    p5FeatureAt($w['institute'], FeatureKey::ClassInsights, true, CarbonImmutable::parse('2026-10-18 09:00:00', 'Asia/Dhaka'));
    $second = $w['outline']['concepts']['second']->id;

    foreach (range(0, 4) as $index) {
        p5aRun($w, $index, '2026-10-17');
        p5aStruggling($w, $index, $second, '2026-10-17');
    }

    $data = ($this->overview)($w)->assertOk()->json('data');
    expect($data['data_since'])->toBe('2026-10-18')
        ->and($data['classes'][0]['subjects'][0]['active_7d'])->toBe(['value' => 0, 'suppressed' => false])
        ->and($data['classes'][0]['subjects'][0]['finished_lesson_7d'])->toBe(['value' => 0, 'suppressed' => false])
        ->and($data['classes'][0]['subjects'][0]['struggling_concepts'])->toBe([]);

    foreach (range(0, 4) as $index) {
        p5aRun($w, $index, '2026-10-18');
    }

    expect(($this->subject)($w)['active_7d'])->toBe(['value' => 5, 'suppressed' => false]);
});

it('never counts a class check as activity, and counts published and closed checks', function () {
    $w = p5aWorld(10);
    $inApp = p5aPublished($w, ['opens_on' => '2026-10-18', 'closes_on' => '2026-10-21']);
    $paper = p5aPublished($w, ['delivery' => 'paper', 'status' => 'closed', 'opens_on' => '2026-10-16', 'closes_on' => '2026-10-17', 'closed_at' => now(), 'closed_by_user_id' => $w['instructor']->id], [$w['q'][0], $w['q'][2], $w['q'][3]]);
    p5AssessmentFor($w); // a draft: not counted

    foreach (range(0, 4) as $index) {
        $attempt = p5AttemptFor($inApp, $w['enrollments'][$index], ['started_on' => '2026-10-19']);
        p5AnswerFor($attempt, p5aItems($inApp)[0], ['answered_on' => '2026-10-19']);
    }
    foreach (range(5, 9) as $index) {
        $sheet = p5SheetFor($w, $paper, $w['enrollments'][$index]);
        p5MarkFor($sheet, p5aItems($paper)[0]);
        p5MarkFor($sheet, p5aItems($paper)[1]);
        p5MarkFor($sheet, p5aItems($paper)[2]);
    }

    $subject = ($this->subject)($w);
    expect($subject['active_7d'])->toBe(['value' => 0, 'suppressed' => false])
        ->and($subject['finished_lesson_7d'])->toBe(['value' => 0, 'suppressed' => false])
        ->and($subject['assessments'])->toBe(['published' => 1, 'closed' => 1]);
});

it('never names or identifies a child', function () {
    $w = p5aWorld(10);
    $second = $w['outline']['concepts']['second']->id;

    foreach (range(0, 4) as $index) {
        p5aRun($w, $index, '2026-10-19');
        p5aStruggling($w, $index, $second, '2026-10-18');
    }

    $response = ($this->overview)($w)->assertOk();
    $json = (string) $response->getContent();

    foreach ($w['enrollments'] as $index => $enrollment) {
        expect($json)->not->toContain($enrollment->id)
            ->and($json)->not->toContain($w['students'][$index]->id)
            ->and($json)->not->toContain((string) json_encode($w['students'][$index]->display_name))
            ->and($json)->not->toContain('sp5kid');
    }

    foreach (p5aKeys($response->json('data')) as $key) {
        expect($key)->not->toMatch('/^(enrollment_ids?|student_user_id|students?|display_name|roll_number|.*_ids)$/');
    }

    expect(DB::table('audit_logs')->where('event', 'like', '%overview%')->count())->toBe(0);
});
