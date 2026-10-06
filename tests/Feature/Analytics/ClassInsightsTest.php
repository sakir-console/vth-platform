<?php

/*
| The teacher's class insights (Phase 5, T1, spec §5.7 Class insights;
| D-212…D-218, D-233…D-235): only this class subject's evidence and
| observations at this institute, from the day `class_insights` was
| switched on; the roster now; concept counts with struggling children and
| foundation hints; recurring, seen, fading and in-tests misconceptions;
| aggregate stuck spots (at least three children, with their kind);
| activity; `needs_help`; the exact shape; one audit row.
*/

require_once __DIR__.'/../../Helpers/Assessment.php';

use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\Institute\Access\FeatureKey;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

const P5CI_CONCEPT_REF = ['learning_concept_id', 'key', 'name', 'lang', 'role', 'level_number'];

const P5CI_SHAPE = [
    'assignment' => ['id', 'class_subject_id', 'section' => ['id', 'name'], 'level' => ['id', 'key', 'level_number', 'name', 'name_en'], 'subject' => ['id', 'key', 'name', 'name_en']],
    'today', 'data_since', 'learning_paused', 'curriculum_available',
    'windows' => ['activity_days', 'misconception_days', 'stuck_spot_days'], 'stuck_spot_min_students',
    'students' => ['*' => [
        'student' => ['enrollment_id', 'display_name', 'roll_number'], 'active_days', 'struggling', 'struggling_count', 'recurring', 'recurring_count', 'needs_help',
    ]],
    'concepts' => ['*' => ['concept' => P5CI_CONCEPT_REF, 'topic', 'counts' => ['not_started', 'learning', 'provisional', 'mastered', 'struggling'], 'struggling_ids', 'foundation_hint']],
    'misconceptions' => ['*' => [
        'misconception' => ['learning_misconception_id', 'key', 'title', 'teacher_tip', 'learner_title', 'lang', 'learning_concept_id'],
        'concept' => P5CI_CONCEPT_REF, 'recurring_ids', 'seen_count', 'fading_count', 'in_tests_ids', 'last_seen_on', 'practice_available',
    ]],
    'stuck_spots' => ['*' => ['content_id', 'kind', 'title', 'lang', 'students', 'taps']],
];

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00');
    $this->w = p5aWorld(4);
    $this->insights = fn () => p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/insights'));
    $this->concept = fn (string $key) => $this->w['outline']['concepts'][$key]->id;
});

it('folds the class subject\'s learning into concept states, mistakes, activity and needs_help', function () {
    $e = array_map(fn ($enrollment) => $enrollment->id, $this->w['enrollments']);
    $m1 = $this->w['catalogue']['m1'];
    $m2 = $this->w['catalogue']['m2'];
    p5PracticeVersionFor($this->w, $m1);

    // Child 1 struggles with the first and the second concept; child 2 passed the first.
    p5aStruggling($this->w, 0, ($this->concept)('first'), '2026-10-18');
    p5aStruggling($this->w, 0, ($this->concept)('second'), '2026-10-18');
    p5aEvidence($this->w, 1, ($this->concept)('first'), '2026-10-19', true);
    // Child 3: M1 keeps coming back; child 4 saw it once; child 2 chose M2's wrong number in a class check.
    p5aRecurring($this->w, 2, $m1, '2026-10-15', '2026-10-17');
    p5aObserve($this->w, 3, $m1, '2026-10-19');
    $check = p5aPublished($this->w, ['opens_on' => '2026-10-19', 'closes_on' => '2026-10-21']);
    p5AnswerFor(p5AttemptFor($check, $this->w['enrollments'][1]), p5aItems($check)[2], ['number_value' => 7, 'is_correct' => false]);

    $data = ($this->insights)()
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJsonStructure(['data' => P5CI_SHAPE])
        ->json('data');

    expect($data)->toMatchArray([
        'today' => '2026-10-20', 'data_since' => '2025-10-20', 'learning_paused' => false, 'curriculum_available' => true,
        'windows' => ['activity_days' => 14, 'misconception_days' => 28, 'stuck_spot_days' => 28],
        'stuck_spot_min_students' => 3,
    ])
        ->and($data['assignment']['id'])->toBe($this->w['assignment']->id);

    // Concepts: the two taught ones (the foundation concept has no evidence).
    expect(array_column(array_column($data['concepts'], 'concept'), 'learning_concept_id'))->toBe([($this->concept)('first'), ($this->concept)('second')])
        ->and($data['concepts'][0]['counts'])->toBe(['not_started' => 2, 'learning' => 0, 'provisional' => 1, 'mastered' => 0, 'struggling' => 1])
        ->and($data['concepts'][0]['struggling_ids'])->toBe([$e[0]])
        ->and($data['concepts'][0]['foundation_hint'])->toBeNull()
        ->and($data['concepts'][0]['topic']['lineage_id'])->toBe($this->w['outline']['topics'][0]->lineage_id)
        ->and($data['concepts'][1]['counts'])->toBe(['not_started' => 3, 'learning' => 0, 'provisional' => 0, 'mastered' => 0, 'struggling' => 1])
        ->and($data['concepts'][1]['foundation_hint']['concept']['learning_concept_id'])->toBe(($this->concept)('first'))
        ->and($data['concepts'][1]['foundation_hint']['students'])->toBe(1);

    // Misconceptions: M1 (one recurring, one seen) before M2 (in tests only).
    expect(array_column(array_column($data['misconceptions'], 'misconception'), 'learning_misconception_id'))->toBe([$m1->learning_misconception_id, $m2->learning_misconception_id])
        ->and($data['misconceptions'][0])->toMatchArray([
            'recurring_ids' => [$e[2]], 'seen_count' => 1, 'fading_count' => 0, 'in_tests_ids' => [], 'last_seen_on' => '2026-10-19', 'practice_available' => true,
        ])
        ->and($data['misconceptions'][1])->toMatchArray([
            'recurring_ids' => [], 'seen_count' => 0, 'fading_count' => 0, 'in_tests_ids' => [$e[1]], 'last_seen_on' => '2026-10-20', 'practice_available' => false,
        ])
        ->and($data['misconceptions'][0]['misconception']['teacher_tip'])->toBe('পরীক্ষামূলক শিক্ষক পরামর্শ');

    // Students in roll order: needs_help only for struggling or recurring.
    expect(array_map(fn (array $row): array => [$row['student']['enrollment_id'], $row['active_days'], $row['struggling_count'], $row['recurring_count'], $row['needs_help']], $data['students']))->toBe([
        [$e[0], 1, 2, 0, true],
        [$e[1], 1, 0, 0, false],
        [$e[2], 2, 0, 1, true],
        [$e[3], 1, 0, 0, false],
    ])
        ->and($data['students'][0]['struggling'])->toBe([['name' => 'পরীক্ষামূলক ধারণা', 'lang' => 'bn'], ['name' => 'পরীক্ষামূলক ধারণা', 'lang' => 'bn']])
        ->and($data['students'][2]['recurring'])->toBe([['learning_misconception_id' => $m1->learning_misconception_id, 'title' => 'পরীক্ষামূলক ভুল ক', 'lang' => 'bn']]);

    $audit = DB::table('audit_logs')->where('event', 'class_insights.viewed')->get();
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->subject_type)->toBe('instructor_assignment')
        ->and($audit[0]->subject_id)->toBe($this->w['assignment']->id)
        ->and(json_decode((string) $audit[0]->properties, true))->toEqual([
            'assignment_id' => $this->w['assignment']->id, 'class_section_id' => $this->w['section']->id, 'class_subject_id' => $this->w['classSubject']->id,
            'student_count' => 4, 'misconception_count' => 2, 'enrollment_ids' => $e,
        ]);
});

it('folds nothing recorded before class_insights was switched on, and moves data_since when it is switched on again', function () {
    p5FeatureAt($this->w['institute'], FeatureKey::ClassInsights, true, CarbonImmutable::parse('2026-10-16 00:30:00', 'Asia/Dhaka'));
    p5aStruggling($this->w, 0, ($this->concept)('first'), '2026-10-15');
    p5aRecurring($this->w, 1, $this->w['catalogue']['m1'], '2026-10-14', '2026-10-17');

    $data = ($this->insights)()->assertOk()->json('data');
    expect($data['data_since'])->toBe('2026-10-16')
        ->and($data['concepts'][0]['counts']['struggling'])->toBe(0)
        ->and($data['misconceptions'][0]['seen_count'])->toBe(1)
        ->and($data['misconceptions'][0]['recurring_ids'])->toBe([])
        ->and(array_column($data['students'], 'active_days'))->toBe([0, 1, 0, 0]);

    // Off, then on again today: only today's rows count.
    p5FeatureAt($this->w['institute'], FeatureKey::ClassInsights, false, now()->subHour());
    ($this->insights)()->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled')->assertJsonPath('feature', 'class_insights');
    p5FeatureAt($this->w['institute'], FeatureKey::ClassInsights, true, now());

    $data = ($this->insights)()->assertOk()->json('data');
    expect($data['data_since'])->toBe('2026-10-20')
        ->and($data['misconceptions'])->toBe([])
        ->and(array_column($data['students'], 'active_days'))->toBe([0, 0, 0, 0]);
});

it('never folds another class subject\'s learning, and follows the roster now', function () {
    $author = $this->w['author'];
    $maths = classSubjectFor($this->w['class'], $this->w['admin'], 'mathematics');
    $outline = publishedOutline(curriculumFor($author, 'mathematics'), $author, $this->w['reviewer'], 'p5m');
    $content = contentFor($outline['version']->curriculum, $author);
    $version = contentVersionFor($content, $outline['version'], $author, $outline['topics'][0], ['status' => ContentVersionStatus::Published], $this->w['reviewer']);
    contentConceptFor($version, $outline['concepts']['first']);
    $run = p5aRun($this->w, 0, '2026-10-18', [
        'class_subject_id' => $maths->id, 'subject_id' => $maths->subject_id, 'curriculum_id' => $outline['version']->curriculum_id,
        'curriculum_version_id' => $outline['version']->id, 'content_id' => $content->id, 'content_version_id' => $version->id,
    ]);
    evidenceFor($run, $outline['concepts']['first']->id, ['passed' => false, 'correct_count' => 0, 'to_state' => 'learning', 'local_date' => '2026-10-18', 'occurred_at' => p5aNoon('2026-10-18')]);
    evidenceFor($run, $outline['concepts']['first']->id, ['passed' => false, 'correct_count' => 0, 'to_state' => 'struggling', 'round_number' => 2, 'local_date' => '2026-10-18', 'occurred_at' => p5aNoon('2026-10-18')]);

    // A child who moved to another section leaves the roster at once.
    p5aStruggling($this->w, 3, ($this->concept)('first'), '2026-10-18');
    p5aMove($this->w['enrollments'][3], sectionFor($this->w['class'], $this->w['admin'], 'খ'), $this->w['admin']);

    $data = ($this->insights)()->assertOk()->json('data');
    expect($data['students'])->toHaveCount(3)
        ->and(array_column($data['students'], 'active_days'))->toBe([0, 0, 0])
        ->and($data['concepts'][0]['counts'])->toMatchArray(['not_started' => 3, 'struggling' => 0])
        ->and(str_contains((string) json_encode($data), $this->w['enrollments'][3]->id))->toBeFalse()
        ->and(json_decode((string) DB::table('audit_logs')->where('event', 'class_insights.viewed')->value('properties'), true)['student_count'])->toBe(3);
});

it('shows stuck spots only where at least three children tapped, with the content kind', function () {
    $m1 = $this->w['catalogue']['m1'];
    $practice = p5PracticeVersionFor($this->w, $m1);
    $practiceRun = [
        'kind' => 'practice', 'content_id' => $practice->content_id, 'content_version_id' => $practice->id,
        'focus_learning_concept_id' => $m1->learning_concept_id, 'focus_misconception_id' => $m1->learning_misconception_id, 'max_rounds' => 1,
    ];

    // The lesson: three children (five taps); the practice set: three children; another lesson: two children only.
    p5aConfusion($this->w, 0, '2026-10-18', 3);
    p5aConfusion($this->w, 1, '2026-10-18');
    p5aConfusion($this->w, 2, '2026-10-19');
    foreach ([0, 1, 3] as $index) {
        p5aConfusion($this->w, $index, '2026-10-19', 1, $practiceRun);
    }
    $other = contentFor($this->w['curriculum'], $this->w['author'], ContentAnchor::Topic, ContentKind::Lesson);
    $otherVersion = contentVersionFor($other, $this->w['curriculumVersion'], $this->w['author'], $this->w['outline']['topics'][1], ['status' => ContentVersionStatus::Published], $this->w['reviewer']);
    contentConceptFor($otherVersion, LearningConcept::query()->findOrFail(($this->concept)('second')));
    foreach ([0, 1] as $index) {
        p5aConfusion($this->w, $index, '2026-10-19', 4, ['content_id' => $other->id, 'content_version_id' => $otherVersion->id]);
    }

    $spots = ($this->insights)()->assertOk()->json('data.stuck_spots');
    expect(array_map(fn (array $spot): array => [$spot['content_id'], $spot['kind'], $spot['students'], $spot['taps']], $spots))->toBe([
        [$this->w['content']->id, 'lesson', 3, 5],
        [$practice->content_id, 'practice', 3, 3],
    ])
        ->and($spots[0]['lang'])->toBe('bn');
});

it('states the configured stuck-spot minimum and applies it', function () {
    config(['vth.analytics.stuck_spot_min_students' => 4]);
    p5aConfusion($this->w, 0, '2026-10-18', 3);
    p5aConfusion($this->w, 1, '2026-10-18');
    p5aConfusion($this->w, 2, '2026-10-19');

    // Three children tapped: below the tightened minimum, so nothing is listed, and the payload names the rule.
    $data = ($this->insights)()->assertOk()->json('data');
    expect($data['stuck_spot_min_students'])->toBe(4)->and($data['stuck_spots'])->toBe([]);
});

it('answers an empty view for a class subject without a published curriculum', function () {
    $maths = classSubjectFor($this->w['class'], $this->w['admin'], 'mathematics');
    $assignment = assignmentFor($this->w['section'], $maths, $this->w['instructorMembership'], $this->w['admin'], ['status' => InstructorAssignmentStatus::Active]);

    $data = p5aAsInstructor($this, $this->w)->getJson(institutePath($this->w['institute'], '/my-classes/'.$assignment->id.'/insights'))->assertOk()->json('data');
    expect($data)->toMatchArray(['curriculum_available' => false, 'concepts' => [], 'misconceptions' => [], 'stuck_spots' => []])
        ->and($data['students'])->toHaveCount(4);
});

it('refuses query keys, another instructor\'s assignment and a paused learning state is reported', function () {
    ($this->insights)()->assertOk();
    p5aAsInstructor($this, $this->w)->getJson(p5aPath($this->w, '/insights?sort=name'))->assertStatus(422)->assertJsonValidationErrors(['sort']);

    [$other] = instructorMember($this->w['institute'], '01977777788');
    actAs($this, $other)->getJson(p5aPath($this->w, '/insights'))->assertNotFound();

    p5FeatureAt($this->w['institute'], FeatureKey::Learning, false, now());
    ($this->insights)()->assertOk()->assertJsonPath('data.learning_paused', true);

    expect(DB::table('audit_logs')->where('event', 'class_insights.viewed')->count())->toBe(2);
});
