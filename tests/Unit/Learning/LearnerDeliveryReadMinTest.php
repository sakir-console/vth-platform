<?php

use App\Modules\Learning\Support\LearnerDelivery;
use Tests\TestCase;

uses(TestCase::class);

/*
| The minimum reading time of a question-less lesson (spec §6.4): the primary
| deck's holds, each slide at least the floor, at most a minute. A scene (O-16)
| is delivered as one slide with no hold that plays a whole deck, so it counts
| as many slides as its scene has, like the same deck as pictures.
*/

/**
 * A delivery whose primary variant has these slides.
 *
 * @param  list<array<string, mixed>>  $slides
 * @return array<string, mixed>
 */
function readMinDelivery(array $slides): array
{
    return ['variants' => [['variant' => 'primary', 'deck' => ['source' => 'slides', 'slides' => $slides]]]];
}

/**
 * @return array<string, mixed>
 */
function readMinPicture(int $holdMs): array
{
    return ['kind' => 'image', 'hold_ms' => $holdMs];
}

/**
 * A delivered scene slide of `$slides` slides.
 *
 * @return array<string, mixed>
 */
function readMinScene(int $slides, int $holdMs = 0): array
{
    return ['kind' => 'scene', 'hold_ms' => $holdMs, 'scene' => ['slides' => array_fill(0, $slides, ['key' => 's'])]];
}

it('counts a picture slide at its hold, at least the floor of three seconds', function () {
    expect((int) config('vth.content.slides.hold_min_seconds'))->toBe(3)
        ->and((int) config('vth.learning.read_min_seconds'))->toBe(60)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinPicture(0)])))->toBe(3000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinPicture(8000)])))->toBe(8000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinPicture(8000), readMinPicture(1000)])))->toBe(11000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([])))->toBe(0);
});

it('counts a scene as the slides it plays, each with the floor', function () {
    expect(LearnerDelivery::readMinMs(readMinDelivery([readMinScene(1)])))->toBe(3000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinScene(2)])))->toBe(6000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinScene(12)])))->toBe(36000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinScene(3, 5000)])))->toBe(15000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinPicture(8000), readMinScene(3)])))->toBe(17000);
});

it('caps the reading time at a minute, a long scene included', function () {
    expect(LearnerDelivery::readMinMs(readMinDelivery([readMinScene(20)])))->toBe(60000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinScene(40)])))->toBe(60000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([readMinScene(19)])))->toBe(57000);
});

it('counts a scene with no slides listed as one slide', function () {
    expect(LearnerDelivery::readMinMs(readMinDelivery([['kind' => 'scene', 'hold_ms' => 0]])))->toBe(3000)
        ->and(LearnerDelivery::readMinMs(readMinDelivery([['kind' => 'scene', 'hold_ms' => 0, 'scene' => ['slides' => []]]])))->toBe(3000);
});
