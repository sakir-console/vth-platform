<?php

/*
| The guardian's learning card (Phase 4, spec §4.3, §6.11, §8.2 L15,
| D-157, D-196): the exact shape from data recorded at the link's
| institute only; the pinned combinations of `available` and `paused`;
| concept states folded from that institute's evidence only; stars and
| badges of the week earned there (at most three badges, and after a
| transfer only badges whose every qualifying fact was recorded there);
| no totals, streaks, answers or names of other children.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * A completed run of the world on a date with one evidence row per concept
 * (passed or not), as a check round writes them.
 *
 * @param  array<string, bool>  $results  concept id => passed
 */
function p4EvidenceRun(array $world, DateTimeInterface $at, array $results): LearningRun
{
    $run = p4CompletedRun($world, [], $at);
    $local = CarbonImmutable::instance($at)->setTimezone('Asia/Dhaka')->toDateString();

    foreach ($results as $conceptId => $passed) {
        evidenceFor($run, $conceptId, ['passed' => $passed, 'correct_count' => $passed ? 1 : 0, 'local_date' => $local, 'occurred_at' => learningStamp($at)]);
    }

    return $run;
}

function p4NameConcept(array $world, string $conceptId, string $name): void
{
    DB::table('curriculum_version_concept_translations as t')
        ->join('curriculum_version_concepts as c', 'c.id', '=', 't.curriculum_version_concept_id')
        ->where('c.learning_concept_id', $conceptId)
        ->update(['t.name' => $name]);
}

beforeEach(function () {
    $this->travelTo('2026-10-10 04:00:00'); // Saturday 10:00 in Dhaka
    $this->world = p4World();
    $this->concepts = $this->world['outline']['concepts'];
    p4Question($this->world['version'], 'choice', 1, $this->concepts['first']->id);
    contentConceptFor($this->world['version'], $this->concepts['foundation']);
    p4Question($this->world['version'], 'choice', 2, $this->concepts['foundation']->id);
    p4NameConcept($this->world, $this->concepts['first']->id, 'গুণের ধারণা');
    p4NameConcept($this->world, $this->concepts['second']->id, 'ভাগের ধারণা');
    p4NameConcept($this->world, $this->concepts['foundation']->id, 'গোনার ধারণা');
    $this->guardian = guardianUser();
    guardianLinkFor($this->guardian, $this->world['student'], $this->world['institute']);
});

it('answers the exact card from this institute\'s records', function () {
    $ids = [$this->concepts['first']->id, $this->concepts['second']->id, $this->concepts['foundation']->id];
    // first: passed on two dates → mastered; second: failed twice → struggling; foundation: failed once → learning, due.
    p4EvidenceRun($this->world, now()->subDays(2), [$ids[0] => true, $ids[2] => false]);
    $friday = p4EvidenceRun($this->world, now()->subDay(), [$ids[0] => true, $ids[1] => false]);
    $saturday = p4EvidenceRun($this->world, now(), [$ids[1] => false]);
    $old = p4CompletedRun($this->world, [], now()->subDays(8));
    starFor($old, 'lesson_finished', learningTestUlid('old'), ['amount' => 5, 'local_date' => '2026-10-02']);
    starFor($friday, 'lesson_finished', learningTestUlid('friday'), ['amount' => 3, 'local_date' => '2026-10-09']);
    starFor($saturday, 'lesson_finished', learningTestUlid('saturday'), ['amount' => 1, 'local_date' => '2026-10-10']);
    badgeFor($old, 'lessons_5', ['local_date' => '2026-10-02', 'occurred_at' => learningStamp(now()->subDays(8))]);
    badgeFor($friday, 'first_lesson', ['local_date' => '2026-10-09', 'occurred_at' => learningStamp(now()->subDay())]);
    badgeFor($friday, 'first_mastered', ['local_date' => '2026-10-09', 'occurred_at' => learningStamp(now()->subDay()->addSecond())]);
    badgeFor($saturday, 'streak_3', ['local_date' => '2026-10-10']);
    badgeFor($saturday, 'refreshers_5', ['local_date' => '2026-10-10', 'occurred_at' => learningStamp(now()->addSecond())]);

    $response = p4GuardianCard($this, $this->guardian, $this->world['student'])->assertOk()->assertHeader('Pragma', 'no-cache')->assertExactJsonStructure(['data' => [
        'available', 'paused',
        'week' => ['from', 'to', 'days' => ['*' => ['date', 'active']], 'active_days', 'lessons_finished'],
        'subjects' => ['*' => ['subject' => P4_SUBJECT, 'doing_well' => ['*' => ['name', 'lang']], 'needs_help' => ['*' => ['name', 'lang']], 'refreshers_waiting']],
        'rewards' => ['stars_week', 'badges_week' => ['*' => P4_BADGE]],
    ]]);

    $response->assertJsonPath('data.available', true)
        ->assertJsonPath('data.paused', false)
        ->assertJsonPath('data.week.from', '2026-10-04')
        ->assertJsonPath('data.week.to', '2026-10-10')
        ->assertJsonPath('data.week.days', [
            ['date' => '2026-10-04', 'active' => false], ['date' => '2026-10-05', 'active' => false], ['date' => '2026-10-06', 'active' => false],
            ['date' => '2026-10-07', 'active' => false], ['date' => '2026-10-08', 'active' => true], ['date' => '2026-10-09', 'active' => true],
            ['date' => '2026-10-10', 'active' => true],
        ])
        ->assertJsonPath('data.week.active_days', 3)
        ->assertJsonPath('data.week.lessons_finished', 1)
        ->assertJsonPath('data.subjects.0.subject.key', 'mathematics')
        ->assertJsonPath('data.subjects.0.doing_well', [['name' => 'গুণের ধারণা', 'lang' => 'bn']])
        ->assertJsonPath('data.subjects.0.needs_help', [['name' => 'ভাগের ধারণা', 'lang' => 'bn']])
        ->assertJsonPath('data.subjects.0.refreshers_waiting', 1)
        ->assertJsonPath('data.rewards.stars_week', 4)
        ->assertJsonPath('data.rewards.badges_week', [
            ['key' => 'refreshers_5', 'topic' => null, 'earned_on' => '2026-10-10'],
            ['key' => 'streak_3', 'topic' => null, 'earned_on' => '2026-10-10'],
            ['key' => 'first_mastered', 'topic' => null, 'earned_on' => '2026-10-09'],
        ]);

    $json = json_encode($response->json(), JSON_UNESCAPED_UNICODE);
    expect($json)->not->toContain('শিক্ষার্থী')->not->toContain('total')->not->toContain('streak"')->not->toContain('correct');
});

it('keeps every figure while learning is paused, and is not feature-gated', function () {
    p4EvidenceRun($this->world, now(), [$this->concepts['first']->id => true]);
    $before = p4GuardianCard($this, $this->guardian, $this->world['student'])->assertOk()->json('data');

    p4EnableLearning($this->world['institute'], $this->world['admin'], false);
    $paused = p4GuardianCard($this, $this->guardian, $this->world['student'])->assertOk()->assertJsonPath('data.paused', true)->json('data');

    expect([...$paused, 'paused' => false])->toBe($before);
    p4Home($this, $this->world)->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
});

it('shows the past week and no subjects when the child is no longer here, and folds only this institute\'s evidence', function () {
    $first = $this->concepts['first']->id;
    p4EvidenceRun($this->world, now()->subDays(2), [$first => true]);
    $b = p4Transfer($this->world);
    // Evidence at B masters the concept there; the card of A never sees it.
    p4EvidenceRun($b, now()->subDay(), [$first => true]);
    p4EvidenceRun($b, now(), [$first => true]);
    starFor(p4CompletedRun($b), 'lesson_finished', learningTestUlid('b'), ['amount' => 3]);

    p4GuardianCard($this, $this->guardian, $this->world['student'])->assertOk()
        ->assertJsonPath('data.available', false)
        ->assertJsonPath('data.subjects', [])
        ->assertJsonPath('data.week.active_days', 1)
        ->assertJsonPath('data.week.days.4.active', true)
        ->assertJsonPath('data.week.lessons_finished', 1)
        ->assertJsonPath('data.rewards.stars_week', 0);

    // A guardian verified at B sees B's figures only (two passes there: mastered).
    $guardianAtB = guardianUser('01944444444');
    guardianLinkFor($guardianAtB, $this->world['student'], $b['institute']);
    p4GuardianCard($this, $guardianAtB, $this->world['student'])->assertOk()
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.subjects.0.doing_well', [['name' => 'গুণের ধারণা', 'lang' => 'bn']])
        ->assertJsonPath('data.week.active_days', 2)
        ->assertJsonPath('data.rewards.stars_week', 3);
});

it('leaves out badges whose facts were recorded partly elsewhere after a transfer', function () {
    $first = $this->concepts['first']->id;
    p4EvidenceRun($this->world, now()->subDays(3), [$first => true]);
    p4EvidenceRun($this->world, now()->subDays(2), [$first => true]);
    $b = p4Transfer($this->world);
    $guardianAtB = guardianUser('01944444444');
    guardianLinkFor($guardianAtB, $this->world['student'], $b['institute']);
    $runAtB = p4CompletedRun($b);
    badgeFor($runAtB, 'lessons_5');
    badgeFor($runAtB, 'streak_3');
    badgeFor($runAtB, 'topic_mastered', ['instance_key' => $this->world['outline']['topics'][0]->lineage_id, 'curriculum_version_id' => $this->world['curriculumVersion']->id]);

    // The count, the streak and the topic all rest on A's history: nothing shows at B.
    p4GuardianCard($this, $guardianAtB, $this->world['student'])->assertOk()->assertJsonPath('data.rewards.badges_week', []);

    // Once the topic's concepts are mastered in B's own evidence, its badge shows; the count badges never do.
    p4EvidenceRun($b, now()->subDay(), [$first => true]);
    p4EvidenceRun($b, now(), [$first => true]);
    p4GuardianCard($this, $guardianAtB, $this->world['student'])->assertOk()
        ->assertJsonPath('data.rewards.badges_week', [['key' => 'topic_mastered', 'topic' => ['title' => 'পরীক্ষামূলক বিষয়', 'lang' => 'bn'], 'earned_on' => '2026-10-10']]);

    // A child who only ever learned at B sees every badge earned there.
    $other = p4World('01822222222', '012346', 'sp4only', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    $guardianOfOther = guardianUser('01933333333');
    guardianLinkFor($guardianOfOther, $other['student'], $other['institute']);
    badgeFor(p4CompletedRun($other), 'lessons_5');
    p4GuardianCard($this, $guardianOfOther, $other['student'])->assertOk()->assertJsonPath('data.rewards.badges_week.0.key', 'lessons_5');
});

it('answers 404 without a verified link, and for another child', function () {
    $pending = guardianUser('01944444444');
    guardianLinkFor($pending, $this->world['student'], $this->world['institute'], ['status' => GuardianLinkStatus::PendingVerification, 'verified_at' => null, 'verified_by_user_id' => null]);
    p4GuardianCard($this, $pending, $this->world['student'])->assertNotFound();

    $other = studentMemberOf($this->world['institute'], 'sp4other');
    p4GuardianCard($this, $this->guardian, $other)->assertNotFound();

    actAs($this, $this->world['student']);
    $this->getJson('/api/v1/guardian/children/'.$this->world['student']->id.'/learning')->assertNotFound();
});
