<?php

use Tests\TestCase;

uses(TestCase::class);

/*
| The Phase 5 thresholds of spec §5.8 (D-201…D-219): the pinned defaults of
| the four new top-level groups, every value held by a CHECK or a column
| size within its bound, and the privacy floors (suppression can be
| tightened, never removed). The two rate limits come from the environment
| and are checked by source text. Any change is an owner decision.
*/

it('pins the misconception, practice, assessment and analytics defaults', function () {
    expect(config('vth.misconceptions'))->toBe([
        'per_concept_max' => 6,
        'per_version_max' => 150,
        'title_max' => 120,
        'learner_title_max' => 80,
        'teacher_tip_max' => 400,
        'guardian_tip_max' => 240,
        'wrong_numbers_max' => 3,
        'window_days' => 28,
        'recurring_min_dates' => 2,
        'recurring_min_lineages' => 2,
        'fading_min_clean' => 3,
        'fading_min_clean_dates' => 2,
    ])->and(config('vth.practice'))->toBe([
        'round_size' => 5,
        'set_questions_min' => 3,
        'set_questions_max' => 8,
        'set_linked_questions_min' => 2,
        'set_max_blocks' => 12,
        'set_max_slides' => 12,
        'set_minutes_max' => 5,
        'per_misconception_per_day' => 1,
        'per_day' => 3,
        'offers_shown' => 3,
    ])->and(array_diff_key(config('vth.assessment'), ['writes_per_minute' => true]))->toBe([
        'question_set_questions_max' => 20,
        'items_min' => 3,
        'items_max' => 20,
        'window_max_days' => 14,
        'title_max' => 80,
        'open_per_class_max' => 5,
        'drafts_per_class_max' => 20,
        'student_ended_days' => 30,
        'result_practice_offers' => 3,
        'bank_per_page' => 20,
    ])->and(array_diff_key(config('vth.analytics'), ['reads_per_minute' => true]))->toBe([
        'min_group_size' => 5,
        'activity_days' => 14,
        'admin_active_days' => 7,
        'stuck_spot_days' => 28,
        'stuck_spot_min_students' => 3,
        'stuck_spots_shown' => 5,
        'names_shown' => 3,
        'overview_items_shown' => 5,
        'week_start_iso' => 6,
        'guardian_weeks' => 4,
        'guardian_names_shown' => 3,
        'guardian_mistakes_shown' => 2,
    ]);
});

it('reads the two Phase 5 rate limits from the environment with the pinned defaults', function () {
    $source = (string) file_get_contents(config_path('vth.php'));

    expect($source)->toContain("'writes_per_minute' => (int) env('VTH_ASSESSMENT_WRITES_PER_MINUTE', 60)")
        ->and($source)->toContain("'reads_per_minute' => (int) env('VTH_ANALYTICS_READS_PER_MINUTE', 60)")
        ->and(config('vth.assessment.writes_per_minute'))->toBeInt()->toBeGreaterThan(0)
        ->and(config('vth.analytics.reads_per_minute'))->toBeInt()->toBeGreaterThan(0);
});

it('keeps every schema-bound Phase 5 value within its bound', function () {
    $m = config('vth.misconceptions');
    $p = config('vth.practice');
    $a = config('vth.assessment');
    $an = config('vth.analytics');

    expect($m['per_concept_max'])->toBeGreaterThanOrEqual(1)
        ->and($m['per_version_max'])->toBeGreaterThanOrEqual($m['per_concept_max'])->toBeLessThanOrEqual(300)
        ->and($m['title_max'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(120)
        ->and($m['learner_title_max'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(80)
        ->and($m['teacher_tip_max'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(400)
        ->and($m['guardian_tip_max'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(240)
        ->and($m['wrong_numbers_max'])->toBeGreaterThanOrEqual(1)
        ->and($m['recurring_min_dates'])->toBeGreaterThanOrEqual(2)
        ->and($m['recurring_min_lineages'])->toBeGreaterThanOrEqual(2)
        ->and($m['fading_min_clean'])->toBeGreaterThanOrEqual(1)
        ->and($m['fading_min_clean_dates'])->toBeGreaterThanOrEqual(1)
        ->and($p['round_size'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(5)
        ->and($p['set_questions_min'])->toBeGreaterThanOrEqual($p['set_linked_questions_min'])
        ->and($p['set_questions_max'])->toBeGreaterThanOrEqual($p['set_questions_min'])->toBeLessThanOrEqual(config('vth.content.checks.max_per_version'))
        ->and($p['set_linked_questions_min'])->toBeGreaterThanOrEqual(1)
        ->and($p['set_max_blocks'])->toBeGreaterThanOrEqual(1)
        ->and($p['set_max_slides'])->toBeGreaterThanOrEqual(1)
        ->and($p['set_minutes_max'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(30)
        ->and($p['per_day'])->toBeGreaterThanOrEqual($p['per_misconception_per_day'])
        ->and($a['question_set_questions_max'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(20)
        ->and($a['items_min'])->toBeGreaterThanOrEqual(3)
        ->and($a['items_max'])->toBeGreaterThanOrEqual($a['items_min'])->toBeLessThanOrEqual(20)
        ->and($a['window_max_days'])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(30)
        ->and($a['title_max'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(80)
        ->and($a['open_per_class_max'])->toBeGreaterThanOrEqual(1)
        ->and($a['bank_per_page'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(50)
        ->and($an['week_start_iso'])->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(7)
        ->and($an['guardian_weeks'])->toBeGreaterThanOrEqual(1)
        ->and($an['guardian_mistakes_shown'])->toBeGreaterThanOrEqual(1);
});

it('never lets suppression, the stuck-spot floor, the draft limit, the window or the daily practice rule be removed', function () {
    expect(config('vth.analytics.min_group_size'))->toBeInt()->toBeGreaterThanOrEqual(3)
        ->and(config('vth.analytics.stuck_spot_min_students'))->toBeInt()->toBeGreaterThanOrEqual(2)
        ->and(config('vth.assessment.drafts_per_class_max'))->toBeInt()->toBeGreaterThanOrEqual(1)
        ->and(config('vth.misconceptions.window_days'))->toBeInt()->toBeGreaterThanOrEqual(7)
        ->and(config('vth.practice.per_misconception_per_day'))->toBe(1);
});

it('leaves the Phase 4 learning group untouched', function () {
    expect(config('vth.learning'))->not->toHaveKeys(['misconceptions', 'practice', 'assessment', 'analytics'])
        ->and(config('vth.learning.round_size'))->toBe(3);
});
