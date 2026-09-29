<?php

use App\Modules\Learning\Support\StreakCalendar;

/*
| Study-day streaks (D-195, spec §6.14), pure. 2026-09-30 is a Wednesday
| and 2026-10-02 a Friday (the default rest weekday, ISO 5).
*/

const P4_FRIDAY = [5];

it('counts the examples of the spec with Friday as the rest day', function () {
    $wedThuSat = ['2026-09-30', '2026-10-01', '2026-10-03'];

    expect(StreakCalendar::current($wedThuSat, '2026-10-03', P4_FRIDAY))->toBe(3)
        ->and(StreakCalendar::current($wedThuSat, '2026-10-04', P4_FRIDAY))->toBe(3)
        ->and(StreakCalendar::current([...$wedThuSat, '2026-10-05'], '2026-10-05', P4_FRIDAY))->toBe(1)
        ->and(StreakCalendar::best([...$wedThuSat, '2026-10-05'], P4_FRIDAY))->toBe(3)
        ->and(StreakCalendar::current([...$wedThuSat, '2026-10-02'], '2026-10-03', P4_FRIDAY))->toBe(4);
});

it('breaks the streak on a missed day that is not a rest day', function () {
    expect(StreakCalendar::current(['2026-09-30', '2026-10-01', '2026-10-03'], '2026-10-05', P4_FRIDAY))->toBe(0)
        ->and(StreakCalendar::current(['2026-09-29', '2026-10-01'], '2026-10-01', P4_FRIDAY))->toBe(1);
});

it('carries a streak across two Fridays', function () {
    $dates = ['2026-10-01', '2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07', '2026-10-08', '2026-10-10'];

    expect(StreakCalendar::current($dates, '2026-10-10', P4_FRIDAY))->toBe(8)
        ->and(StreakCalendar::best($dates, P4_FRIDAY))->toBe(8);
});

it('treats every missed day as a break without rest days', function () {
    expect(StreakCalendar::current(['2026-10-01', '2026-10-03'], '2026-10-03', []))->toBe(1)
        ->and(StreakCalendar::current(['2026-10-01', '2026-10-02', '2026-10-03'], '2026-10-03', []))->toBe(3)
        ->and(StreakCalendar::best(['2026-10-01', '2026-10-03'], []))->toBe(1);
});

it('handles an empty history', function () {
    expect(StreakCalendar::current([], '2026-10-03', P4_FRIDAY))->toBe(0)
        ->and(StreakCalendar::best([], P4_FRIDAY))->toBe(0)
        ->and(array_column(StreakCalendar::week([], '2026-10-03', P4_FRIDAY), 'studied'))->toBe(array_fill(0, 7, false));
});

it('counts a 400-day history', function () {
    $dates = [];

    foreach (range(0, 399) as $offset) {
        $dates[] = (new DateTimeImmutable('2025-09-01'))->modify("+{$offset} day")->format('Y-m-d');
    }

    $last = end($dates);

    expect(StreakCalendar::current($dates, $last, P4_FRIDAY))->toBe(400)
        ->and(StreakCalendar::best(array_reverse($dates), P4_FRIDAY))->toBe(400)
        ->and(StreakCalendar::current($dates, '2027-12-31', P4_FRIDAY))->toBe(0);
});

it('keeps the best over several streaks', function () {
    $dates = ['2026-09-01', '2026-09-02', '2026-09-10', '2026-09-11', '2026-09-12', '2026-09-13', '2026-09-20'];

    expect(StreakCalendar::best($dates, []))->toBe(4)
        ->and(StreakCalendar::current($dates, '2026-09-20', []))->toBe(1)
        ->and(StreakCalendar::best(['2026-09-20', '2026-09-20'], []))->toBe(1);
});

it('lists the seven days ending today with study and rest days', function () {
    $week = StreakCalendar::week(['2026-09-30', '2026-10-01', '2026-10-03'], '2026-10-03', P4_FRIDAY);

    expect($week)->toBe([
        ['date' => '2026-09-27', 'studied' => false, 'rest' => false],
        ['date' => '2026-09-28', 'studied' => false, 'rest' => false],
        ['date' => '2026-09-29', 'studied' => false, 'rest' => false],
        ['date' => '2026-09-30', 'studied' => true, 'rest' => false],
        ['date' => '2026-10-01', 'studied' => true, 'rest' => false],
        ['date' => '2026-10-02', 'studied' => false, 'rest' => true],
        ['date' => '2026-10-03', 'studied' => true, 'rest' => false],
    ])->and(StreakCalendar::week(['2026-10-02'], '2026-10-03', P4_FRIDAY)[5])->toBe(['date' => '2026-10-02', 'studied' => true, 'rest' => false]);
});

it('knows the rest weekdays', function () {
    expect(StreakCalendar::isRest('2026-10-02', P4_FRIDAY))->toBeTrue()
        ->and(StreakCalendar::isRest('2026-10-03', P4_FRIDAY))->toBeFalse()
        ->and(StreakCalendar::isRest('2026-10-03', [6, 7]))->toBeTrue()
        ->and(StreakCalendar::isRest('2026-10-02', []))->toBeFalse();
});
