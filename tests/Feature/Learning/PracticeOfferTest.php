<?php

/*
| Practice offers (Phase 5, spec §5.5 Offers, §7.3, D-206, C42): offered only
| for a `recurring` misconception of the current catalogue with practice
| material; `practised_today`, `daily_limit` and `open_run_id`; an open usable
| practice run keeps its offer after its misconception stopped recurring;
| the learn home shows at most three, available ones first; the subject page
| lists `mistakes` (recurring and fading, never seen) with their offers.
*/

require_once __DIR__.'/PracticeHelpers.php';

use App\Modules\Learning\Models\LearningResponse;
use App\Modules\Learning\Support\PracticeOffers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = p5LearnerWorld();
    $this->m1 = $this->world['catalogue']['m1']->learning_misconception_id;
});

it('offers nothing for a misconception that was only seen', function () {
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    p5LessonDay($this, $this->world, ['পাঠ প্রশ্ন ১']);

    p4Home($this, $this->world)->assertOk()->assertJsonPath('data.practice_offers', []);
    p4Subject($this, $this->world)->assertOk()->assertJsonPath('data.mistakes', []);
});

it('offers a recurring misconception with practice material, with the exact shapes', function () {
    p5MakeRecurring($this, $this->world);
    $set = p5PracticeSet($this->world, $this->world['catalogue']['m1'], 4, 3, 4);

    $offer = [
        'class_subject_id' => $this->world['classSubject']->id,
        'misconception' => ['learning_misconception_id' => $this->m1, 'learner_title' => 'পরীক্ষামূলক অনুশীলন ক', 'lang' => 'bn'],
        'estimated_minutes' => 4,
        'open_run_id' => null,
        'available' => true,
        'reason' => null,
    ];

    $home = p4Home($this, $this->world)->assertOk()->assertJsonStructure(['data' => ['practice_offers' => ['*' => P5_PRACTICE_OFFER]]]);
    expect(array_keys($home->json('data.practice_offers.0')))->toEqualCanonicalizing(['class_subject_id', 'subject', 'misconception', 'concept', 'estimated_minutes', 'open_run_id', 'available', 'reason'])
        ->and(array_intersect_key($home->json('data.practice_offers.0'), $offer))->toBe($offer)
        ->and($home->json('data.practice_offers.0.concept.learning_concept_id'))->toBe($this->world['outline']['concepts']['first']->id)
        ->and($home->json('data.practice_offers'))->toHaveCount(1);

    $subject = p4Subject($this, $this->world)->assertOk()->assertJsonStructure(['data' => ['mistakes' => ['*' => ['misconception' => P5_LEARNER_MISCONCEPTION, 'state', 'offer' => P5_PRACTICE_OFFER]]]]);
    expect($subject->json('data.mistakes'))->toHaveCount(1)
        ->and($subject->json('data.mistakes.0.state'))->toBe('recurring')
        ->and($subject->json('data.mistakes.0.misconception'))->toBe($offer['misconception'])
        ->and($subject->json('data.mistakes.0.offer'))->toBe($home->json('data.practice_offers.0'));

    // Never the staff title or tips (D-228).
    expect($home->getContent())->not->toContain('পরীক্ষামূলক ভুল ক')->not->toContain('পরীক্ষামূলক শিক্ষক পরামর্শ')->not->toContain('পরীক্ষামূলক বাড়ির কাজ');
    expect($set['content_id'])->toBeString();
});

it('lists a recurring misconception without material as a mistake without an offer', function () {
    p5MakeRecurring($this, $this->world);

    p4Home($this, $this->world)->assertJsonPath('data.practice_offers', []);
    p4Subject($this, $this->world)->assertJsonPath('data.mistakes.0.state', 'recurring')->assertJsonPath('data.mistakes.0.offer', null);
});

it('keeps the offer of an open practice run, and marks a finished one practised_today', function () {
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');

    p4Home($this, $this->world)->assertJsonPath('data.practice_offers.0.open_run_id', $runId)
        ->assertJsonPath('data.practice_offers.0.available', true)
        ->assertJsonPath('data.practice_offers.0.reason', null)
        ->assertJsonPath('data.continue_run.id', $runId)
        ->assertJsonPath('data.continue_run.kind', 'practice')
        ->assertJsonPath('data.continue_run.focus_misconception.learning_misconception_id', $this->m1);

    p4Check($this, $this->world, $runId, 1)->assertOk();
    p5AnswerRound($this, $this->world, $runId)->assertJsonPath('data.run.status', 'completed');

    p4Home($this, $this->world)->assertJsonPath('data.practice_offers.0.open_run_id', null)
        ->assertJsonPath('data.practice_offers.0.available', false)
        ->assertJsonPath('data.practice_offers.0.reason', 'practised_today');
});

it('keeps offering an open practice run after its misconception stopped recurring (C42)', function () {
    $this->travelTo('2026-10-20 16:00:00'); // 22:00 in Dhaka
    p5MakeRecurring($this, $this->world, 27, 26);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');

    $this->travelTo('2026-10-20 18:30:00'); // the next date: only one hit date is left in the window
    p4Home($this, $this->world)->assertJsonCount(1, 'data.practice_offers')
        ->assertJsonPath('data.practice_offers.0.open_run_id', $runId)
        ->assertJsonPath('data.practice_offers.0.available', true)
        ->assertJsonPath('data.practice_offers.0.reason', null);
    // The subject page lists recurring and fading mistakes only: M1 is `seen` now.
    p4Subject($this, $this->world)->assertJsonPath('data.mistakes', []);
});

it('marks the offers of the day unavailable once the daily limit is reached', function () {
    p5MakeRecurring($this, $this->world);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $runId = p5StartPractice($this, $this->world, $this->m1)->assertCreated()->json('data.id');
    p4Check($this, $this->world, $runId, 1)->assertOk();
    p5AnswerRound($this, $this->world, $runId);

    $m2 = $this->world['catalogue']['m2'];
    $responses = DB::table('learning_responses')->where('is_correct', false)->where('is_evidence', true)->orderBy('occurred_at')->get();
    p5ObservationFor(LearningResponse::query()->findOrFail($responses[0]->id), p5LinkFor($this->world['questions'][0], $m2, p5Option($this->world['questions'][0], 3)));
    p5ObservationFor(LearningResponse::query()->findOrFail($responses[1]->id), p5LinkFor($this->world['questions'][1], $m2, null, 14));
    p5PracticeSet($this->world, $m2, 4, 3, 5, 'দ্বিতীয়');
    config(['vth.practice.per_day' => 1]);

    $offers = collect(p4Home($this, $this->world)->json('data.practice_offers'))->keyBy('misconception.learning_misconception_id');
    expect($offers[$m2->learning_misconception_id]['reason'])->toBe('daily_limit')
        ->and($offers[$m2->learning_misconception_id]['available'])->toBeFalse()
        ->and($offers[$this->m1]['reason'])->toBe('practised_today');
});

it('lists a fading misconception on the subject page without an offer', function () {
    // Hits four and three days ago, then all answers right two days ago and yesterday: four clean answers on two dates.
    p5MakeRecurring($this, $this->world, 4, 3);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    $now = now()->toImmutable();

    foreach ([2, 1] as $days) {
        $this->travelTo($now->setTimezone('Asia/Dhaka')->startOfDay()->subDays($days)->setTime(12, 0)->utc());
        p5LessonDay($this, $this->world);
    }

    $this->travelTo($now);
    p4Subject($this, $this->world)->assertJsonPath('data.mistakes.0.state', 'fading')->assertJsonPath('data.mistakes.0.offer', null);
    p4Home($this, $this->world)->assertJsonPath('data.practice_offers', []);
});

it('shows at most three offers on the learn home, available ones first', function () {
    $offer = fn (string $id, bool $available): array => ['misconception' => ['learning_misconception_id' => $id], 'available' => $available];
    $offers = [$offer('a', false), $offer('b', true), $offer('c', false), $offer('d', true), $offer('e', true)];

    expect(array_column(array_column(PracticeOffers::shown($offers), 'misconception'), 'learning_misconception_id'))->toBe(['b', 'd', 'e']);
    config(['vth.practice.offers_shown' => 4]);
    expect(array_column(array_column(PracticeOffers::shown($offers), 'misconception'), 'learning_misconception_id'))->toBe(['b', 'd', 'e', 'a']);
});

it('orders offers by the latest hit date, then catalogue position', function () {
    // M1 hit on days 3 and 2, M2 (raw) hit on days 3 and 1: M2's latest hit is newer.
    p5MakeRecurring($this, $this->world, 3, 2);
    $m2 = $this->world['catalogue']['m2'];
    $responses = DB::table('learning_responses')->where('is_correct', false)->where('is_evidence', true)->orderBy('occurred_at')->get();
    p5ObservationFor(LearningResponse::query()->findOrFail($responses[0]->id), p5LinkFor($this->world['questions'][0], $m2, p5Option($this->world['questions'][0], 3)));
    p5ObservationFor(LearningResponse::query()->findOrFail($responses[1]->id), p5LinkFor($this->world['questions'][1], $m2, null, 14), ['local_date' => now()->setTimezone('Asia/Dhaka')->subDay()->toDateString()]);
    p5PracticeSet($this->world, $this->world['catalogue']['m1']);
    p5PracticeSet($this->world, $m2, 4, 3, 5, 'দ্বিতীয়');

    expect(array_column(array_column(p4Home($this, $this->world)->json('data.practice_offers'), 'misconception'), 'learning_misconception_id'))
        ->toBe([$m2->learning_misconception_id, $this->m1]);
});
