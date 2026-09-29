<?php

use App\Modules\Content\Slides\GeneratedSlide;
use App\Modules\Content\Slides\SlideDeck;
use App\Modules\Content\Slides\SlideTiming;

/*
| The generation rule of decks from blocks (spec §5.8, D-186), framework
| free: slide boundaries from block types and order only, the hold formula
| min(60, max(6, 5 + ⌈chars ÷ 6⌉ + 4 × images)) seconds over the visible
| text in code points, and identical boundaries in both languages.
*/

/**
 * A delivered block of a type with a lineage `b<n>` and a short text.
 *
 * @return array<string, mixed>
 */
function p4Block(string $type, int $n, string $text = 'ক'): array
{
    $base = ['id' => 'row'.$n, 'lineage_id' => 'b'.$n, 'type' => $type];

    return match ($type) {
        'heading', 'callout' => [...$base, 'text' => $text],
        'paragraph' => [...$base, 'spans' => [['text' => $text, 'strong' => false]]],
        'steps' => [...$base, 'items' => [$text]],
        'example' => [...$base, 'problem' => $text, 'steps' => [], 'answer' => null],
        'image' => [...$base, 'decorative' => false, 'alt' => 'অনেক লম্বা বিকল্প লেখা যা গোনা হয় না', 'caption' => null, 'media' => []],
        'audio' => [...$base, 'transcript' => 'অনেক লম্বা লিখিত রূপ যা গোনা হয় না', 'media' => []],
    };
}

/**
 * @param  list<string>  $types
 * @return list<array<string, mixed>>
 */
function p4Blocks(array $types): array
{
    return array_map(fn (string $type, int $index): array => p4Block($type, $index + 1), $types, array_keys($types));
}

/**
 * The slides as lists of block lineages, narration marked with `~`.
 *
 * @param  list<GeneratedSlide>  $slides
 * @return list<list<string>>
 */
function p4Shape(array $slides): array
{
    return array_map(fn (GeneratedSlide $slide): array => [
        ...$slide->blockLineageIds,
        ...($slide->narrationLineageId === null ? [] : ['~'.$slide->narrationLineageId]),
    ], $slides);
}

it('splits block sequences into slides by the exact rule', function (array $types, array $expected) {
    $slides = SlideDeck::fromBlocks(p4Blocks($types), new SlideTiming);

    expect(p4Shape($slides))->toBe($expected)
        ->and(array_map(fn (GeneratedSlide $slide): int => $slide->index, $slides))->toBe($expected === [] ? [] : range(1, count($expected)));
})->with([
    'the heading example of §5.8' => [
        ['heading', 'paragraph', 'image', 'heading', 'steps', 'paragraph', 'paragraph', 'paragraph'],
        [['b1', 'b2', 'b3'], ['b4', 'b5', 'b6', 'b7'], ['b8']],
    ],
    'a second audio starts a slide as its narration' => [
        ['paragraph', 'audio', 'audio', 'paragraph'],
        [['b1', '~b2'], ['b4', '~b3']],
    ],
    'two images' => [['image', 'image'], [['b1'], ['b2']]],
    'three images in a row' => [['image', 'image', 'image'], [['b1'], ['b2'], ['b3']]],
    'an image after two paragraphs joins them' => [['paragraph', 'paragraph', 'image', 'paragraph'], [['b1', 'b2', 'b3'], ['b4']]],
    'headings back to back' => [['heading', 'heading', 'paragraph'], [['b1'], ['b2', 'b3']]],
    'a leading audio block' => [['audio', 'paragraph', 'paragraph'], [['b2', 'b3', '~b1']]],
    'a trailing audio-only slide' => [['paragraph', 'audio', 'audio'], [['b1', '~b2'], ['~b3']]],
    'callouts and examples are content blocks' => [['callout', 'example', 'steps', 'callout'], [['b1', 'b2', 'b3'], ['b4']]],
    'no blocks' => [[], []],
]);

it('keys a slide by its first block, narration included', function () {
    $slides = SlideDeck::fromBlocks(p4Blocks(['paragraph', 'audio', 'audio', 'paragraph']), new SlideTiming);

    expect($slides[0]->key)->toBe('b1')
        ->and($slides[1]->key)->toBe('b3')
        ->and($slides[1]->blockLineageIds)->toBe(['b4'])
        ->and($slides[1]->narrationLineageId)->toBe('b3')
        ->and($slides[1]->toArray())->toBe([
            'kind' => 'blocks', 'index' => 2, 'key' => 'b3', 'hold_ms' => 6000, 'block_lineage_ids' => ['b4'], 'narration_lineage_id' => 'b3',
        ]);
});

it('makes four slides of a refresher of twelve paragraphs', function () {
    $slides = SlideDeck::fromBlocks(p4Blocks(array_fill(0, 12, 'paragraph')), new SlideTiming);

    expect($slides)->toHaveCount(4)
        ->and(array_map(fn (GeneratedSlide $slide): int => count($slide->blockLineageIds), $slides))->toBe([3, 3, 3, 3]);
});

it('handles 40 blocks', function () {
    $types = [];

    for ($i = 0; $i < 40; $i++) {
        $types[] = ['heading', 'paragraph', 'image', 'audio', 'steps'][$i % 5];
    }

    $slides = SlideDeck::fromBlocks(p4Blocks($types), new SlideTiming);

    expect($slides)->toHaveCount(8)
        ->and(array_merge(...array_map(fn (GeneratedSlide $slide): array => $slide->blockLineageIds, $slides)))->toHaveCount(32);
});

it('computes the hold at its minimum, its maximum and with images', function (array $blocks, int $holdMs) {
    expect(SlideDeck::fromBlocks($blocks, new SlideTiming)[0]->holdMs)->toBe($holdMs);
})->with([
    'the minimum of 6 s' => [[p4Block('paragraph', 1, 'ক')], 6000],
    '5 + ⌈12 ÷ 6⌉ = 7 s' => [[p4Block('paragraph', 1, str_repeat('ক', 12))], 7000],
    '5 + ⌈13 ÷ 6⌉ = 8 s' => [[p4Block('paragraph', 1, str_repeat('ক', 13))], 8000],
    'an image adds 4 s; alt text is not counted' => [[p4Block('paragraph', 1, str_repeat('ক', 12)), p4Block('image', 2)], 11000],
    'a caption is counted' => [[[...p4Block('image', 1), 'caption' => str_repeat('ক', 6)]], 10000],
    'a transcript is not counted' => [[p4Block('paragraph', 1, 'ক'), p4Block('audio', 2)], 6000],
    'the maximum of 60 s' => [[p4Block('paragraph', 1, str_repeat('ক', 2000))], 60000],
    'example problem, steps and answer' => [[['id' => 'r', 'lineage_id' => 'b1', 'type' => 'example', 'problem' => str_repeat('ক', 6), 'steps' => [str_repeat('ক', 6)], 'answer' => str_repeat('ক', 6)]], 8000],
]);

it('counts code points of Bangla text, a conjunct by its code points', function () {
    // ক্ষ is ক + ্ + ষ: three code points.
    $conjunct = 'ক্ষ';

    expect(SlideDeck::chars(p4Block('paragraph', 1, $conjunct)))->toBe(3)
        ->and(SlideDeck::chars(p4Block('heading', 1, str_repeat($conjunct, 4))))->toBe(12)
        ->and(SlideDeck::fromBlocks([p4Block('paragraph', 1, str_repeat($conjunct, 5))], new SlideTiming)[0]->holdMs)->toBe(8000);
});

it('splits the Bangla and English deliveries of one version at the same boundaries', function () {
    $types = ['heading', 'paragraph', 'image', 'audio', 'paragraph', 'paragraph', 'heading', 'steps'];
    $bangla = array_map(fn (string $type, int $index): array => p4Block($type, $index + 1, 'বাংলা লেখা'), $types, array_keys($types));
    $english = array_map(fn (string $type, int $index): array => p4Block($type, $index + 1, 'A much longer English text'), $types, array_keys($types));

    $bn = SlideDeck::fromBlocks($bangla, new SlideTiming);
    $en = SlideDeck::fromBlocks($english, new SlideTiming);

    expect(p4Shape($bn))->toBe(p4Shape($en))
        ->and(array_map(fn (GeneratedSlide $slide): string => $slide->key, $bn))->toBe(array_map(fn (GeneratedSlide $slide): string => $slide->key, $en))
        ->and($bn[0]->holdMs)->not->toBe($en[0]->holdMs);
});

it('uses the configured numbers', function () {
    $timing = new SlideTiming(maxContentBlocks: 2, holdBaseSeconds: 1, charsPerSecond: 1, imageSeconds: 0, holdMinSeconds: 1, holdMaxSeconds: 5);

    $slides = SlideDeck::fromBlocks(p4Blocks(['paragraph', 'paragraph', 'paragraph']), $timing);

    expect(p4Shape($slides))->toBe([['b1', 'b2'], ['b3']])
        ->and($slides[0]->holdMs)->toBe(3000);
});
