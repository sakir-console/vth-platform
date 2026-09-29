<?php

use App\Modules\Learning\Support\LearnerClock;
use Carbon\CarbonImmutable;

/*
| The pure rules of learner time (D-170, spec §3.0, §6), framework-free:
| explicit instants only, never now() or config().
*/

it('gives the Asia/Dhaka date at the 18:00 UTC boundary', function (string $instant, string $date) {
    expect(LearnerClock::dateOf(CarbonImmutable::parse($instant), 'Asia/Dhaka'))->toBe($date);
})->with([
    'the last second of a Dhaka day' => ['2026-09-28T17:59:59Z', '2026-09-28'],
    'the first second of the next Dhaka day' => ['2026-09-28T18:00:00Z', '2026-09-29'],
    'a Dhaka morning' => ['2026-09-29T02:30:00Z', '2026-09-29'],
    'the last microsecond before the boundary' => ['2026-09-28T17:59:59.999999Z', '2026-09-28'],
    'an instant given in another timezone' => ['2026-09-29T00:30:00+06:00', '2026-09-29'],
    'across a month end' => ['2026-09-30T18:00:00Z', '2026-10-01'],
]);

it('keeps the date of an instant in its own timezone when asked for UTC', function () {
    expect(LearnerClock::dateOf(CarbonImmutable::parse('2026-09-28T23:00:00+06:00'), 'UTC'))->toBe('2026-09-28');
});

it('stamps an instant with microseconds', function () {
    expect(LearnerClock::stamp(CarbonImmutable::parse('2026-09-28 10:11:12.123456', 'UTC')))->toBe('2026-09-28 10:11:12.123456')
        ->and(LearnerClock::stamp(CarbonImmutable::parse('2026-09-28 10:11:12', 'UTC')))->toBe('2026-09-28 10:11:12.000000');
});

it('returns now after no previous instant or an earlier one', function () {
    $now = CarbonImmutable::parse('2026-09-28 10:00:00.500000', 'UTC');

    expect(LearnerClock::stamp(LearnerClock::after($now, null)))->toBe('2026-09-28 10:00:00.500000')
        ->and(LearnerClock::stamp(LearnerClock::after($now, $now->subMicrosecond())))->toBe('2026-09-28 10:00:00.500000')
        ->and(LearnerClock::stamp(LearnerClock::after($now, $now->subDay())))->toBe('2026-09-28 10:00:00.500000');
});

it('returns the previous instant plus one microsecond after an equal or later one', function () {
    $now = CarbonImmutable::parse('2026-09-28 10:00:00.500000', 'UTC');

    expect(LearnerClock::stamp(LearnerClock::after($now, $now)))->toBe('2026-09-28 10:00:00.500001')
        ->and(LearnerClock::stamp(LearnerClock::after($now, CarbonImmutable::parse('2026-09-28 10:00:03.999999', 'UTC'))))->toBe('2026-09-28 10:00:04.000000')
        ->and(LearnerClock::after($now, $now))->toBeInstanceOf(CarbonImmutable::class);
});

it('strictly increases over repeated transactions under a frozen clock', function () {
    $frozen = CarbonImmutable::parse('2026-09-28 17:59:59', 'UTC');
    $previous = null;
    $stamps = [];

    for ($i = 0; $i < 5; $i++) {
        $previous = LearnerClock::after($frozen, $previous);
        $stamps[] = LearnerClock::stamp($previous);
    }

    expect($stamps)->toBe([
        '2026-09-28 17:59:59.000000', '2026-09-28 17:59:59.000001', '2026-09-28 17:59:59.000002',
        '2026-09-28 17:59:59.000003', '2026-09-28 17:59:59.000004',
    ])->and(LearnerClock::dateOf($previous, 'Asia/Dhaka'))->toBe('2026-09-28');
});
