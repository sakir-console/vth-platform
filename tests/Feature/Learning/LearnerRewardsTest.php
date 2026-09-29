<?php

/*
| The child's own rewards page (Phase 4, spec §6.14, §8.2 L16, §9.1
| LearnerRewards, D-193…D-196): the exact shape; totals and badges global
| to the child (stars earned at an earlier institute count); this week and
| the streak days over Asia/Dhaka dates with rest days; at most 20 recent
| stars without answers; the badges still to earn in catalogue order; a
| topic badge named by its stored version's topic title; 200 without a
| current class; nobody else's rows.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Academic\Enums\EnrollmentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p4World();
});

it('answers the exact LearnerRewards shape over Asia/Dhaka dates with a rest day', function () {
    $this->travelTo('2026-10-10 04:00:00'); // Saturday 10:00 in Dhaka
    $wednesday = p4CompletedRun($this->world, [], now()->subDays(3));
    p4CompletedRun($this->world, [], now()->subDays(2));
    $saturday = p4CompletedRun($this->world);
    $old = p4CompletedRun($this->world, [], now()->subDays(8));
    starFor($old, 'lesson_finished', learningTestUlid('old'), ['amount' => 5, 'local_date' => '2026-10-02', 'occurred_at' => learningStamp(now()->subDays(8))]);
    starFor($wednesday, 'lesson_finished', learningTestUlid('wednesday'), ['amount' => 3, 'local_date' => '2026-10-07', 'occurred_at' => learningStamp(now()->subDays(3))]);
    starFor($saturday, 'lesson_finished', learningTestUlid('saturday'), ['amount' => 3, 'local_date' => '2026-10-10']);
    badgeFor($wednesday, 'first_lesson', ['local_date' => '2026-10-07', 'occurred_at' => learningStamp(now()->subDays(3))]);
    badgeFor($saturday, 'topic_mastered', ['local_date' => '2026-10-10', 'instance_key' => $this->world['outline']['topics'][0]->lineage_id, 'curriculum_version_id' => $this->world['curriculumVersion']->id]);

    $response = p4Rewards($this, $this->world)->assertOk()->assertHeader('Pragma', 'no-cache')->assertExactJsonStructure(['data' => [
        'today',
        'stars' => ['total', 'this_week', 'recent' => ['*' => ['reason', 'amount', 'date']]],
        'streak' => ['current', 'best', 'studied_today', 'days' => ['*' => ['date', 'studied', 'rest']]],
        'badges' => ['*' => P4_BADGE],
        'next_badges',
    ]]);

    $response->assertJsonPath('data.today', '2026-10-10')
        ->assertJsonPath('data.stars.total', 11)
        ->assertJsonPath('data.stars.this_week', 6)
        ->assertJsonPath('data.stars.recent', [
            ['reason' => 'lesson_finished', 'amount' => 3, 'date' => '2026-10-10'],
            ['reason' => 'lesson_finished', 'amount' => 3, 'date' => '2026-10-07'],
            ['reason' => 'lesson_finished', 'amount' => 5, 'date' => '2026-10-02'],
        ])
        ->assertJsonPath('data.streak.current', 3)
        ->assertJsonPath('data.streak.best', 3)
        ->assertJsonPath('data.streak.studied_today', true)
        ->assertJsonPath('data.streak.days', [
            ['date' => '2026-10-04', 'studied' => false, 'rest' => false],
            ['date' => '2026-10-05', 'studied' => false, 'rest' => false],
            ['date' => '2026-10-06', 'studied' => false, 'rest' => false],
            ['date' => '2026-10-07', 'studied' => true, 'rest' => false],
            ['date' => '2026-10-08', 'studied' => true, 'rest' => false],
            ['date' => '2026-10-09', 'studied' => false, 'rest' => true],
            ['date' => '2026-10-10', 'studied' => true, 'rest' => false],
        ])
        ->assertJsonPath('data.badges', [
            ['key' => 'topic_mastered', 'topic' => ['title' => 'পরীক্ষামূলক বিষয়', 'lang' => 'bn'], 'earned_on' => '2026-10-10'],
            ['key' => 'first_lesson', 'topic' => null, 'earned_on' => '2026-10-07'],
        ])
        ->assertJsonPath('data.next_badges', ['lessons_5', 'lessons_20', 'first_mastered', 'mastered_10', 'foundation_fixed', 'refreshers_5', 'streak_3', 'streak_7', 'streak_30']);

    // The home's summary agrees.
    p4Home($this, $this->world)->assertJsonPath('data.rewards', ['stars_total' => 11, 'streak' => 3, 'studied_today' => true]);

    // Sunday before studying: the streak holds, today is not studied yet.
    $this->travelTo('2026-10-11 04:00:00');
    p4Rewards($this, $this->world)->assertJsonPath('data.streak.current', 3)->assertJsonPath('data.streak.studied_today', false)
        ->assertJsonPath('data.stars.this_week', 6);
});

it('names a topic badge by the topic title of its stored curriculum version', function () {
    $run = p4CompletedRun($this->world);
    $lineage = $this->world['outline']['topics'][0]->lineage_id;
    badgeFor($run, 'topic_mastered', ['instance_key' => $lineage, 'curriculum_version_id' => $this->world['curriculumVersion']->id]);
    $next = republishOutline($this->world['curriculum'], $this->world['author'], $this->world['reviewer']);
    DB::table('curriculum_topic_translations')->where('curriculum_topic_id', $next['topics'][$lineage]->id)->update(['title' => 'নতুন সংস্করণের নাম']);

    p4Rewards($this, $this->world)->assertOk()->assertJsonPath('data.badges.0.topic', ['title' => 'পরীক্ষামূলক বিষয়', 'lang' => 'bn']);
});

it('shows at most 20 recent stars, newest first, without answers', function () {
    foreach (range(1, 22) as $index) {
        $run = p4CompletedRun($this->world, [], now()->subMinutes(30 - $index));
        starFor($run, 'lesson_finished', learningTestUlid('recent'.$index), ['amount' => 1 + $index % 5, 'occurred_at' => learningStamp(now()->subMinutes(30 - $index))]);
    }

    $recent = p4Rewards($this, $this->world)->assertOk()->assertJsonPath('data.stars.total', array_sum(array_map(fn (int $index): int => 1 + $index % 5, range(1, 22))))->json('data.stars.recent');

    expect($recent)->toHaveCount(20)
        ->and(array_column($recent, 'amount'))->toBe(array_map(fn (int $index): int => 1 + $index % 5, range(22, 3)))
        ->and(array_unique(array_map('array_keys', $recent), SORT_REGULAR))->toBe([['reason', 'amount', 'date']]);
});

it('counts the child\'s stars and badges across institutes, without a current class, and never anyone else\'s', function () {
    $atA = p4CompletedRun($this->world);
    starFor($atA, 'lesson_finished', learningTestUlid('a'), ['amount' => 3]);
    badgeFor($atA, 'first_lesson');

    $classmate = studentMemberOf($this->world['institute'], 'sp4classmate');
    enrollmentFor($this->world['section'], membershipOf($classmate, $this->world['institute']), $this->world['admin'], ['status' => EnrollmentStatus::Active]);
    learnerFor($classmate);
    $theirs = p4CompletedRun([...$this->world, 'student' => $classmate, 'enrollment' => DB::table('student_enrollments')->where('student_user_id', $classmate->id)->first()]);
    starFor($theirs, 'lesson_finished', learningTestUlid('theirs'), ['amount' => 5]);
    badgeFor($theirs, 'lessons_5');

    $atB = p4Transfer($this->world);
    p4Rewards($this, $atB)->assertOk()
        ->assertJsonPath('data.stars.total', 3)
        ->assertJsonPath('data.badges.0.key', 'first_lesson')
        ->assertJsonCount(1, 'data.badges');
    p4Home($this, $atB)->assertJsonPath('data.rewards.stars_total', 3);

    // At A there is no current class any more: still the child's own rewards.
    p4Rewards($this, $this->world)->assertOk()->assertJsonPath('data.stars.total', 3);
    p4Home($this, $this->world)->assertOk()->assertJsonPath('data.current_class', null)->assertJsonPath('data.rewards.stars_total', 3);
});
