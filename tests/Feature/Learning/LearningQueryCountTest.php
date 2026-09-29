<?php

/*
| Query counts of the learner reads (Phase 4, spec §6.4, §6.9, §11.1): the
| home (L1), the subject page (L2) and the rewards page (L16) run the same
| number of queries with one placed lesson, run and award as with five.
*/

require_once __DIR__.'/LearnerHelpers.php';

use App\Modules\Content\Enums\ContentKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * The number of queries of one request.
 *
 * @param  callable(): TestResponse  $request
 */
function p4QueriesOf(callable $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request()->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * One more placed lesson with a question, a completed run on it with its
 * evidence and its star, an open run on it, and one more badge.
 */
function p4GrowLearning(array $world, int $index): void
{
    $first = $world['outline']['concepts']['first'];
    $lesson = p4Content($world, ContentKind::Lesson, $world['outline']['topics'][$index % 2], [$first], [], 'পাঠ '.$index);
    p4Question($lesson['version'], 'choice', 1, $first->id, ['prompt' => 'প্রশ্ন গণনা '.$index]);
    $state = ['content_id' => $lesson['content']->id, 'content_version_id' => $lesson['version']->id];
    $run = p4CompletedRun($world, $state, now()->subMinutes(20 - $index));
    evidenceFor($run, $first->id, ['passed' => $index % 2 === 0, 'occurred_at' => learningStamp(now()->subMinutes(20 - $index))]);
    starFor($run, 'lesson_finished', $lesson['content']->id, ['amount' => 3]);
    badgeFor($run, ['first_lesson', 'lessons_5', 'lessons_20', 'first_mastered', 'mastered_10'][$index]);
    learningRunFor($world, [...$state, 'start_key' => learningKey(), 'last_activity_at' => learningStamp(now()->subMinutes(10 - $index))]);
}

it('runs a fixed number of queries on the home, the subject page and the rewards page', function () {
    $world = p4World();
    $first = $world['outline']['concepts']['first'];
    p4Question($world['version'], 'choice', 1, $first->id);
    p4DueConcept($world, $first->id);
    p4DueConcept($world, $world['outline']['concepts']['second']->id, 'struggling');
    $walkRun = p4CompletedRun($world);
    badgeFor($walkRun, 'topic_mastered', ['instance_key' => $world['outline']['topics'][0]->lineage_id, 'curriculum_version_id' => $world['curriculumVersion']->id]);
    p4GrowLearning($world, 0);

    $requests = [
        'home' => fn (): TestResponse => p4Home($this, $world),
        'subject' => fn (): TestResponse => p4Subject($this, $world),
        'rewards' => fn (): TestResponse => p4Rewards($this, $world),
    ];

    foreach ($requests as $request) {
        $request()->assertOk();
    }

    $one = array_map(fn (callable $request): int => p4QueriesOf($request), $requests);

    foreach (range(1, 4) as $index) {
        p4GrowLearning($world, $index);
    }

    $five = array_map(fn (callable $request): int => p4QueriesOf($request), $requests);

    p4Home($this, $world)->assertJsonPath('data.subjects.0.lessons_finished', 6)->assertJsonPath('data.foundation_offers.0.concept.learning_concept_id', $world['outline']['concepts']['second']->id);
    p4Rewards($this, $world)->assertJsonCount(6, 'data.badges');
    expect($five)->toBe($one)
        ->and(min($one))->toBeGreaterThan(5);
});
