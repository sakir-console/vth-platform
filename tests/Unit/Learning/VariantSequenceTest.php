<?php

use App\Modules\Learning\Support\VariantSequence;

/*
| "I didn't understand" (D-160, spec §6.3): the fixed order over the
| non-empty variants, cycling through the alternatives, never back to
| primary; and when help may appear.
*/

const P4_ALL_VARIANTS = ['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'];

it('moves to the next non-empty variant and cycles through the alternatives', function (array $available, string $current, string $next) {
    expect(VariantSequence::next($available, $current))->toBe($next);
})->with([
    'primary to the first alternative' => [P4_ALL_VARIANTS, 'primary', 'simpler_words'],
    'simpler words to drawing' => [P4_ALL_VARIANTS, 'simpler_words', 'drawing'],
    'drawing to real life' => [P4_ALL_VARIANTS, 'drawing', 'real_life'],
    'real life to small steps' => [P4_ALL_VARIANTS, 'real_life', 'small_steps'],
    'the last alternative cycles to the first, not to primary' => [P4_ALL_VARIANTS, 'small_steps', 'simpler_words'],
    'empty variants are skipped' => [['primary', 'drawing', 'small_steps'], 'primary', 'drawing'],
    'an empty variant between two is skipped' => [['primary', 'drawing', 'small_steps'], 'drawing', 'small_steps'],
    'cycling with gaps' => [['primary', 'drawing', 'small_steps'], 'small_steps', 'drawing'],
    'a primary-only version shows primary again' => [['primary'], 'primary', 'primary'],
    'one alternative cycles to itself' => [['primary', 'real_life'], 'real_life', 'real_life'],
    'a current variant that is not available moves to the next one after it' => [['primary', 'real_life'], 'simpler_words', 'real_life'],
    'the available list order does not matter' => [['small_steps', 'primary', 'drawing'], 'primary', 'drawing'],
    'a version whose primary is empty starts at its first alternative' => [['drawing', 'real_life'], 'primary', 'drawing'],
]);

it('lists the alternatives in the fixed order without primary', function () {
    expect(VariantSequence::alternatives(['small_steps', 'primary', 'simpler_words']))->toBe(['simpler_words', 'small_steps'])
        ->and(VariantSequence::alternatives(['primary']))->toBe([])
        ->and(VariantSequence::ordered(['drawing', 'unknown', 'primary', 'drawing']))->toBe(['primary', 'drawing']);
});

it('keeps the seen variants as a bit mask of Variant::values()', function () {
    expect(VariantSequence::bit('primary'))->toBe(1)
        ->and(VariantSequence::bit('simpler_words'))->toBe(2)
        ->and(VariantSequence::bit('small_steps'))->toBe(16)
        ->and(VariantSequence::bit('unknown'))->toBe(0)
        ->and(VariantSequence::mask(P4_ALL_VARIANTS))->toBe(31)
        ->and(VariantSequence::mask(['primary', 'drawing']))->toBe(5)
        ->and(VariantSequence::seen(5))->toBe(['primary', 'drawing'])
        ->and(VariantSequence::seen(0))->toBe([]);
});

it('offers help only after every variant was shown and the child asked once per alternative', function (array $available, int $mask, int $taps, bool $allSeen) {
    expect(VariantSequence::allSeen($available, $mask, $taps))->toBe($allSeen);
})->with([
    'a primary-only lesson at the start' => [['primary'], 1, 0, false],
    'a primary-only lesson after one tap' => [['primary'], 1, 1, true],
    'four variants after two taps' => [['primary', 'simpler_words', 'drawing', 'real_life'], 7, 2, false],
    'four variants after the third tap' => [['primary', 'simpler_words', 'drawing', 'real_life'], 15, 3, true],
    'three taps but one variant not yet shown' => [['primary', 'simpler_words', 'drawing', 'real_life'], 7, 3, false],
    'two variants after one tap' => [['primary', 'drawing'], 5, 1, true],
    'extra bits outside the available variants do not matter' => [['primary', 'drawing'], 31, 1, true],
]);
