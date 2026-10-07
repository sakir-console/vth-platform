<?php

/*
| Stars, badges and streaks through the API (Phase 4, spec §6.14,
| D-193–D-195): every star rule, the exact `awards` order, count badges at
| their thresholds (seeded ledgers), the topic badge, the walk star written
| later by L13 kept out of the learn run's result, streaks with a rest day,
| and replays that write nothing.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Models\LearningRun;
use App\Modules\Learning\Support\RewardLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Wednesday 09:00 in Dhaka, frozen before the world is built: learner instants only move forward (D-170), so
    // the dated travels below must not start from a world stamped on the real clock.
    $this->travelTo('2026-10-07 03:00:00');
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
});

function p4Questions(array $world, int $count): void
{
    foreach (range(1, $count) as $position) {
        p4Question($world['version'], 'choice', $position, $world['outline']['concepts']['first']->id);
    }
}

/**
 * Seeds $count stars of a reason on raw completed runs of the world (with
 * the evidence rows the reason needs) and returns nothing.
 */
function p4SeedStars(array $world, string $reason, int $count): void
{
    foreach (range(1, $count) as $index) {
        $run = learningRunFor($world, ['status' => 'completed', 'outcome' => 'passed', 'ended_at' => learningStamp(now()->subDays(40)), 'ended_on' => now()->subDays(40)->toDateString(), 'round_number' => 1]);
        $state = ['local_date' => now()->subDays(40)->toDateString(), 'occurred_at' => learningStamp(now()->subDays(40)), 'amount' => 1];

        if ($reason === 'lesson_finished') {
            starFor($run, $reason, learningTestUlid('content'.$index), $state);
        } else {
            $concept = learningConceptFor('p4_seed_'.$reason.'_'.$index, $world['author']);
            $evidence = evidenceFor($run, $concept->id, ['to_state' => 'mastered']);
            starFor($run, $reason, $reason === 'review_passed' ? $run->id : $concept->id, [
                ...$state, 'learning_concept_evidence_id' => $evidence->id, 'learning_concept_id' => $concept->id, 'evidence_passed' => true,
            ]);
        }
    }
}

it('awards the answer star and the lesson star in order, once per lineage and content, ever', function () {
    p4Questions($this->world, 3);
    $this->travelTo('2026-10-07 04:00:00');
    $runId = p4OpenRound($this, $this->world);
    $questions = p4ShowRun($this, $this->world, $runId)->json('data.round.questions');

    p4Answer($this, $this->world, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk()
        ->assertJsonPath('data.rewards', ['stars' => 1, 'awards' => [['reason' => 'correct_answer', 'amount' => 1]], 'badges' => []]);
    p4Answer($this, $this->world, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertOk();
    $last = p4Answer($this, $this->world, $runId, $questions[2]['id'], p4AnswerFor($questions[2]))->assertOk()
        ->assertJsonPath('data.rewards.stars', 4)
        ->assertJsonPath('data.rewards.awards', [['reason' => 'correct_answer', 'amount' => 1], ['reason' => 'lesson_finished', 'amount' => 3]])
        ->assertJsonPath('data.rewards.badges', [['key' => 'first_lesson', 'topic' => null, 'earned_on' => '2026-10-07']]);

    $last->assertJsonPath('data.run.result.rewards.stars', 6)->assertJsonCount(4, 'data.run.result.rewards.awards');

    // The next day the same lesson, answered right as evidence, earns nothing again.
    $this->travelTo('2026-10-08 04:00:00');
    $again = p4OpenRound($this, $this->world);
    $done = p4AnswerRound($this, $this->world, $again)->assertJsonPath('data.run.outcome', 'passed');

    expect(DB::table('learning_responses')->where('learning_run_id', $again)->where('is_evidence', true)->count())->toBe(3);
    $done->assertJsonPath('data.run.result.rewards.awards', [['reason' => 'concept_mastered', 'amount' => 5]]);
    expect(DB::table('learning_star_events')->where('reason', 'correct_answer')->count())->toBe(3)
        ->and(DB::table('learning_star_events')->where('reason', 'lesson_finished')->count())->toBe(1);
});

it('awards only the lesson star when a non-evidence or a wrong answer closes a passed round', function () {
    p4Questions($this->world, 3);
    $runId = p4OpenRound($this, $this->world);
    p4AnswerRound($this, $this->world, $runId, [false, false, false])->assertJsonPath('data.run.status', 'explaining');
    p4Check($this, $this->world, $runId, 2)->assertOk();

    // Round 2 redraws lineages answered today: right, but not evidence.
    p4AnswerRound($this, $this->world, $runId)->assertJsonPath('data.run.outcome', 'passed')
        ->assertJsonPath('data.rewards.awards', [['reason' => 'lesson_finished', 'amount' => 3]]);

    $second = p4World('01822222222', '012346', 'sp4second', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    p4Questions($second, 3);
    $other = p4OpenRound($this, $second);
    p4AnswerRound($this, $second, $other, [true, true, false])->assertJsonPath('data.run.outcome', 'passed')
        ->assertJsonPath('data.question.answer.correct', false)
        ->assertJsonPath('data.rewards.awards', [['reason' => 'lesson_finished', 'amount' => 3]]);
});

it('awards the refresher star only for an evidence pass of its focus concept', function () {
    p4Questions($this->world, 3);
    $this->travelTo('2026-10-07 04:00:00');
    p4DueConcept($this->world, $this->concept);

    // A lesson run completed after the refresher drew its questions reveals them: the refresher's pass is not evidence.
    $review = p4StartReview($this, $this->world, $this->concept)->assertCreated()->json('data.id');
    p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world))->assertJsonPath('data.run.outcome', 'passed');
    p4AnswerRound($this, $this->world, $review)->assertJsonPath('data.run.outcome', 'passed')
        ->assertJsonPath('data.rewards', ['stars' => 0, 'awards' => [], 'badges' => []]);
    expect(DB::table('learning_star_events')->where('reason', 'review_passed')->count())->toBe(0);

    // On a later day an evidence pass of the refresher earns it.
    $third = p4World('01833333333', '012347', 'sp4third', $this->world['author'], $this->world['reviewer'], $this->world['outline']);
    p4Questions($third, 3);
    p4DueConcept($third, $this->concept);
    $run = p4StartReview($this, $third, $this->concept)->assertCreated()->json('data.id');
    p4AnswerRound($this, $third, $run)->assertJsonPath('data.run.outcome', 'passed')
        ->assertJsonPath('data.rewards.awards', [['reason' => 'correct_answer', 'amount' => 1], ['reason' => 'review_passed', 'amount' => 2]]);

    $star = DB::table('learning_star_events')->where('reason', 'review_passed')->first();
    expect($star->award_ref)->toBe($run)
        ->and($star->learning_concept_evidence_id)->toBe(DB::table('learning_concept_evidence')->where('learning_run_id', $run)->value('id'));
});

it('awards the mastery star and the topic badge on the later-date confirmation only, never twice', function () {
    p4Questions($this->world, 5);
    $this->travelTo('2026-10-07 04:00:00');
    p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world));
    expect(DB::table('learning_star_events')->where('reason', 'concept_mastered')->count())->toBe(0);

    $this->travelTo('2026-10-08 04:00:00');
    $review = p4StartReview($this, $this->world, $this->concept)->assertCreated()->json('data.id');
    $done = p4AnswerRound($this, $this->world, $review);

    $awards = array_column($done->json('data.rewards.awards'), 'reason');
    expect($awards)->toContain('concept_mastered')->toContain('review_passed')
        ->and(array_slice($awards, -2))->toBe(['review_passed', 'concept_mastered']);
    $badges = collect($done->json('data.rewards.badges'))->keyBy('key');
    expect($badges->keys()->all())->toBe(['first_mastered', 'topic_mastered'])
        ->and($badges['topic_mastered']['topic'])->toBe(['title' => 'পরীক্ষামূলক বিষয়', 'lang' => 'bn']);
    expect(DB::table('learning_badge_awards')->where('badge_key', 'topic_mastered')->value('instance_key'))->toBe($this->world['outline']['topics'][0]->lineage_id);

    // Lost on day 3, regained on day 4: no second mastery star or topic badge.
    $this->travelTo('2026-10-09 04:00:00');
    p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world), [false, false, false]);
    expect(DB::table('learning_concept_mastery')->value('state'))->toBe('provisional');
    $this->travelTo('2026-10-10 04:00:00');
    $again = p4StartReview($this, $this->world, $this->concept)->assertCreated()->json('data.id');
    p4AnswerRound($this, $this->world, $again);

    expect(DB::table('learning_concept_mastery')->value('state'))->toBe('mastered')
        ->and(DB::table('learning_star_events')->where('reason', 'concept_mastered')->count())->toBe(1)
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'topic_mastered')->count())->toBe(1);
});

it('awards count badges exactly at their thresholds', function () {
    p4Questions($this->world, 3);
    p4SeedStars($this->world, 'lesson_finished', 4);
    badgeFor(LearningRun::query()->firstOrFail(), 'first_lesson');

    p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world))
        ->assertJsonPath('data.rewards.badges.0.key', 'lessons_5')
        ->assertJsonCount(1, 'data.rewards.badges');
});

it('awards lessons_20, mastered_10 and refreshers_5 at their thresholds', function (string $reason, string $badge, int $seeded) {
    p4Questions($this->world, 5);
    $this->travelTo('2026-10-07 04:00:00');
    p4SeedStars($this->world, $reason, $seeded);

    if ($reason === 'lesson_finished') {
        p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world));
    } else {
        p4AnswerRound($this, $this->world, p4OpenRound($this, $this->world));
        $this->travelTo('2026-10-08 04:00:00');
        p4AnswerRound($this, $this->world, p4StartReview($this, $this->world, $this->concept)->assertCreated()->json('data.id'));
    }

    expect(DB::table('learning_badge_awards')->where('badge_key', $badge)->count())->toBe(1);
})->with([
    'lessons_20' => ['lesson_finished', 'lessons_20', 19],
    'mastered_10' => ['concept_mastered', 'mastered_10', 9],
    'refreshers_5' => ['review_passed', 'refreshers_5', 4],
]);

it('writes the walk star on the latest learn run without changing that run\'s result, once per root', function () {
    $this->travelTo('2026-10-07 04:00:00');
    $root = $this->world['outline']['concepts']['second']->id;
    $walk = remediationFor($this->world);
    $learn = learningRunFor($this->world, [
        'learning_remediation_id' => $walk->id, 'focus_learning_concept_id' => $this->concept, 'status' => 'completed', 'outcome' => 'passed',
        'ended_at' => learningStamp(), 'ended_on' => now()->toDateString(), 'round_number' => 1,
    ]);
    DB::table('learning_remediation_steps')->insert([
        'id' => newUlid(), 'learning_remediation_id' => $walk->id, 'student_user_id' => $learn->student_user_id, 'subject_id' => $learn->subject_id,
        'curriculum_version_id' => $learn->curriculum_version_id, 'seq' => 1, 'learning_concept_id' => $this->concept, 'depth' => 1,
        'outcome' => 'learn_passed', 'learning_run_id' => $learn->id, 'occurred_at' => learningStamp(),
    ]);
    DB::table('learning_remediations')->where('id', $walk->id)->update([
        'status' => 'resolved', 'resolution' => 'foundation_fixed', 'ended_at' => learningStamp(), 'current_learning_concept_id' => null,
        'current_action' => null, 'current_depth' => null, 'current_attempt' => null,
    ]);

    $before = p4ShowRun($this, $this->world, $learn->id)->assertOk()->json('data.result.rewards');
    $this->travelTo('2026-10-07 04:00:01');
    app(RewardLedger::class)->afterWalkResolved(LearningRemediation::query()->findOrFail($walk->id), CarbonImmutable::now());

    expect(p4ShowRun($this, $this->world, $learn->id)->json('data.result.rewards'))->toBe($before);
    $star = DB::table('learning_star_events')->where('reason', 'foundation_fixed')->first();
    expect($star->award_ref)->toBe($root)->and($star->learning_run_id)->toBe($learn->id)
        ->and(DB::table('learning_badge_awards')->where('badge_key', 'foundation_fixed')->count())->toBe(1);
    p4AsStudent($this, $this->world);
    $this->getJson(p4Path($this->world, '/rewards'))->assertOk()->assertJsonPath('data.stars.total', 3);

    app(RewardLedger::class)->afterWalkResolved(LearningRemediation::query()->findOrFail($walk->id), CarbonImmutable::now()->addSecond());
    expect(DB::table('learning_star_events')->where('reason', 'foundation_fixed')->count())->toBe(1);
});

it('awards streak_3 on the first answer of Saturday after Wednesday and Thursday, with Friday a rest day', function () {
    p4Questions($this->world, 3);
    $answerOne = function (): array {
        $runId = p4StartLesson($this, $this->world)->json('data.id');
        $state = p4ShowRun($this, $this->world, $runId)->json('data');

        if ($state['status'] === 'explaining') {
            $state = p4Check($this, $this->world, $runId, $state['rounds_used'] + 1)->assertOk()->json('data');
        }

        $open = collect($state['round']['questions'])->firstWhere('answer', null);

        return p4Answer($this, $this->world, $runId, $open['id'], p4AnswerFor($open))->assertOk()->json('data.rewards');
    };

    $this->travelTo('2026-10-07 04:00:00'); // Wednesday in Dhaka
    $answerOne();
    $this->travelTo('2026-10-08 04:00:00'); // Thursday
    $answerOne();
    $this->travelTo('2026-10-10 04:00:00'); // Saturday
    $rewards = $answerOne();
    expect(array_column($rewards['badges'], 'key'))->toBe(['streak_3']);

    $this->travelTo('2026-10-10 05:00:00');
    expect(array_column($answerOne()['badges'], 'key'))->toBe([]);

    $this->travelTo('2026-10-12 04:00:00'); // Monday, after a Sunday without study
    $answerOne();
    p4AsStudent($this, $this->world);
    $this->getJson(p4Path($this->world, '/rewards'))->assertOk()
        ->assertJsonPath('data.streak.current', 1)
        ->assertJsonPath('data.streak.best', 3)
        ->assertJsonPath('data.streak.studied_today', true);
});

it('returns the same rewards on a replay of a rewarded answer and writes nothing', function () {
    p4Questions($this->world, 3);
    $runId = p4OpenRound($this, $this->world);
    $questions = p4ShowRun($this, $this->world, $runId)->json('data.round.questions');
    p4Answer($this, $this->world, $runId, $questions[0]['id'], p4AnswerFor($questions[0]))->assertOk();
    p4Answer($this, $this->world, $runId, $questions[1]['id'], p4AnswerFor($questions[1]))->assertOk();
    $key = learningKey();
    $first = p4Answer($this, $this->world, $runId, $questions[2]['id'], p4AnswerFor($questions[2]), $key)->assertOk()->json('data');
    $counts = [DB::table('learning_star_events')->count(), DB::table('learning_badge_awards')->count(), DB::table('learning_responses')->count()];

    $replay = p4Answer($this, $this->world, $runId, $questions[2]['id'], p4AnswerFor($questions[2]), $key)->assertOk()->assertHeader('Idempotent-Replayed', 'true')->json('data');

    expect($replay['rewards'])->toBe($first['rewards'])
        ->and([DB::table('learning_star_events')->count(), DB::table('learning_badge_awards')->count(), DB::table('learning_responses')->count()])->toBe($counts);
});

it('pays lesson_finished for a walk\'s learn run and foundation_fixed when its walk resolves, once per root', function () {
    p4Questions($this->world, 3);
    // Stand-in for the B6 walk step (AdvanceRemediation, resolved lazily by ApplyRoundOutcome):
    // a passed learn run fixes the foundation at the run's own instant.
    app()->bind('App\Modules\Learning\Actions\AdvanceRemediation', fn () => new class
    {
        public function afterRun(LearningRun $run): void
        {
            if ($run->outcome?->value === 'passed') {
                DB::table('learning_remediations')->where('id', $run->learning_remediation_id)->update([
                    'status' => 'resolved', 'resolution' => 'foundation_fixed', 'ended_at' => $run->ended_at->format('Y-m-d H:i:s.u'),
                    'current_learning_concept_id' => null, 'current_action' => null, 'current_depth' => null, 'current_attempt' => null,
                ]);
            }
        }
    });
    $learnRun = function (): string {
        $walk = remediationFor($this->world, ['start_key' => learningKey()]);
        $run = learningRunFor($this->world, ['learning_remediation_id' => $walk->id, 'focus_learning_concept_id' => $this->concept, 'start_key' => learningKey()]);
        p4Check($this, $this->world, $run->id, 1)->assertOk();

        return $run->id;
    };

    $this->travelTo('2026-10-07 04:00:00');
    $first = $learnRun();
    p4AnswerRound($this, $this->world, $first)
        ->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.remediation_id', DB::table('learning_runs')->where('id', $first)->value('learning_remediation_id'))
        ->assertJsonPath('data.rewards.awards', [
            ['reason' => 'correct_answer', 'amount' => 1], ['reason' => 'lesson_finished', 'amount' => 3], ['reason' => 'foundation_fixed', 'amount' => 3],
        ])
        ->assertJsonPath('data.rewards.badges', [
            ['key' => 'first_lesson', 'topic' => null, 'earned_on' => '2026-10-07'],
            ['key' => 'foundation_fixed', 'topic' => null, 'earned_on' => '2026-10-07'],
        ]);

    // The lesson finished inside the walk counts as a finished lesson.
    p4Home($this, $this->world)->assertJsonPath('data.subjects.0.lessons_finished', 1);

    // A later walk for the same root, fixed on another day: neither star again.
    $this->travelTo('2026-10-09 04:00:00');
    $second = $learnRun();
    p4AnswerRound($this, $this->world, $second)->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.result.rewards.awards', [['reason' => 'concept_mastered', 'amount' => 5]]);
    expect(DB::table('learning_star_events')->where('reason', 'foundation_fixed')->count())->toBe(1)
        ->and(DB::table('learning_star_events')->where('reason', 'lesson_finished')->count())->toBe(1)
        ->and(DB::table('learning_remediations')->where('status', 'resolved')->count())->toBe(2);
});
