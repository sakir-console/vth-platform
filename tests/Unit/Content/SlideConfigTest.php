<?php

use Tests\TestCase;

uses(TestCase::class);

/*
| The check question, slide and Lottie limits of spec §6.12 (D-169): the
| pinned defaults and every value held by a CHECK, a column size or a
| pinned TS literal type within its bound; and the raised media upload
| default of D-189.
*/

it('pins the check question limits', function () {
    expect(config('vth.content.checks'))->toBe([
        'max_per_version' => 8, 'lesson_min_when_present' => 2, 'refresher_max' => 3,
        'options_min' => 2, 'options_max' => 4,
        'match_pairs_min' => 3, 'match_pairs_max' => 4, 'order_items_min' => 3, 'order_items_max' => 5,
        'prompt_max' => 300, 'explanation_max' => 500, 'hint_max' => 200, 'option_text_max' => 150, 'feedback_max' => 200,
        'item_text_max' => 80, 'item_feedback_max' => 200, 'blank_marker' => '___',
        'number_min' => -99999, 'number_max' => 99999,
        'required_for_lessons' => false,
    ]);
});

it('pins the slide limits and the generated-deck rule', function () {
    expect(config('vth.content.slides'))->toBe([
        'max_per_variant' => 30, 'max_per_version' => 60, 'refresher_max' => 12, 'small_steps_min' => 2,
        'alt_max' => 600, 'caption_max' => 250, 'transcript_max' => 3000,
        'hold_min_seconds' => 3, 'hold_max_seconds' => 60,
        'generated' => ['max_content_blocks' => 3, 'hold_base_seconds' => 5, 'chars_per_second' => 6,
            'image_seconds' => 4, 'hold_min_seconds' => 6, 'hold_max_seconds' => 60],
    ]);
});

it('pins the Lottie limits and the raised upload default', function () {
    $media = config('vth.content.media');

    expect(array_intersect_key($media, array_flip(array_filter(array_keys($media), fn (string $key): bool => str_starts_with($key, 'lottie_')))))->toBe([
        'lottie_max_bytes' => 1048576, 'lottie_max_depth' => 48, 'lottie_max_nodes' => 200000,
        'lottie_max_layers' => 150, 'lottie_max_precomps' => 50, 'lottie_max_precomp_depth' => 8, 'lottie_max_masks' => 20,
        'lottie_max_layer_instances' => 300, 'lottie_max_parent_depth' => 16,
        'lottie_min_side' => 16, 'lottie_max_side' => 2048, 'lottie_max_frame_rate' => 60, 'lottie_max_seconds' => 60,
        'lottie_max_string' => 256, 'lottie_max_number' => 1000000,
    ])->and((string) file_get_contents(config_path('vth.php')))->toContain("'uploads_per_hour' => (int) env('VTH_CONTENT_MEDIA_UPLOADS_PER_HOUR', 300)");
});

it('keeps every schema-bound content value within its bound', function () {
    $checks = config('vth.content.checks');
    $slides = config('vth.content.slides');
    $media = config('vth.content.media');

    expect($checks['max_per_version'])->toBeLessThanOrEqual(20)
        ->and($checks['options_max'])->toBeLessThanOrEqual(4)
        ->and($checks['options_min'])->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual($checks['options_max'])
        ->and($checks['match_pairs_max'])->toBeLessThanOrEqual(5)
        ->and($checks['order_items_max'])->toBeLessThanOrEqual(5)
        ->and($checks['match_pairs_min'])->toBeGreaterThanOrEqual(3)
        ->and($checks['order_items_min'])->toBeGreaterThanOrEqual(3)
        ->and($checks['item_text_max'])->toBeLessThanOrEqual(80)
        ->and($checks['item_feedback_max'])->toBeLessThanOrEqual(200)
        ->and($checks['prompt_max'])->toBeLessThanOrEqual(300)
        ->and($checks['explanation_max'])->toBeLessThanOrEqual(500)
        ->and($checks['hint_max'])->toBeLessThanOrEqual(200)
        ->and($checks['option_text_max'])->toBeLessThanOrEqual(150)
        ->and($checks['feedback_max'])->toBeLessThanOrEqual(200)
        ->and($checks['number_min'])->toBeGreaterThanOrEqual(-99999)
        ->and($checks['number_max'])->toBeLessThanOrEqual(99999)
        ->and($slides['max_per_variant'])->toBeLessThanOrEqual(40)
        ->and($slides['hold_max_seconds'])->toBeLessThanOrEqual(120)
        ->and($slides['hold_min_seconds'])->toBeGreaterThanOrEqual(3)
        ->and($slides['alt_max'])->toBeLessThanOrEqual(600)
        ->and($slides['caption_max'])->toBeLessThanOrEqual(250)
        ->and($slides['transcript_max'])->toBeLessThanOrEqual(3000)
        ->and($media['lottie_max_seconds'])->toBeLessThanOrEqual(600)
        ->and($media['lottie_max_side'])->toBeLessThanOrEqual(65535)
        ->and($media['lottie_min_side'])->toBeGreaterThanOrEqual(1);
});
