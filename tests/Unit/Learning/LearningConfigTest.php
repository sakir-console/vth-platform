<?php

use Tests\TestCase;

uses(TestCase::class);

/*
| The learning thresholds of spec §6.12 (D-169): the pinned defaults, and
| every value held by a CHECK or a pinned TS literal type within its bound.
| Any change is an owner decision.
*/

it('pins the learning defaults', function () {
    $learning = config('vth.learning');

    expect(array_diff_key($learning, array_flip(['writes_per_minute', 'writes_per_day', 'reads_per_minute'])))->toBe([
        'timezone' => 'Asia/Dhaka',
        'round_size' => 3,
        'probe_size' => 2,
        'lesson_max_rounds' => 2,
        'refresher_max_rounds' => 1,
        'pass_numerator' => 2,
        'pass_denominator' => 3,
        'struggle_after_failed_rounds' => 2,
        'review_delay_days' => 1,
        'review_default_minutes' => 3,
        'due_refreshers_shown' => 3,
        'foundation_offers_shown' => 3,
        'run_idle_hours' => 24,
        'read_min_seconds' => 60,
        'remediation_max_depth' => 3,
        'remediation_max_probes' => 8,
        'remediation_learn_attempts' => 2,
        'remediation_steps_shown' => 30,
        'guardian_days' => 7,
        'guardian_names_shown' => 3,
        'guardian_badges_shown' => 3,
        'rewards' => ['correct_answer' => 1, 'lesson_finished' => 3, 'review_passed' => 2, 'concept_mastered' => 5, 'foundation_fixed' => 3],
        'rewards_recent_shown' => 20,
        'streak_rest_weekdays' => [5],
    ]);
});

it('reads the learner rate limits from the environment with the pinned defaults', function () {
    $source = (string) file_get_contents(config_path('vth.php'));

    expect($source)->toContain("'writes_per_minute' => (int) env('VTH_LEARNING_WRITES_PER_MINUTE', 120)")
        ->and($source)->toContain("'writes_per_day' => (int) env('VTH_LEARNING_WRITES_PER_DAY', 3000)")
        ->and($source)->toContain("'reads_per_minute' => (int) env('VTH_LEARNING_READS_PER_MINUTE', 240)")
        ->and(config('vth.learning.writes_per_minute'))->toBeInt()->toBeGreaterThan(0)
        ->and(config('vth.learning.writes_per_day'))->toBeInt()->toBeGreaterThan(0)
        ->and(config('vth.learning.reads_per_minute'))->toBeInt()->toBeGreaterThan(0);
});

it('keeps every schema-bound learning value within its bound', function () {
    $learning = config('vth.learning');

    expect($learning['lesson_max_rounds'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(2)
        ->and($learning['refresher_max_rounds'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(2)
        ->and($learning['round_size'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(5)
        ->and($learning['probe_size'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual($learning['round_size'])
        ->and($learning['struggle_after_failed_rounds'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(99)
        ->and($learning['pass_numerator'])->toBeGreaterThan(0)
        ->and($learning['pass_numerator'] / $learning['pass_denominator'])->toBeGreaterThan(0)->toBeLessThanOrEqual(1)
        ->and($learning['remediation_max_depth'])->toBeLessThanOrEqual(10)
        ->and($learning['remediation_max_probes'])->toBeLessThanOrEqual(50)
        ->and($learning['remediation_learn_attempts'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(5)
        ->and(array_keys($learning['rewards']))->toBe(['correct_answer', 'lesson_finished', 'review_passed', 'concept_mastered', 'foundation_fixed'])
        ->and(config('vth.content.checks.max_per_version'))->toBeLessThanOrEqual(20)
        ->and(config('vth.content.checks.options_max'))->toBeLessThanOrEqual(4);

    foreach ($learning['rewards'] as $reason => $amount) {
        expect($amount)->toBeInt()->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(20, $reason);
    }

    foreach ($learning['streak_rest_weekdays'] as $weekday) {
        expect($weekday)->toBeInt()->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(7);
    }
});
