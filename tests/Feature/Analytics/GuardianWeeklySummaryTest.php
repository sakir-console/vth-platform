<?php

/*
| The guardian weekly summary (Phase 5, G1, spec §5.7, §8.2, D-219, D-235):
| rows of the link's institute only; Saturday–Friday weeks in Asia/Dhaka
| (this week to today and the three before; any other week 422); the week
| boundary at Friday 17:59:59Z / 18:00:00Z; states as of the week's end;
| a quiet week; future and rest days; `available` and `paused`;
| `staff_insights` exactly while `class_insights` is on at the link's
| institute; at most two returning mistakes with the learner title and the
| home tip only; class checks counted in `assessments_done`, never as study.
*/

require_once __DIR__.'/../Learning/PracticeHelpers.php';

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

const P5_WEEKLY_KEYS = [
    'available', 'paused' => ['learning', 'assessments'], 'learning_started', 'staff_insights', 'week' => ['start', 'end', 'is_current'],
    'weeks' => ['*' => ['start', 'end']], 'days' => ['*' => ['date', 'studied', 'rest', 'future']], 'days_studied', 'quiet',
    'lessons_finished', 'practice_done', 'assessments_done',
    'subjects' => ['*' => [
        'subject' => ['id', 'key', 'name', 'name_en'],
        'doing_well' => ['*' => ['name', 'lang']],
        'needs_help' => ['*' => ['name', 'lang']],
        'returning_mistakes' => ['*' => ['learner_title', 'guardian_tip', 'lang']],
        'improving' => ['*' => ['learner_title', 'lang']],
    ]],
];

function p5Weekly(TestCase $test, User $guardian, User $student, array $query = []): TestResponse
{
    actAs($test, $guardian);

    return $test->getJson('/api/v1/guardian/children/'.$student->id.'/weekly-summary'.($query === [] ? '' : '?'.http_build_query($query)));
}

beforeEach(function () {
    $this->travelTo('2026-10-20 06:00:00'); // Tuesday 12:00 in Dhaka; the week started on Saturday 17 October
    $this->world = p5LearnerWorld();
    $this->guardian = guardianUser();
    guardianLinkFor($this->guardian, $this->world['student'], $this->world['institute']);
});

it('answers the exact summary of this week', function () {
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->world['catalogue']['m1']->learning_misconception_id)->assertCreated()->json('data.id');
    p4Check($this, $this->world, $runId, 1)->assertOk();
    p5AnswerRound($this, $this->world, $runId)->assertJsonPath('data.run.status', 'completed');

    $response = p5Weekly($this, $this->guardian, $this->world['student'])->assertOk()
        ->assertHeader('Pragma', 'no-cache')
        ->assertExactJsonStructure(['data' => P5_WEEKLY_KEYS]);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $response->assertJsonPath('data.available', true)
        // Class checks were never switched on at this institute: not rolled out, so not "paused".
        ->assertJsonPath('data.paused', ['learning' => false, 'assessments' => false])
        ->assertJsonPath('data.learning_started', true)
        ->assertJsonPath('data.staff_insights', false)
        ->assertJsonPath('data.week', ['start' => '2026-10-17', 'end' => '2026-10-20', 'is_current' => true])
        ->assertJsonPath('data.weeks', [
            ['start' => '2026-10-17', 'end' => '2026-10-23'], ['start' => '2026-10-10', 'end' => '2026-10-16'],
            ['start' => '2026-10-03', 'end' => '2026-10-09'], ['start' => '2026-09-26', 'end' => '2026-10-02'],
        ])
        ->assertJsonPath('data.days', [
            ['date' => '2026-10-17', 'studied' => false, 'rest' => false, 'future' => false],
            ['date' => '2026-10-18', 'studied' => true, 'rest' => false, 'future' => false],
            ['date' => '2026-10-19', 'studied' => true, 'rest' => false, 'future' => false],
            ['date' => '2026-10-20', 'studied' => true, 'rest' => false, 'future' => false],
            ['date' => '2026-10-21', 'studied' => false, 'rest' => false, 'future' => true],
            ['date' => '2026-10-22', 'studied' => false, 'rest' => false, 'future' => true],
            ['date' => '2026-10-23', 'studied' => false, 'rest' => true, 'future' => true],
        ])
        ->assertJsonPath('data.days_studied', 3)
        ->assertJsonPath('data.quiet', false)
        ->assertJsonPath('data.lessons_finished', 1)
        ->assertJsonPath('data.practice_done', 1)
        ->assertJsonPath('data.assessments_done', 0)
        ->assertJsonPath('data.subjects.0.subject.id', $this->world['classSubject']->subject_id)
        ->assertJsonPath('data.subjects.0.needs_help', [])
        ->assertJsonPath('data.subjects.0.returning_mistakes', [['learner_title' => 'পরীক্ষামূলক অনুশীলন ক', 'guardian_tip' => 'পরীক্ষামূলক বাড়ির কাজ', 'lang' => 'bn']])
        ->assertJsonPath('data.subjects.0.improving', []);

    expect($response->json('data.subjects.0.doing_well.0.name'))->toBeString()
        // Never the staff title or the teacher's tip (D-228), never a key or an id of the catalogue.
        ->and($response->getContent())->not->toContain('পরীক্ষামূলক ভুল ক')->not->toContain('পরীক্ষামূলক শিক্ষক পরামর্শ')
        ->not->toContain($this->world['catalogue']['m1']->learning_misconception_id)->not->toContain('p5_m1');
});

it('shows an earlier week as of its end', function () {
    p5MakeRecurring($this, $this->world);

    p5Weekly($this, $this->guardian, $this->world['student'], ['week' => '2026-10-10'])->assertOk()
        ->assertJsonPath('data.week', ['start' => '2026-10-10', 'end' => '2026-10-16', 'is_current' => false])
        ->assertJsonPath('data.days_studied', 0)
        ->assertJsonPath('data.quiet', true)
        ->assertJsonPath('data.days.6', ['date' => '2026-10-16', 'studied' => false, 'rest' => true, 'future' => false])
        ->assertJsonPath('data.lessons_finished', 0)
        ->assertJsonPath('data.subjects.0.doing_well', [])
        ->assertJsonPath('data.subjects.0.returning_mistakes', []);
});

it('refuses a week that cannot be chosen and any other query key', function () {
    foreach (['2026-09-19', '2026-10-18', '2026-10-24', 'yesterday'] as $week) {
        p5Weekly($this, $this->guardian, $this->world['student'], ['week' => $week])->assertUnprocessable()->assertJsonValidationErrors(['week']);
    }

    p5Weekly($this, $this->guardian, $this->world['student'], ['week' => '2026-09-26'])->assertOk();
    p5Weekly($this, $this->guardian, $this->world['student'], ['sort' => 'name'])->assertUnprocessable()->assertJsonValidationErrors(['sort']);
    p5Weekly($this, $this->guardian, $this->world['student'], ['student_user_id' => $this->world['student']->id])->assertUnprocessable()->assertJsonValidationErrors(['student_user_id']);
});

it('starts a new week at Saturday 00:00 in Asia/Dhaka', function () {
    $this->travelTo('2026-10-23 17:59:59'); // Friday 23:59:59 in Dhaka
    p5Weekly($this, $this->guardian, $this->world['student'])->assertJsonPath('data.week.start', '2026-10-17')->assertJsonPath('data.week.end', '2026-10-23');

    $this->travelTo('2026-10-23 18:00:00'); // Saturday 00:00:00 in Dhaka
    p5Weekly($this, $this->guardian, $this->world['student'])->assertJsonPath('data.week', ['start' => '2026-10-24', 'end' => '2026-10-24', 'is_current' => true])
        ->assertJsonPath('data.weeks.1.start', '2026-10-17');
});

it('reports a quiet week, paused features and staff insights of the link institute', function () {
    p5Weekly($this, $this->guardian, $this->world['student'])->assertOk()
        ->assertJsonPath('data.quiet', true)
        ->assertJsonPath('data.days_studied', 0)
        ->assertJsonPath('data.staff_insights', false);

    setFeature($this->world['institute'], FeatureKey::ClassInsights, true, $this->world['admin']);
    setFeature($this->world['institute'], FeatureKey::Learning, false, $this->world['admin']);
    p5Weekly($this, $this->guardian, $this->world['student'])->assertOk()
        ->assertJsonPath('data.staff_insights', true)
        ->assertJsonPath('data.paused.learning', true)
        ->assertJsonPath('data.available', true);

    setFeature($this->world['institute'], FeatureKey::ClassInsights, false, $this->world['admin']);
    p5Weekly($this, $this->guardian, $this->world['student'])->assertJsonPath('data.staff_insights', false);
});

it('tells features never switched on at the link institute apart from paused ones', function () {
    // Learning never enabled there: nothing was paused, and the card shows that learning has not started.
    DB::table('institute_feature_states')->where('institute_id', $this->world['institute']->id)->where('feature_key', 'learning')->delete();
    p5Weekly($this, $this->guardian, $this->world['student'])->assertOk()
        ->assertJsonPath('data.learning_started', false)
        ->assertJsonPath('data.paused', ['learning' => false, 'assessments' => false]);

    // Class checks switched on and off again: paused.
    setFeature($this->world['institute'], FeatureKey::Assessments, true, $this->world['admin']);
    setFeature($this->world['institute'], FeatureKey::Assessments, false, $this->world['admin']);
    p5Weekly($this, $this->guardian, $this->world['student'])->assertOk()
        ->assertJsonPath('data.paused', ['learning' => false, 'assessments' => true]);
});

it('counts rows of the link institute only, and no subjects once the child left it', function () {
    p5MakeRecurring($this, $this->world);
    $elsewhere = p4Transfer($this->world);
    p5LessonDay($this, $elsewhere);

    $response = p5Weekly($this, $this->guardian, $this->world['student'])->assertOk()
        ->assertJsonPath('data.available', false)
        ->assertJsonPath('data.subjects', [])
        ->assertJsonPath('data.days_studied', 2)
        ->assertJsonPath('data.lessons_finished', 1);

    expect(collect($response->json('data.days'))->firstWhere('date', '2026-10-20')['studied'])->toBeFalse();
});

it('shows at most two returning mistakes and two improving ones', function () {
    config(['vth.analytics.guardian_mistakes_shown' => 1]);
    p5MakeRecurring($this, $this->world);

    p5Weekly($this, $this->guardian, $this->world['student'])->assertJsonCount(1, 'data.subjects.0.returning_mistakes');
});

it('answers 404 for a child the guardian has no verified link to', function () {
    $other = p5LearnerWorld('01811111179', '071799', 'sp5other', $this->world);

    p5Weekly($this, $this->guardian, $other['student'])->assertNotFound();
});

it('counts class checks in assessments_done and never as study', function () {
    $world = p5World(author: $this->world['author'], reviewer: $this->world['reviewer']);
    $guardian = guardianUser('01955555556');
    guardianLinkFor($guardian, $world['student'], $world['institute']);
    $questions = p5QuestionSetFor($world)['questions'];

    $inApp = p5AssessmentFor($world, ['status' => 'published']);
    foreach ($questions as $index => $question) {
        p5ItemFor($inApp, $question, $index + 1);
    }
    p5AttemptFor($inApp, $world['enrollment'], ['status' => 'submitted', 'submitted_at' => learningStamp(now())]);

    $paper = p5AssessmentFor($world, ['status' => 'published', 'delivery' => 'paper', 'title' => 'কাগজের যাচাই']);
    p5SheetFor($world, $paper, $world['enrollment']);

    p5Weekly($this, $guardian, $world['student'])->assertOk()
        ->assertJsonPath('data.assessments_done', 2)
        ->assertJsonPath('data.days_studied', 0)
        ->assertJsonPath('data.staff_insights', true)
        ->assertJsonPath('data.paused', ['learning' => false, 'assessments' => false]);
});
