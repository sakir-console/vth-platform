<?php

/*
| The teacher's page of one child (Phase 5, T2, spec §5.7 Child insight;
| D-212, D-213, D-215, D-217, D-235): one roster child only (another
| section, a moved child and an unknown id answer 404), the class subject's
| concept and misconception states since `data_since`, the misconceptions
| shown in this section's tests, 14 day squares of learning activity,
| lessons finished and practice done, the section's checks with the child's
| status and result, no reward keys, the exact shape and the audit row.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Institute\Access\FeatureKey;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5SI_STAFF = ['learning_misconception_id', 'key', 'title', 'teacher_tip', 'learner_title', 'lang', 'learning_concept_id'];

const P5SI_SHAPE = [
    'assignment' => ['id', 'class_subject_id', 'section' => ['id', 'name'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'subject' => ['id', 'key', 'name', 'name_en']],
    'student' => ['enrollment_id', 'display_name', 'roll_number'],
    'today', 'data_since',
    'concepts' => ['*' => ['concept' => ['learning_concept_id', 'key', 'name', 'lang', 'role', 'level_number'], 'state', 'last_evidence_on']],
    'misconceptions' => ['*' => ['misconception' => P5SI_STAFF, 'state', 'last_seen_on', 'hit_dates', 'practice_available']],
    'in_tests' => ['*' => ['misconception' => P5SI_STAFF, 'assessments']],
    'activity' => ['days' => ['*' => ['date', 'active']], 'lessons_finished', 'practice_done'],
    'assessments' => ['*' => ['id', 'title', 'delivery', 'phase', 'status', 'result']],
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld();
    $this->child = fn (string $enrollmentId) => p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/insights/students/'.$enrollmentId));
});

it('presents one child\'s states, tests, activity and checks, and audits the view', function () {
    $m1 = $this->w['catalogue']['m1'];
    $m2 = $this->w['catalogue']['m2'];
    $first = $this->w['outline']['concepts']['first']->id;
    p5aStruggling($this->w, 0, $first, '2026-10-12');
    p5aRecurring($this->w, 0, $m1, '2026-10-15', '2026-10-17');
    p5aObserve($this->w, 0, $m2, '2026-10-19');
    p5aStruggling($this->w, 1, $first, '2026-10-19'); // another child: never shown here

    $paper = p5aPublished($this->w, ['delivery' => 'paper', 'opens_on' => '2026-10-16', 'closes_on' => '2026-10-17'], [$this->w['q'][0], $this->w['q'][2], $this->w['q'][3]]);
    $sheet = p5SheetFor($this->w, $paper, $this->w['enrollments'][0]);
    [$choice, $number, $blank] = p5aItems($paper);
    p5MarkFor($sheet, $choice, ['option_id' => p5aOption($this->w['q'][0], 2)->id, 'is_correct' => false]);
    p5MarkFor($sheet, $number);
    p5MarkFor($sheet, $blank, ['option_id' => p5aOption($this->w['q'][3], 2)->id, 'is_correct' => false]);
    $this->travelTo('2026-10-21 06:00:00'); // created later: listed first
    $inApp = p5aPublished($this->w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-22']);
    $this->travelTo('2026-10-20 06:00:00');
    p5AttemptFor($inApp, $this->w['enrollments'][0]);
    p5AssessmentFor($this->w); // a draft: never listed

    $data = ($this->child)($this->w['enrollments'][0]->id)
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure(['data' => P5SI_SHAPE])
        ->json('data');

    expect($data['student'])->toBe(['enrollment_id' => $this->w['enrollments'][0]->id, 'display_name' => $this->w['students'][0]->display_name, 'roll_number' => '1'])
        ->and($data['today'])->toBe('2026-10-20')
        ->and(array_map(fn (array $row): array => [$row['concept']['learning_concept_id'], $row['state'], $row['last_evidence_on']], $data['concepts']))->toBe([
            [$first, 'struggling', '2026-10-12'],
            [$this->w['outline']['concepts']['second']->id, 'not_started', null],
            [$this->w['outline']['concepts']['foundation']->id, 'not_started', null],
        ])
        ->and(array_map(fn (array $row): array => [$row['misconception']['learning_misconception_id'], $row['state'], $row['last_seen_on'], $row['hit_dates'], $row['practice_available']], $data['misconceptions']))->toBe([
            [$m1->learning_misconception_id, 'recurring', '2026-10-17', 2, false],
            [$m2->learning_misconception_id, 'seen', '2026-10-19', 1, false],
        ])
        ->and(array_map(fn (array $row): array => [$row['misconception']['learning_misconception_id'], $row['assessments']], $data['in_tests']))->toBe([
            [$m1->learning_misconception_id, 1],
        ])
        ->and(array_column($data['activity']['days'], 'date'))->toHaveCount(14)
        ->and($data['activity']['days'][0]['date'])->toBe('2026-10-07')
        ->and($data['activity']['days'][13]['date'])->toBe('2026-10-20')
        ->and(array_keys(array_filter(array_column($data['activity']['days'], 'active', 'date'))))->toBe(['2026-10-12', '2026-10-15', '2026-10-17', '2026-10-19'])
        ->and($data['activity']['lessons_finished'])->toBe(1)
        ->and($data['activity']['practice_done'])->toBe(0)
        ->and(array_map(fn (array $row): array => [$row['id'], $row['delivery'], $row['status'], $row['result']], $data['assessments']))->toBe([
            [$inApp->id, 'in_app', 'in_progress', ['correct' => 0, 'answered' => 0, 'total' => 3]],
            [$paper->id, 'paper', 'entered', ['correct' => 1, 'answered' => 3, 'total' => 3]],
        ]);

    foreach (p5aKeys($data) as $key) {
        expect($key)->not->toMatch('/^(stars?|star_.*|badges?|streak.*|rank|position_in_class|percentile|average|score|student_user_id)$/');
    }

    $audit = DB::table('audit_logs')->where('event', 'class_insights.student_viewed')->get();
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->subject_type)->toBe('user')
        ->and($audit[0]->subject_id)->toBe($this->w['students'][0]->id)
        ->and(json_decode((string) $audit[0]->properties, true))->toEqual([
            'assignment_id' => $this->w['assignment']->id, 'class_subject_id' => $this->w['classSubject']->id,
            'enrollment_id' => $this->w['enrollments'][0]->id, 'student_user_id' => $this->w['students'][0]->id,
        ]);
});

it('applies data_since to the child\'s learning, not to the teacher\'s own checks', function () {
    p5FeatureAt($this->w['institute'], FeatureKey::ClassInsights, true, CarbonImmutable::parse('2026-10-16 08:00:00', 'Asia/Dhaka'));
    p5aStruggling($this->w, 0, $this->w['outline']['concepts']['first']->id, '2026-10-14');
    p5aRecurring($this->w, 0, $this->w['catalogue']['m1'], '2026-10-15', '2026-10-17');

    $data = ($this->child)($this->w['enrollments'][0]->id)->assertOk()->json('data');
    expect($data['data_since'])->toBe('2026-10-16')
        ->and($data['concepts'][0]['state'])->toBe('not_started')
        ->and($data['misconceptions'][0]['state'])->toBe('seen')
        ->and(array_keys(array_filter(array_column($data['activity']['days'], 'active', 'date'))))->toBe(['2026-10-17'])
        ->and($data['activity']['lessons_finished'])->toBe(1);
});

it('answers 404 for a child outside the section, one who moved away and an unknown enrolment', function () {
    $other = sectionFor($this->w['class'], $this->w['admin'], 'খ');
    $outsider = studentMemberOf($this->w['institute'], 'sp5outsider');
    $outside = enrollmentFor($other, membershipOf($outsider, $this->w['institute']), $this->w['admin'], ['status' => EnrollmentStatus::Active]);

    ($this->child)($outside->id)->assertNotFound();
    ($this->child)(newUlid())->assertNotFound();
    ($this->child)('not-a-ulid')->assertNotFound();

    $moved = p5aMove($this->w['enrollments'][2], $other, $this->w['admin']);
    ($this->child)($this->w['enrollments'][2]->id)->assertNotFound();
    ($this->child)($moved->id)->assertNotFound();

    ($this->child)($this->w['enrollments'][0]->id.'?enrollment_id=x')->assertStatus(422)->assertJsonValidationErrors(['enrollment_id']);
    expect(DB::table('audit_logs')->where('event', 'class_insights.student_viewed')->count())->toBe(0);
});
