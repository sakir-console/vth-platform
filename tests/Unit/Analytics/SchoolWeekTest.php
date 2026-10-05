<?php

use App\Modules\Analytics\Support\SchoolWeek;

/*
| School weeks (spec §5.7 G1, D-219), pure: Saturday–Friday weeks (ISO 6),
| week 0 contains today, newest first. Dates are given as strings; the
| Asia/Dhaka split of an instant is proven in GuardianWeeklySummaryTest.
*/

it('starts week 0 on the latest Saturday on or before today', function (string $today, string $start) {
    expect(SchoolWeek::weeks($today, 6, 1))->toBe([['start' => $start, 'end' => date('Y-m-d', strtotime($start.' +6 days'))]]);
})->with([
    'a Saturday' => ['2026-10-17', '2026-10-17'],
    'a Sunday' => ['2026-10-18', '2026-10-17'],
    'a Tuesday' => ['2026-10-20', '2026-10-17'],
    'a Friday' => ['2026-10-23', '2026-10-17'],
    'the next Saturday' => ['2026-10-24', '2026-10-24'],
]);

it('lists four weeks, newest first', function () {
    expect(SchoolWeek::weeks('2026-10-20', 6, 4))->toBe([
        ['start' => '2026-10-17', 'end' => '2026-10-23'],
        ['start' => '2026-10-10', 'end' => '2026-10-16'],
        ['start' => '2026-10-03', 'end' => '2026-10-09'],
        ['start' => '2026-09-26', 'end' => '2026-10-02'],
    ]);
});

it('crosses a year boundary', function () {
    expect(SchoolWeek::weeks('2027-01-02', 6, 2))->toBe([
        ['start' => '2027-01-02', 'end' => '2027-01-08'],
        ['start' => '2026-12-26', 'end' => '2027-01-01'],
    ])->and(SchoolWeek::weeks('2027-01-01', 6, 1))->toBe([['start' => '2026-12-26', 'end' => '2027-01-01']]);
});

it('takes the first weekday as an argument', function () {
    expect(SchoolWeek::weeks('2026-10-20', 1, 1))->toBe([['start' => '2026-10-19', 'end' => '2026-10-25']])
        ->and(SchoolWeek::weeks('2026-10-20', 7, 1))->toBe([['start' => '2026-10-18', 'end' => '2026-10-24']])
        ->and(SchoolWeek::weeks('2026-10-20', 6, 0))->toBe([]);
});
