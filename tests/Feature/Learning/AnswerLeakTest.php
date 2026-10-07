<?php

/*
| No answer leaks to a learner or a guardian (Phase 4, spec §6.4, §6.5,
| §11.1, §11.3, D-147, D-154, D-155): the shared leak predicate over exact
| paths (p4LeakViolations, the mirror of the browser's assertNoLeak) on
| every learner and guardian response before, between and after answers in
| both locales; a value scan for option, item and question ids and
| lineages; nothing revealed the next day; two open runs over the same
| lineages (the draw goes around the waiting ones, the review withholds
| them, a later answer is not evidence); unusable open runs withhold
| nothing. Phase 5: practice runs and offers, and the three staff-side
| snapshot keys (option learning_misconception_id, wrong_numbers,
| practice_target) never reach a learner.
*/

require_once __DIR__.'/PracticeHelpers.php';

use App\Modules\Learning\Support\LearnerClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * The leak predicate of spec §11.3 over one JSON body, by exact property
 * names at exact paths (`$..x` = a property named exactly x at any depth,
 * `*` = any list element). Returns the violations, empty when none.
 *
 * @param  array<mixed>  $json
 * @return list<string>
 */
function p4LeakViolations(array $json): array
{
    $allowed = [
        'is_correct' => ['/(^|\.)review\.\*\.options\.\*\.is_correct$/'],
        'correct_number' => ['/(^|\.)review\.\*\.correct_number$/'],
        'correct_items' => ['/(^|\.)review\.\*\.correct_items$/'],
        'explanation' => ['/(^|\.)review\.\*\.explanation$/'],
        'feedback' => ['/(^|\.)question\.answer\.feedback$/', '/(^|\.)round\.questions\.\*\.answer\.feedback$/', '/(^|\.)review\.\*\.correct_items\.\*\.feedback$/'],
        'match_text' => ['/(^|\.)review\.\*\.correct_items\.\*\.match_text$/'],
        'number_answer' => [],
        'hint' => [],
        'option_id' => [],
        'item_id' => [],
        // Phase 5 (spec §5.2): the staff-side link keys never reach a learner; a misconception only by its learner title.
        'wrong_numbers' => [],
        'practice_target' => [],
        'learning_misconception_id' => ['/(^|\.)focus_misconception\.learning_misconception_id$/', '/(^|\.)misconception\.learning_misconception_id$/'],
    ];
    $shown = ['/(^|\.)(round\.questions\.\*|question)\.(options|items)\.\*$/', '/(^|\.)(round\.questions\.\*|question)\.pairs\.(left|right)\.\*$/'];
    $today = LearnerClock::today();
    $violations = [];

    $walk = function (mixed $node, string $path) use (&$walk, &$violations, $allowed, $shown, $today): void {
        if (! is_array($node)) {
            return;
        }

        $list = array_is_list($node) && $node !== [];

        if (! $list && $path !== '') {
            foreach ($shown as $pattern) {
                if (preg_match($pattern, $path) === 1 && array_keys($node) !== ['key', 'text']) {
                    $violations[] = "{$path} has keys ".implode(',', array_keys($node));
                }
            }
        }

        if (! $list && array_key_exists('review', $node) && is_array($node['review']) && $node['review'] !== []) {
            if (($node['status'] ?? null) !== 'completed' || ! in_array($node['kind'] ?? null, ['lesson', 'review', 'practice'], true)) {
                $violations[] = "{$path}.review on a run that is not a completed lesson or review";
            } elseif (! is_string($node['ended_at'] ?? null) || LearnerClock::dateOf(CarbonImmutable::parse($node['ended_at']), 'Asia/Dhaka') !== $today) {
                $violations[] = "{$path}.review after the date the run ended";
            }
        }

        if (! $list && ($node['kind'] ?? null) === 'probe' && ($node['review'] ?? []) !== []) {
            $violations[] = "{$path}.review on a probe";
        }

        foreach ($node as $key => $value) {
            $here = $path === '' ? (string) ($list ? '*' : $key) : $path.'.'.($list ? '*' : $key);

            if (! $list && isset($allowed[$key]) && ! collect($allowed[$key])->contains(fn (string $pattern): bool => preg_match($pattern, $here) === 1)) {
                $violations[] = "{$here} is not allowed";
            }

            if (! $list && $key === 'document_sha256' && $value !== null) {
                $violations[] = "{$here} is not null";
            }

            $walk($value, $here);
        }
    };

    $walk($json, '');

    return $violations;
}

/**
 * Every id and lineage of the world's check questions, options and items,
 * none of which may reach a learner or a guardian.
 *
 * @return list<string>
 */
function p4HiddenIds(): array
{
    return array_values(array_unique(array_map('strval', [
        ...DB::table('content_check_questions')->pluck('id')->all(),
        ...DB::table('content_check_questions')->pluck('lineage_id')->all(),
        ...DB::table('content_check_options')->pluck('id')->all(),
        ...DB::table('content_check_options')->pluck('lineage_id')->all(),
        ...DB::table('content_check_items')->pluck('id')->all(),
        ...DB::table('content_check_items')->pluck('lineage_id')->all(),
    ])));
}

/**
 * Asserts the predicate and the value scan on a response and returns it.
 */
function p4NoLeak(TestResponse $response): TestResponse
{
    $json = $response->json();
    expect(p4LeakViolations($json))->toBe([]);
    $body = json_encode($json, JSON_UNESCAPED_UNICODE);

    foreach (p4HiddenIds() as $id) {
        expect(str_contains($body, $id))->toBeFalse('A hidden id reached the body: '.$id);
    }

    return $response;
}

beforeEach(function () {
    // Wednesday 09:00 in Dhaka, frozen before the world is built: learner instants only move forward (D-170), so
    // the dated travels below must not start from a world stamped on the real clock.
    $this->travelTo('2026-10-07 03:00:00');
    $this->world = p4World();
    $this->concept = $this->world['outline']['concepts']['first']->id;
    p4Paragraph($this->world['version'], 'simpler_words', 1, 'সহজ কথায় আলাদা লেখা');
});

it('flags every leak the predicate knows by its exact path', function () {
    expect(p4LeakViolations(['data' => ['question' => ['options' => [['key' => 1, 'text' => 'ক', 'is_correct' => true]], 'answer' => ['feedback' => 'ঠিক']]]]))
        ->toBe(['data.question.options.* has keys key,text,is_correct', 'data.question.options.*.is_correct is not allowed'])
        ->and(p4LeakViolations(['data' => ['round' => ['questions' => [['items' => [['key' => 1, 'text' => 'ক', 'position' => 2]], 'hint' => 'x']]]]]))
        ->toBe(['data.round.questions.*.items.* has keys key,text,position', 'data.round.questions.*.hint is not allowed'])
        ->and(p4LeakViolations(['data' => ['kind' => 'lesson', 'status' => 'checking', 'review' => [['explanation' => 'x']]]]))
        ->toBe(['data.review on a run that is not a completed lesson or review'])
        ->and(p4LeakViolations(['data' => ['lesson' => ['document_sha256' => 'abc'], 'correct_items_count' => 1, 'feedback' => 'x']]))
        ->toBe(['data.lesson.document_sha256 is not null', 'data.feedback is not allowed']);
});

it('leaks nothing in any learner or guardian response before, between and after answers, in both locales', function () {
    foreach (['choice', 'number', 'match', 'order', 'blank'] as $index => $type) {
        p4Question($this->world['version'], $type, $index + 1, $this->concept);
    }

    $guardian = guardianUser();
    guardianLinkFor($guardian, $this->world['student'], $this->world['institute']);

    foreach (['bn', 'en'] as $locale) {
        $this->world['student']->forceFill(['locale' => $locale])->save();
        $reads = fn () => [
            p4NoLeak(p4Home($this, $this->world)->assertOk()),
            p4NoLeak(p4Subject($this, $this->world)->assertOk()),
            p4NoLeak(p4Progress($this, $this->world)->assertOk()),
            p4NoLeak(p4Rewards($this, $this->world)->assertOk()),
            p4NoLeak(p4GuardianCard($this, $guardian, $this->world['student'])->assertOk()),
        ];
        $reads();

        $runId = p4NoLeak(p4StartLesson($this, $this->world)->assertCreated())->json('data.id');
        p4NoLeak(p4ShowRun($this, $this->world, $runId)->assertOk());
        p4NoLeak(p4Confuse($this, $this->world, $runId, 'primary')->assertOk());

        foreach ([1, 2] as $round) {
            $open = p4NoLeak(p4Check($this, $this->world, $runId, $round)->assertOk());
            $questions = $open->json('data.round.questions');
            expect($open->getContent())->not->toContain('"match_text"')->not->toContain('"correct_items"')->not->toContain('"is_correct"');
            p4NoLeak(p4ShowRun($this, $this->world, $runId)->assertOk());
            $reads();

            foreach ($questions as $position => $question) {
                // Round 1 fails (only the last answer is right); round 2 passes.
                $answer = p4NoLeak(p4Answer($this, $this->world, $runId, $question['id'], p4AnswerFor($question, $round === 2 || $position === 2))->assertOk());
                p4NoLeak(p4ShowRun($this, $this->world, $runId)->assertOk());
            }

            $reads();
        }

        $answer->assertJsonPath('data.run.status', 'completed');
        expect($answer->json('data.run.review'))->not->toBeEmpty();
        p4NoLeak(p4ShowRun($this, $this->world, $runId)->assertOk()->assertJsonPath('data.status', 'completed'));
        p4NoLeak(p4Answer($this, $this->world, $runId, $question['id'], p4AnswerFor($question))->assertOk()->assertHeader('Idempotent-Replayed', 'true'));
        $reads();
    }
});

it('reveals nothing of a run completed on an earlier Asia/Dhaka date', function () {
    foreach (range(1, 3) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $this->travelTo('2026-10-07 17:00:00'); // 23:00 in Dhaka
    $runId = p4OpenRound($this, $this->world);
    p4AnswerRound($this, $this->world, $runId);
    p4NoLeak(p4ShowRun($this, $this->world, $runId))->assertJsonPath('data.status', 'completed')->assertJsonCount(3, 'data.review');

    $this->travelTo('2026-10-07 18:00:01'); // the next date in Dhaka
    $show = p4NoLeak(p4ShowRun($this, $this->world, $runId)->assertOk())
        ->assertJsonPath('data.review', [])
        ->assertJsonPath('data.round', null)
        ->assertJsonPath('data.result.outcome', 'passed');

    expect($show->getContent())->not->toContain('"is_correct"')->not->toContain('"correct_number"')->not->toContain('"explanation"');
});

it('draws around the lineages waiting in another open run, withholds them from the review, and denies a later answer evidence', function () {
    foreach (range(1, 5) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $lineage = fn (int $position): string => (string) DB::table('content_check_questions')->where('position', $position)->value('lineage_id');
    $drawn = fn (string $runId, int $round): array => DB::table('learning_run_questions')->where('learning_run_id', $runId)->where('round_number', $round)->orderBy('position')->pluck('question_lineage_id')->all();

    // A walk's learn run of the same content waits on questions 1–3.
    $walk = remediationFor($this->world);
    $learn = learningRunFor($this->world, ['learning_remediation_id' => $walk->id, 'focus_learning_concept_id' => $this->concept]);
    p4Check($this, $this->world, $learn->id, 1)->assertOk();
    expect($drawn($learn->id, 1))->toBe([$lineage(1), $lineage(2), $lineage(3)]);

    // The plain lesson run draws the two others first, then the first waiting one.
    $runId = p4OpenRound($this, $this->world);
    expect($drawn($runId, 1))->toBe([$lineage(1), $lineage(4), $lineage(5)]);
    p4AnswerRound($this, $this->world, $runId, [false, false, false]);
    p4Check($this, $this->world, $runId, 2)->assertOk();
    expect($drawn($runId, 2))->toBe([$lineage(2), $lineage(4), $lineage(5)]);
    p4NoLeak(p4AnswerRound($this, $this->world, $runId, [false, false, false]))
        ->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.review_withheld', 2)
        ->assertJsonCount(4, 'data.run.review');

    $review = p4NoLeak(p4ShowRun($this, $this->world, $runId))->assertJsonPath('data.review_withheld', 2)->json('data.review');
    $shownQuestions = DB::table('learning_run_questions')->whereIn('id', array_column($review, 'run_question_id'))->pluck('question_lineage_id')->all();
    expect($shownQuestions)->not->toContain($lineage(1))->not->toContain($lineage(2));

    // The walk's run answers question 1 after that completion: shown again, and not evidence.
    $waiting = p4ShowRun($this, $this->world, $learn->id)->assertOk()->json('data.round.questions');
    p4NoLeak(p4Answer($this, $this->world, $learn->id, $waiting[0]['id'], p4AnswerFor($waiting[0]))->assertOk())->assertJsonPath('data.run.status', 'checking');
    p4ShowRun($this, $this->world, $runId)->assertJsonPath('data.review_withheld', 1)->assertJsonCount(5, 'data.review');
    expect((bool) DB::table('learning_responses')->where('learning_run_id', $learn->id)->value('is_evidence'))->toBeFalse();
});

it('withholds nothing for an open run that has gone idle, and withholds again while it is usable', function () {
    foreach (range(1, 5) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $this->travelTo('2026-10-07 04:00:00');
    $lesson = p4OpenRound($this, $this->world);
    $waiting = DB::table('learning_run_questions')->where('learning_run_id', $lesson)->pluck('question_lineage_id')->all();

    // The next day the lesson run is idle: a check-only review of its concept draws the same lineages first.
    $this->travelTo('2026-10-08 05:00:00');
    p4DueConcept($this->world, $this->concept);
    $reviewId = p4StartReview($this, $this->world, $this->concept)->assertCreated()->assertJsonPath('data.mode', 'check_only')->json('data.id');
    expect(DB::table('learning_run_questions')->where('learning_run_id', $reviewId)->orderBy('position')->pluck('question_lineage_id')->all())->toBe($waiting);
    p4ShowRun($this, $this->world, $lesson)->assertJsonPath('data.status', 'expired')->assertJsonPath('data.closed_reason', 'idle');

    p4NoLeak(p4AnswerRound($this, $this->world, $reviewId, [false, false, false]))
        ->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.review_withheld', 0)
        ->assertJsonCount(3, 'data.run.review');

    // Usable again (a fresh activity): the same review withholds every waiting question.
    DB::table('learning_runs')->where('id', $lesson)->update(['last_activity_at' => learningStamp(now()->subMinute())]);
    p4NoLeak(p4ShowRun($this, $this->world, $reviewId))->assertJsonPath('data.review_withheld', 3)->assertJsonPath('data.review', []);
});

it('withholds nothing for an open run left in an earlier class whose curriculum places the same content', function () {
    foreach (range(1, 5) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $lesson = p4OpenRound($this, $this->world);
    $waiting = DB::table('learning_run_questions')->where('learning_run_id', $lesson)->pluck('question_lineage_id')->all();
    $next = p4NewClass($this->world);
    p4DueConcept($next, $this->concept);

    $reviewId = p4StartReview($this, $next, $this->concept)->assertCreated()->json('data.id');
    expect(DB::table('learning_run_questions')->where('learning_run_id', $reviewId)->orderBy('position')->pluck('question_lineage_id')->all())->toBe($waiting);
    p4NoLeak(p4AnswerRound($this, $next, $reviewId, [false, false, false]))
        ->assertJsonPath('data.run.review_withheld', 0)
        ->assertJsonCount(3, 'data.run.review');
});

it('denies evidence to a lineage drawn before midnight and revealed by another run after it', function () {
    foreach (range(1, 3) as $position) {
        p4Question($this->world['version'], 'choice', $position, $this->concept);
    }

    $this->travelTo('2026-10-07 17:50:00'); // 23:50 in Dhaka
    $lesson = p4OpenRound($this, $this->world);
    p4DueConcept($this->world, $this->concept);

    $this->travelTo('2026-10-07 18:05:00'); // 00:05 the next day
    $reviewId = p4StartReview($this, $this->world, $this->concept)->assertCreated()->json('data.id');
    p4NoLeak(p4AnswerRound($this, $this->world, $reviewId))->assertJsonPath('data.run.status', 'completed')
        ->assertJsonPath('data.run.review_withheld', 3);

    $this->travelTo('2026-10-07 18:10:00');
    p4NoLeak(p4AnswerRound($this, $this->world, $lesson));

    expect(DB::table('learning_responses')->where('learning_run_id', $lesson)->where('is_evidence', true)->count())->toBe(0)
        ->and(DB::table('learning_responses')->where('learning_run_id', $lesson)->value('answered_on'))->toBe('2026-10-08');
});

it('leaks nothing through practice offers and practice runs', function () {
    $world = p5LearnerWorld('01811111178', '071788', 'sp5leak', $this->world);
    p5MakeRecurring($this, $world);
    p5PracticeSet($world, $world['catalogue']['m1']);
    $m1 = $world['catalogue']['m1']->learning_misconception_id;

    expect(p4NoLeak(p4Home($this, $world)->assertOk())->json('data.practice_offers'))->toHaveCount(1);
    p4NoLeak(p4Subject($this, $world)->assertOk());

    $key = learningKey();
    $runId = p4NoLeak(p5StartPractice($this, $world, $m1, $key)->assertCreated())->json('data.id');
    p4NoLeak(p5StartPractice($this, $world, $m1, $key)->assertOk());
    p4NoLeak(p4ShowRun($this, $world, $runId)->assertOk());
    $open = p4NoLeak(p4Check($this, $world, $runId, 1)->assertOk());
    expect($open->getContent())->not->toContain('"wrong_numbers"')->not->toContain('"practice_target"')->not->toContain('"is_correct"');

    foreach ($open->json('data.round.questions') as $index => $question) {
        $answer = p4NoLeak(p4Answer($this, $world, $runId, $question['id'], p4AnswerFor($question, $index > 0))->assertOk());
    }

    $answer->assertJsonPath('data.run.status', 'completed')->assertJsonPath('data.run.kind', 'practice');
    expect($answer->json('data.run.review'))->not->toBeEmpty();
    p4NoLeak(p4ShowRun($this, $world, $runId)->assertOk());
    p4NoLeak(p4Home($this, $world)->assertOk());
    p4NoLeak(p4Subject($this, $world)->assertOk());
    p4NoLeak(p4ShowRun($this, $world, p5LessonDay($this, $world))->assertOk());
});

it('flags the staff-side link keys anywhere and allows a learner misconception reference', function () {
    expect(p4LeakViolations(['data' => ['round' => ['questions' => [['wrong_numbers' => [], 'options' => []]]], 'practice_target' => null]]))
        ->toBe(['data.round.questions.*.wrong_numbers is not allowed', 'data.practice_target is not allowed'])
        ->and(p4LeakViolations(['data' => ['question' => ['learning_misconception_id' => 'x']]]))->toBe(['data.question.learning_misconception_id is not allowed'])
        ->and(p4LeakViolations(['data' => ['focus_misconception' => ['learning_misconception_id' => 'x'], 'practice_offers' => [['misconception' => ['learning_misconception_id' => 'x']]]]]))->toBe([]);
});
