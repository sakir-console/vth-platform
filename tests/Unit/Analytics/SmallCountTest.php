<?php

use App\Modules\Analytics\Support\SmallCount;

/*
| Small-count suppression (spec §5.7, D-214), pure, with the default
| threshold 5: a count of 1–4 children, or one that leaves 1–4 children on
| the other side, is hidden; 0 and the whole group are exact.
*/

it('bands a count against its group', function (int $n, int $group, ?int $value, bool $suppressed) {
    expect(SmallCount::band($n, $group, 5))->toBe(['value' => $value, 'suppressed' => $suppressed]);
})->with([
    '0 of 32' => [0, 32, 0, false],
    '1 of 32' => [1, 32, null, true],
    '4 of 32' => [4, 32, null, true],
    '5 of 32' => [5, 32, 5, false],
    '27 of 32' => [27, 32, 27, false],
    '28 of 32' => [28, 32, null, true],
    '32 of 32' => [32, 32, 32, false],
    '6 of 7 (complement 1)' => [6, 7, null, true],
    '5 of 10' => [5, 10, 5, false],
    '6 of 10' => [6, 10, null, true],
    '10 of 10' => [10, 10, 10, false],
    '0 of 10' => [0, 10, 0, false],
]);

it('lists an entry only with enough children on both sides', function (int $n, int $group, bool $listable) {
    expect(SmallCount::listable($n, $group, 5))->toBe($listable);
})->with([
    '10 of 10' => [10, 10, false],
    '5 of 10' => [5, 10, true],
    '4 of 10' => [4, 10, false],
    '6 of 10' => [6, 10, false],
    '6 of 32' => [6, 32, true],
    '0 of 32' => [0, 32, false],
]);

it('takes the threshold as an argument', function () {
    expect(SmallCount::band(3, 32, 3))->toBe(['value' => 3, 'suppressed' => false])
        ->and(SmallCount::band(2, 32, 3))->toBe(['value' => null, 'suppressed' => true])
        ->and(SmallCount::listable(3, 6, 3))->toBeTrue();
});
