<?php

use App\Modules\Assessment\Enums\AssessmentPhase as Phase;
use App\Modules\Assessment\Support\AssessmentPhase;
use App\Modules\Learning\Support\LearnerClock;
use Carbon\CarbonImmutable;

/*
| The phase and allowed actions of an assessment (spec §5.6, D-225), pure:
| every status against every position of today relative to an inclusive
| window 2026-10-20 … 2026-10-22, and the Asia/Dhaka midnight (the date is
| computed by LearnerClock::dateOf; the rule reads the given date only).
*/

const P5_OPENS = '2026-10-20';

const P5_CLOSES = '2026-10-22';

it('derives the phase of every status on every day around the window', function (string $status, string $today, Phase $phase) {
    expect(AssessmentPhase::of($status, P5_OPENS, P5_CLOSES, $today))->toBe($phase);
})->with([
    'draft before' => ['draft', '2026-10-19', Phase::Draft],
    'draft inside' => ['draft', '2026-10-21', Phase::Draft],
    'published the day before' => ['published', '2026-10-19', Phase::Upcoming],
    'published on the first day' => ['published', '2026-10-20', Phase::Open],
    'published inside' => ['published', '2026-10-21', Phase::Open],
    'published on the last day' => ['published', '2026-10-22', Phase::Open],
    'published the day after' => ['published', '2026-10-23', Phase::Ended],
    'published a year later' => ['published', '2027-10-23', Phase::Ended],
    'closed before' => ['closed', '2026-10-19', Phase::Closed],
    'closed inside' => ['closed', '2026-10-21', Phase::Closed],
    'closed after' => ['closed', '2026-10-23', Phase::Closed],
    'cancelled before' => ['cancelled', '2026-10-19', Phase::Cancelled],
    'cancelled after' => ['cancelled', '2026-10-23', Phase::Cancelled],
]);

it('treats a one-day window as open on that day only', function () {
    expect(AssessmentPhase::of('published', '2026-10-20', '2026-10-20', '2026-10-19'))->toBe(Phase::Upcoming)
        ->and(AssessmentPhase::of('published', '2026-10-20', '2026-10-20', '2026-10-20'))->toBe(Phase::Open)
        ->and(AssessmentPhase::of('published', '2026-10-20', '2026-10-20', '2026-10-21'))->toBe(Phase::Ended)
        ->and(AssessmentPhase::of('draft', null, null, '2026-10-21'))->toBe(Phase::Draft);
});

it('shows a closed assessment to students as ended', function () {
    expect(AssessmentPhase::forStudent('closed', P5_OPENS, P5_CLOSES, '2026-10-21'))->toBe(Phase::Ended)
        ->and(AssessmentPhase::forStudent('published', P5_OPENS, P5_CLOSES, '2026-10-21'))->toBe(Phase::Open)
        ->and(AssessmentPhase::forStudent('published', P5_OPENS, P5_CLOSES, '2026-10-23'))->toBe(Phase::Ended);
});

it('changes phase at the Asia/Dhaka midnight, not at the UTC one', function () {
    $before = LearnerClock::dateOf(CarbonImmutable::parse('2026-10-19T17:59:59Z'), 'Asia/Dhaka');
    $after = LearnerClock::dateOf(CarbonImmutable::parse('2026-10-19T18:00:00Z'), 'Asia/Dhaka');
    $lastSecond = LearnerClock::dateOf(CarbonImmutable::parse('2026-10-22T17:59:59Z'), 'Asia/Dhaka');
    $ended = LearnerClock::dateOf(CarbonImmutable::parse('2026-10-22T18:00:00Z'), 'Asia/Dhaka');

    expect(AssessmentPhase::of('published', P5_OPENS, P5_CLOSES, $before))->toBe(Phase::Upcoming)
        ->and(AssessmentPhase::of('published', P5_OPENS, P5_CLOSES, $after))->toBe(Phase::Open)
        ->and(AssessmentPhase::of('published', P5_OPENS, P5_CLOSES, $lastSecond))->toBe(Phase::Open)
        ->and(AssessmentPhase::of('published', P5_OPENS, P5_CLOSES, $ended))->toBe(Phase::Ended);
});

it('allows each action exactly in its status and phase', function (string $status, string $delivery, string $today, bool $responses, array $allowed) {
    $all = ['save', 'publish', 'close', 'cancel', 'enter_marks', 'results', 'print'];
    $expected = array_combine($all, array_map(fn (string $action): bool => in_array($action, $allowed, true), $all));

    expect(AssessmentPhase::allowedActions($status, $delivery, $status === 'draft' ? null : P5_OPENS, $today, $responses))->toBe($expected);
})->with([
    'draft' => ['draft', 'in_app', '2026-10-21', false, ['save', 'publish', 'cancel', 'print']],
    'draft paper' => ['draft', 'paper', '2026-10-21', false, ['save', 'publish', 'cancel', 'print']],
    'published upcoming' => ['published', 'in_app', '2026-10-19', false, ['cancel', 'results', 'print']],
    'published upcoming paper' => ['published', 'paper', '2026-10-19', false, ['cancel', 'results', 'print']],
    'published open' => ['published', 'in_app', '2026-10-20', false, ['close', 'cancel', 'results', 'print']],
    'published open with responses' => ['published', 'in_app', '2026-10-21', true, ['close', 'results', 'print']],
    'published open paper' => ['published', 'paper', '2026-10-20', false, ['close', 'cancel', 'enter_marks', 'results', 'print']],
    'published ended paper with sheets' => ['published', 'paper', '2026-10-30', true, ['close', 'enter_marks', 'results', 'print']],
    'closed' => ['closed', 'in_app', '2026-10-30', true, ['results', 'print']],
    'closed paper' => ['closed', 'paper', '2026-10-30', true, ['results', 'print']],
    'cancelled' => ['cancelled', 'paper', '2026-10-30', false, []],
]);
