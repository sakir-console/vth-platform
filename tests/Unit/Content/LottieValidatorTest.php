<?php

/*
| The Lottie validator (Phase 4, spec §5.9, D-188), framework free with
| explicit limits: one case per refusal reason at its boundaries, the
| references, instances, parenting, strings and duration rules, the
| conservative flashing rule (per instance and across instances), the
| idempotent normalisation, and a seeded fuzz of 500 mutations.
*/

require_once __DIR__.'/../../Helpers/Lottie.php';

use App\Modules\Content\Media\LottieLimits;
use App\Modules\Content\Media\LottieResult;
use App\Modules\Content\Media\LottieValidator;

/**
 * @param  array<string, mixed>|string  $document
 */
function p4Inspect(array|string $document, ?LottieLimits $limits = null): LottieResult
{
    return LottieValidator::inspect(is_string($document) ? $document : lottieBytes($document), $limits ?? new LottieLimits);
}

/**
 * @param  array<string, mixed>|string  $document
 */
function p4Reason(array|string $document, ?LottieLimits $limits = null): ?string
{
    return p4Inspect($document, $limits)->reason;
}

/**
 * The shape layer of lottieDocument() with overrides (a null override removes the key).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function p4Layer(array $overrides = []): array
{
    $layer = lottieDocument()['layers'][0];

    foreach ($overrides as $key => $value) {
        if ($value === null) {
            unset($layer[$key]);
        } else {
            $layer[$key] = $value;
        }
    }

    return $layer;
}

/**
 * A full-frame solid layer visible from `$in` to `$out`.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function p4Solid(int $in, int $out, string $colour = '#000000', array $overrides = []): array
{
    return [...p4Layer(['ty' => 1, 'shapes' => null, 'ind' => null, 'ip' => $in, 'op' => $out]), 'nm' => 'solid', 'sc' => $colour, 'sw' => 200, 'sh' => 200, ...$overrides];
}

/**
 * A precomposition layer referencing an asset.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function p4Precomp(string $refId, array $overrides = []): array
{
    return [...p4Layer(['ty' => 0, 'shapes' => null, 'ind' => null]), 'nm' => 'precomposition', 'refId' => $refId, 'w' => 200, 'h' => 200, ...$overrides];
}

/**
 * A precomposition asset.
 *
 * @param  list<array<string, mixed>>  $layers
 * @return array<string, mixed>
 */
function p4Asset(string $id, array $layers): array
{
    return ['id' => $id, 'nm' => 'asset '.$id, 'layers' => $layers];
}

/**
 * An animated property with keyframes at the given frames.
 *
 * @param  list<array{0: int|float, 1: mixed}>  $frames  [frame, start value]
 * @return array<string, mixed>
 */
function p4Animated(array $frames, bool $hold = false): array
{
    return ['a' => 1, 'k' => array_map(fn (array $frame): array => ['t' => $frame[0], 's' => $frame[1], ...($hold ? ['h' => 1] : [])], $frames)];
}

/**
 * Counts every value of a decoded document, as rule 3 does.
 */
function p4CountValues(mixed $value): int
{
    $count = 0;
    $stack = [$value];

    while ($stack !== []) {
        $node = array_pop($stack);
        $count++;

        if (is_object($node)) {
            $node = get_object_vars($node);
        }

        if (is_array($node)) {
            foreach ($node as $child) {
                $stack[] = $child;
            }
        }
    }

    return $count;
}

/**
 * Nested lists around a zero, `$levels` deep.
 */
function p4Nested(int $levels): mixed
{
    $value = 0;

    for ($i = 0; $i < $levels; $i++) {
        $value = [$value];
    }

    return $value;
}

it('accepts a minimal document and normalises it idempotently', function () {
    $layer = p4Layer(['ln' => 'app', 'cl' => 'panel', 'tg' => 'div']);
    $layer['ks']['sk'] = new stdClass;
    $document = lottieDocument(['meta' => ['g' => 'LottieFiles'], 'props' => new stdClass, 'layers' => [$layer]]);
    $result = p4Inspect($document);
    $normalised = json_decode((string) $result->json, true);

    expect($result->passed())->toBeTrue()
        ->and([$result->width, $result->height, $result->durationMs])->toBe([200, 200, 2000])
        ->and(array_keys($normalised))->not->toContain('meta')->not->toContain('props')
        ->and(array_keys($normalised['layers'][0]))->not->toContain('ln')->not->toContain('cl')->not->toContain('tg')
        ->and($result->json)->toContain('"sk":{}')
        ->and($result->json)->not->toContain('LottieFiles');

    $again = p4Inspect((string) $result->json);

    expect($again->passed())->toBeTrue()
        ->and($again->json)->toBe($result->json);

    // One leading byte-order mark is removed.
    expect(p4Inspect("\xEF\xBB\xBF".lottieBytes(lottieDocument()))->passed())->toBeTrue();
});

it('removes the DOM hooks from shape items inside a precomposition', function () {
    $inner = p4Layer(['ind' => 1]);
    $inner['shapes'][0]['ln'] = 'variant-heading';
    $inner['shapes'][0]['it'][1]['cl'] = 'btn';
    $inner['shapes'][0]['it'][] = ['ty' => 'gs', 'nm' => 'gradient stroke', 'ln' => 'app', 'cl' => 'x', 'o' => ['a' => 0, 'k' => 100], 'w' => ['a' => 0, 'k' => 2]];
    $document = lottieDocument(['assets' => [p4Asset('a', [$inner])], 'layers' => [p4Precomp('a', ['ind' => 1])]]);

    $result = p4Inspect($document);

    expect($result->passed())->toBeTrue()
        ->and($result->json)->not->toContain('"ln"')->not->toContain('"cl"')->not->toContain('variant-heading');
});

it('refuses each reason at its boundary', function (callable $document, ?string $reason, ?LottieLimits $limits = null) {
    expect(p4Reason($document(), $limits))->toBe($reason);
})->with([
    // 1. Size.
    '1 MiB accepted' => [fn () => str_pad(lottieBytes(lottieDocument()), 1024 * 1024, ' '), null],
    '1 MiB + 1 refused' => [fn () => str_pad(lottieBytes(lottieDocument()), 1024 * 1024 + 1, ' '), 'too_large'],
    // 2. JSON.
    'a syntax error' => [fn () => '{"v": "5.7.4",', 'invalid_json'],
    'invalid UTF-8' => [fn () => str_replace('VTH test circle', "VTH \xFF circle", lottieBytes(lottieDocument())), 'invalid_json'],
    'depth 48 accepted' => [fn () => lottieDocument(['markers' => [p4Nested(45)]]), null],
    'depth 49 refused' => [fn () => lottieDocument(['markers' => [p4Nested(46)]]), 'too_deep'],
    // 3. Values.
    '200 000 values accepted' => [fn () => lottieDocument(['markers' => array_fill(0, 200000 - p4CountValues(json_decode(lottieBytes(lottieDocument(['markers' => []])))), 0)]), null],
    '200 001 values refused' => [fn () => lottieDocument(['markers' => array_fill(0, 200001 - p4CountValues(json_decode(lottieBytes(lottieDocument(['markers' => []])))), 0)]), 'too_many_nodes'],
    // 4. Shape.
    'a top-level array' => [fn () => '[1, 2]', 'not_lottie'],
    'no version' => [fn () => lottieDocument(['v' => null]), 'not_lottie'],
    'a width that is not whole' => [fn () => lottieDocument(['w' => 200.5]), 'not_lottie'],
    'no layers' => [fn () => lottieDocument(['layers' => []]), 'not_lottie'],
    'a frame rate string' => [fn () => lottieDocument(['fr' => '30']), 'not_lottie'],
    // 5. Top-level keys.
    'an unknown top-level key' => [fn () => lottieDocument(['slots' => ['a' => 1]]), 'unknown_key'],
    // 6. Frame rate.
    'fr 0' => [fn () => lottieDocument(['fr' => 0]), 'frame_rate'],
    'fr 60' => [fn () => lottieDocument(['fr' => 60]), null],
    'fr 61' => [fn () => lottieDocument(['fr' => 61]), 'frame_rate'],
    // 7. Duration.
    '60 seconds' => [fn () => lottieDocument(['op' => 1800]), null],
    '60 seconds and one frame' => [fn () => lottieDocument(['op' => 1801]), 'duration'],
    'half a frame' => [fn () => lottieDocument(['ip' => 0, 'op' => 0.5]), 'duration'],
    // 8. Dimensions.
    '15 px' => [fn () => lottieDocument(['w' => 15]), 'dimensions'],
    '16 px' => [fn () => lottieDocument(['w' => 16, 'h' => 16]), null],
    '2048 px' => [fn () => lottieDocument(['w' => 2048, 'h' => 2048]), null],
    '2049 px' => [fn () => lottieDocument(['h' => 2049]), 'dimensions'],
    // 9. 3D.
    '3D at the root' => [fn () => lottieDocument(['ddd' => 1]), 'three_d'],
    '3D on a nested precomposition layer' => [fn () => lottieDocument(['assets' => [p4Asset('a', [p4Layer(['ddd' => 1])])], 'layers' => [p4Precomp('a')]]), 'three_d'],
    // 10. Layer types.
    'an image layer (2)' => [fn () => lottieDocument(['layers' => [p4Layer(['ty' => 2])]]), 'layer_type'],
    'a text layer (5)' => [fn () => lottieDocument(['layers' => [p4Layer(['ty' => 5])]]), 'layer_type'],
    'an audio layer (6)' => [fn () => lottieDocument(['layers' => [p4Layer(['ty' => 6])]]), 'layer_type'],
    'a camera layer (13)' => [fn () => lottieDocument(['layers' => [p4Layer(['ty' => 13])]]), 'layer_type'],
    // 11. Definitions.
    '150 layers' => [fn () => lottieDocument(['layers' => array_map(fn (int $n) => p4Layer(['ind' => $n]), range(1, 150))]), null],
    '151 layers' => [fn () => lottieDocument(['layers' => array_map(fn (int $n) => p4Layer(['ind' => $n]), range(1, 151))]), 'too_many_layers'],
    '20 masks' => [fn () => lottieDocument(['layers' => [p4Layer(['masksProperties' => array_fill(0, 20, ['mode' => 'a'])])]]), null],
    '21 masks' => [fn () => lottieDocument(['layers' => [p4Layer(['masksProperties' => array_fill(0, 21, ['mode' => 'a'])])]]), 'too_many_layers'],
    // 12. Expressions.
    'an expression in a transform' => [function () {
        $layer = p4Layer();
        $layer['ks']['p']['x'] = 'wiggle(2, 10)';

        return lottieDocument(['layers' => [$layer]]);
    }, 'expressions'],
    'an expression in a shape in a group in a precomposition' => [function () {
        $inner = p4Layer();
        $inner['shapes'][0]['it'][0]['s']['x'] = 'time * 2';

        return lottieDocument(['assets' => [p4Asset('a', [$inner])], 'layers' => [p4Precomp('a')]]);
    }, 'expressions'],
    'an expression in a keyframe' => [function () {
        $layer = p4Layer();
        $layer['ks']['r'] = ['a' => 1, 'k' => [['t' => 0, 's' => [0], 'x' => 'value'], ['t' => 30, 's' => [90]]]];

        return lottieDocument(['layers' => [$layer]]);
    }, 'expressions'],
    'a numeric easing x' => [function () {
        $layer = p4Layer();
        $layer['ks']['r'] = ['a' => 1, 'k' => [['t' => 0, 's' => [0], 'o' => ['x' => [0.3], 'y' => [0]], 'i' => ['x' => [0.7], 'y' => [1]]], ['t' => 30, 's' => [90]]]];

        return lottieDocument(['layers' => [$layer]]);
    }, null],
    // 13. Effects.
    'effects' => [fn () => lottieDocument(['layers' => [p4Layer(['ef' => [['ty' => 5, 'nm' => 'blur']]])]]), 'effects'],
    'layer styles' => [fn () => lottieDocument(['layers' => [p4Layer(['sy' => [['ty' => 1]]])]]), 'effects'],
    'no effects' => [fn () => lottieDocument(['layers' => [p4Layer(['ef' => []])]]), null],
    'a repeater' => [function () {
        $layer = p4Layer();
        $layer['shapes'][0]['it'][] = ['ty' => 'rp', 'nm' => 'repeater', 'c' => ['a' => 0, 'k' => 3]];

        return lottieDocument(['layers' => [$layer]]);
    }, 'effects'],
    // 14. Assets.
    'an embedded image with a data URI' => [fn () => lottieDocument(['assets' => [['id' => 'image_0', 'w' => 10, 'h' => 10, 'u' => '', 'p' => 'data:image/png;base64,iVBORw0KGgo=', 'e' => 1]]]), 'image_asset'],
    'an external image' => [fn () => lottieDocument(['assets' => [['id' => 'image_0', 'w' => 10, 'h' => 10, 'u' => 'https://example.invalid/', 'p' => 'a.png']]]), 'image_asset'],
    'an image sequence' => [fn () => lottieDocument(['assets' => [['id' => 'sequence_0', 'layers' => [], 't' => 'seq']]]), 'image_asset'],
    // 15. Nothing outside the file.
    'javascript: in a layer name' => [fn () => lottieDocument(['layers' => [p4Layer(['nm' => 'javascript:alert(1)'])]]), 'external_reference'],
    'an upper-case web address' => [fn () => lottieDocument(['nm' => 'HTTPS://example.invalid']), 'external_reference'],
    'javascript: behind a no-break space' => [fn () => lottieDocument(['nm' => "\u{00A0}javascript:x"]), 'external_reference'],
    'javascript: behind a zero-width space' => [fn () => lottieDocument(['nm' => "java\u{200B}script:x"]), 'external_reference'],
    'a CSS escape' => [fn () => lottieDocument(['nm' => 'u\\72l(x)']), 'external_reference'],
    'a protocol-relative reference' => [fn () => lottieDocument(['nm' => '//evil.example']), 'external_reference'],
    'a url() solid colour' => [fn () => lottieDocument(['layers' => [p4Solid(0, 60, 'url(//evil.example/p.svg#a)')]]), 'external_reference'],
    'a same-origin url() solid colour' => [fn () => lottieDocument(['layers' => [p4Solid(0, 60, 'url(/api/v1/x#y)')]]), 'external_reference'],
    // 16. Fonts.
    'a font list' => [fn () => lottieDocument(['fonts' => ['list' => [['fName' => 'Kalpurush']]]]), 'fonts'],
    'glyphs' => [fn () => lottieDocument(['chars' => [['ch' => 'a']]]), 'fonts'],
    'an empty font list' => [fn () => lottieDocument(['fonts' => ['list' => []], 'chars' => []]), null],
    // 17. Precomposition references.
    'a cycle A → B → A' => [fn () => lottieDocument(['assets' => [p4Asset('a', [p4Precomp('b')]), p4Asset('b', [p4Precomp('a')])], 'layers' => [p4Precomp('a')]]), 'precomp_reference'],
    'a missing refId' => [fn () => lottieDocument(['layers' => [p4Precomp('missing')]]), 'precomp_reference'],
    'a refId that is not a string' => [fn () => lottieDocument(['assets' => [p4Asset('a', [p4Layer()])], 'layers' => [p4Precomp('a', ['refId' => 1])]]), 'precomp_reference'],
    'two assets with one id, the first referencing it' => [fn () => lottieDocument(['assets' => [p4Asset('a', [p4Precomp('a')]), p4Asset('a', [p4Layer()])], 'layers' => [p4Precomp('a')]]), 'precomp_reference'],
    // 18. Parenting.
    'a parent 2-cycle' => [fn () => lottieDocument(['layers' => [p4Layer(['ind' => 1, 'parent' => 2]), p4Layer(['ind' => 2, 'parent' => 1])]]), 'parent_reference'],
    'a self-parent' => [fn () => lottieDocument(['layers' => [p4Layer(['ind' => 1, 'parent' => 1])]]), 'parent_reference'],
    'a dangling parent' => [fn () => lottieDocument(['layers' => [p4Layer(['ind' => 1, 'parent' => 7])]]), 'parent_reference'],
    'a dangling tp' => [fn () => lottieDocument(['layers' => [p4Layer(['ind' => 1]), p4Layer(['ind' => 2, 'tp' => 9])]]), 'parent_reference'],
    'a duplicate ind' => [fn () => lottieDocument(['layers' => [p4Layer(['ind' => 1]), p4Layer(['ind' => 1])]]), 'parent_reference'],
    'a parent chain of 16 links' => [fn () => lottieDocument(['layers' => array_map(fn (int $n) => p4Layer(['ind' => $n, ...($n < 17 ? ['parent' => $n + 1] : [])]), range(1, 17))]), null],
    'a parent chain of 17 links' => [fn () => lottieDocument(['layers' => array_map(fn (int $n) => p4Layer(['ind' => $n, ...($n < 18 ? ['parent' => $n + 1] : [])]), range(1, 18))]), 'parent_reference'],
    'a parent in another composition' => [fn () => lottieDocument(['assets' => [p4Asset('a', [p4Layer(['ind' => 5, 'parent' => 1])])], 'layers' => [p4Precomp('a', ['ind' => 1])]]), 'parent_reference'],
    // 20. Values.
    'an infinite number' => [fn () => str_replace('"markers":[]', '"markers":[1e400]', lottieBytes(lottieDocument())), 'value_range'],
    'a number of 1 000 000' => [fn () => lottieDocument(['markers' => [1000000]]), null],
    'a number of 1 000 001' => [fn () => lottieDocument(['markers' => [1000001]]), 'value_range'],
    'a name of 256 characters' => [fn () => lottieDocument(['nm' => str_repeat('ক', 256)]), null],
    'a name of 257 characters' => [fn () => lottieDocument(['nm' => str_repeat('ক', 257)]), 'value_range'],
    'a __proto__ key' => [fn () => str_replace('"markers":[]', '"markers":[{"__proto__":1}]', lottieBytes(lottieDocument())), 'value_range'],
    'a string under an unknown key' => [fn () => lottieDocument(['layers' => [p4Layer(['hd' => 'yes'])]]), 'value_range'],
    'a five-digit colour' => [fn () => lottieDocument(['layers' => [p4Solid(0, 60, '#12345')]]), 'value_range'],
    'a six-digit colour' => [fn () => lottieDocument(['layers' => [p4Solid(0, 60, '#1a2B3c')]]), null],
    // 21. Time remapping.
    'time remapping' => [fn () => lottieDocument(['assets' => [p4Asset('a', [p4Layer()])], 'layers' => [p4Precomp('a', ['tm' => ['a' => 0, 'k' => 0]])]]), 'time_remap'],
]);

it('counts rendered instances through every precomposition reference', function (callable $document, ?string $reason, ?LottieLimits $limits = null) {
    expect(p4Reason($document(), $limits))->toBe($reason);
})->with([
    '8 nested compositions of 18 layers each' => [function () {
        $assets = [p4Asset('a7', array_fill(0, 18, p4Layer(['ind' => null])))];

        for ($level = 6; $level >= 1; $level--) {
            $assets[] = p4Asset('a'.$level, array_fill(0, 18, p4Precomp('a'.($level + 1))));
        }

        return lottieDocument(['assets' => $assets, 'layers' => array_fill(0, 18, p4Precomp('a1'))]);
    }, 'too_many_layers'],
    'a diamond counted once per reference (154 instances, limit 154)' => [fn () => lottieDocument([
        'assets' => [p4Asset('b', array_fill(0, 75, p4Layer(['ind' => null]))), p4Asset('a', [p4Precomp('b')])],
        'layers' => [p4Precomp('a'), p4Precomp('a')],
    ]), null, new LottieLimits(maxLayerInstances: 154)],
    'a diamond counted once per reference (154 instances, limit 153)' => [fn () => lottieDocument([
        'assets' => [p4Asset('b', array_fill(0, 75, p4Layer(['ind' => null]))), p4Asset('a', [p4Precomp('b')])],
        'layers' => [p4Precomp('a'), p4Precomp('a')],
    ]), 'too_many_layers', new LottieLimits(maxLayerInstances: 153)],
    '300 instances' => [fn () => lottieDocument([
        'assets' => [p4Asset('a', array_fill(0, 99, p4Layer(['ind' => null])))],
        'layers' => array_fill(0, 3, p4Precomp('a')),
    ]), null],
    '301 instances' => [fn () => lottieDocument([
        'assets' => [p4Asset('a', array_fill(0, 99, p4Layer(['ind' => null])))],
        'layers' => [...array_fill(0, 3, p4Precomp('a')), p4Layer(['ind' => null])],
    ]), 'too_many_layers'],
    '20 masks per instance' => [fn () => lottieDocument([
        'assets' => [p4Asset('a', [p4Layer(['masksProperties' => array_fill(0, 5, ['mode' => 'a'])])])],
        'layers' => array_fill(0, 4, p4Precomp('a')),
    ]), null],
    '21 masks per instance' => [fn () => lottieDocument([
        'assets' => [p4Asset('a', [p4Layer(['masksProperties' => array_fill(0, 7, ['mode' => 'a'])])])],
        'layers' => array_fill(0, 3, p4Precomp('a')),
    ]), 'too_many_layers'],
    '21 track mattes per instance' => [fn () => lottieDocument([
        'assets' => [p4Asset('a', array_fill(0, 7, p4Layer(['ind' => null, 'tt' => 1])))],
        'layers' => array_fill(0, 3, p4Precomp('a')),
    ]), 'too_many_layers'],
    'precompositions nested 8 deep' => [function () {
        $assets = [p4Asset('a8', [p4Layer()])];

        for ($level = 7; $level >= 1; $level--) {
            $assets[] = p4Asset('a'.$level, [p4Precomp('a'.($level + 1))]);
        }

        return lottieDocument(['assets' => $assets, 'layers' => [p4Precomp('a1')]]);
    }, null],
    'precompositions nested 9 deep' => [function () {
        $assets = [p4Asset('a9', [p4Layer()])];

        for ($level = 8; $level >= 1; $level--) {
            $assets[] = p4Asset('a'.$level, [p4Precomp('a'.($level + 1))]);
        }

        return lottieDocument(['assets' => $assets, 'layers' => [p4Precomp('a1')]]);
    }, 'too_many_layers'],
]);

it('accepts one frame at 60 fps with a duration of 17 ms', function () {
    $result = p4Inspect(lottieDocument(['fr' => 60, 'ip' => 0, 'op' => 1, 'layers' => [p4Layer(['op' => 1])]]));

    expect($result->passed())->toBeTrue()
        ->and($result->durationMs)->toBe(17);
});

// ---------------------------------------------------------------------------
// Flashing (WCAG 2.3.1)
// ---------------------------------------------------------------------------

it('counts the opacity transitions of one layer in any second', function (int $keyframes, ?string $reason) {
    $frames = array_map(fn (int $n): array => [$n * 4, [$n % 2 === 0 ? 0 : 100]], range(0, $keyframes - 1));
    $layer = p4Layer(['op' => 90]);
    $layer['ks']['o'] = p4Animated($frames);

    expect(p4Reason(lottieDocument(['op' => 90, 'layers' => [$layer]])))->toBe($reason);
})->with([
    '6 transitions' => [7, null],
    '7 transitions' => [8, 'flashing'],
]);

it('ignores opacity changes below 20 points', function () {
    $frames = array_map(fn (int $n): array => [$n * 2, [$n % 2 === 0 ? 50 : 69]], range(0, 20));
    $layer = p4Layer(['op' => 90]);
    $layer['ks']['o'] = p4Animated($frames);

    expect(p4Reason(lottieDocument(['op' => 90, 'layers' => [$layer]])))->toBeNull();
});

it('counts hold keyframes that change a fill colour', function (int $changes, ?string $reason) {
    $frames = array_map(fn (int $n): array => [$n * 4, $n % 2 === 0 ? [0, 0, 0, 1] : [1, 1, 1, 1]], range(0, $changes));
    $layer = p4Layer(['op' => 90]);
    $layer['shapes'][0]['it'][1]['c'] = p4Animated($frames, true);

    expect(p4Reason(lottieDocument(['op' => 90, 'layers' => [$layer]])))->toBe($reason);
})->with([
    '6 changes' => [6, null],
    '7 changes' => [7, 'flashing'],
]);

it('counts transitions over the repetitions of a short looping composition', function (int $frames, ?string $reason) {
    $layer = p4Layer(['op' => $frames]);
    $layer['ks']['o'] = p4Animated([[0, [0]], [2, [100]], [6, [0]]], true);

    expect(p4Reason(lottieDocument(['op' => $frames, 'layers' => [$layer]])))->toBe($reason);
})->with([
    'a 10-frame loop at 30 fps (6 a second)' => [10, null],
    'an 8-frame loop at 30 fps (7.5 a second)' => [8, 'flashing'],
]);

it('counts the visibility edges of a layer over its repetitions', function () {
    expect(p4Reason(lottieDocument(['op' => 8, 'layers' => [p4Layer(['ip' => 2, 'op' => 6])]])))->toBe('flashing')
        ->and(p4Reason(lottieDocument(['op' => 60, 'layers' => [p4Layer(['ip' => 2, 'op' => 6])]])))->toBeNull();
});

it('refuses multi-layer strobes', function (callable $document) {
    expect(p4Reason($document()))->toBe('flashing');
})->with([
    '15 alternating solids, 4 frames each' => [fn () => lottieDocument([
        'layers' => array_map(fn (int $n) => p4Solid($n * 4, $n * 4 + 4, $n % 2 === 0 ? '#000000' : '#ffffff'), range(0, 14)),
    ])],
    'one 4-frame precomposition referenced by 15 staggered layers' => [fn () => lottieDocument([
        'assets' => [p4Asset('flash', [p4Solid(0, 4, '#ffffff')])],
        'layers' => array_map(fn (int $n) => p4Precomp('flash', ['ip' => 0, 'op' => 60, 'st' => $n * 4]), range(0, 14)),
    ])],
    'solids stacked 4 frames apart that never disappear' => [fn () => lottieDocument([
        'layers' => [...array_map(fn (int $n) => p4Solid($n * 4, 60, $n % 2 === 0 ? '#ffffff' : '#000000'), range(14, 1, -1)), p4Solid(0, 60, '#000000')],
    ])],
    '7 layers appearing 4 frames apart and staying' => [fn () => lottieDocument([
        'op' => 90,
        'layers' => array_map(fn (int $n) => p4Layer(['ind' => null, 'ip' => $n * 4, 'op' => 90]), range(1, 7)),
    ])],
]);

it('accepts appearances spaced at least a sixth of a second apart, counting shared edge frames once', function () {
    // 6 layers appearing 5 frames apart and staying: 6 edge frames in the busiest window, the wrap included.
    $spaced = lottieDocument(['op' => 90, 'layers' => array_map(fn (int $n) => p4Layer(['ind' => null, 'ip' => $n * 5, 'op' => 90]), range(1, 6))]);
    // The same edges made by two layers each.
    $doubled = lottieDocument(['op' => 90, 'layers' => array_map(fn (int $n) => p4Layer(['ind' => null, 'ip' => intdiv($n + 1, 2) * 5, 'op' => 90]), range(1, 12))]);

    expect(p4Reason($spaced))->toBeNull()
        ->and(p4Reason($doubled))->toBeNull();
});

// ---------------------------------------------------------------------------
// Seeded fuzz
// ---------------------------------------------------------------------------

/**
 * One random mutation of a decoded document (arrays), in place.
 *
 * @param  array<string, mixed>  $document
 */
function p4Mutate(array &$document): void
{
    // Collect the paths of every container.
    $paths = [[]];
    $stack = [[[], $document]];

    while ($stack !== []) {
        [$path, $node] = array_pop($stack);

        foreach ($node as $key => $child) {
            if (is_array($child)) {
                $paths[] = [...$path, $key];
                $stack[] = [[...$path, $key], $child];
            }
        }
    }

    $path = $paths[mt_rand(0, count($paths) - 1)];
    $target = &$document;

    foreach ($path as $key) {
        $target = &$target[$key];
    }

    $keys = array_keys($target);
    $key = $keys === [] ? 0 : $keys[mt_rand(0, count($keys) - 1)];
    $schemes = ['javascript:alert(1)', 'https://evil.example', 'data:text/html,x', 'url(#a)', "\u{00A0}blob:x", 'wiggle(1,1)'];

    switch (mt_rand(0, 5)) {
        case 0:
            unset($target[$key]);
            break;
        case 1:
            $target[$key] = [null, 'text', -1, 1.5, true, [], ['a' => 1], 1e7][mt_rand(0, 7)];
            break;
        case 2:
            $target[$key] = [[$target[$key] ?? 0]];
            break;
        case 3:
            $target[is_int($key) ? $key : (mt_rand(0, 1) === 0 ? 'x' : 'nm')] = $schemes[mt_rand(0, count($schemes) - 1)];
            break;
        case 4:
            if (isset($document['layers']) && is_array($document['layers']) && $document['layers'] !== []) {
                $document['layers'][] = $document['layers'][mt_rand(0, count($document['layers']) - 1)];
            }
            break;
        default:
            $target[$key] = mt_rand(-100, 3000);
    }
}

it('survives 500 seeded mutations with a result or a named reason', function () {
    mt_srand(4242);
    $base = lottieDocument([
        'assets' => [p4Asset('a', [p4Layer(['ind' => 1]), p4Solid(0, 60, '#336699', ['ind' => 2, 'parent' => 1])])],
        'layers' => [p4Layer(['ind' => 1]), p4Precomp('a', ['ind' => 2, 'parent' => 1])],
    ]);
    $memory = memory_get_usage();
    $accepted = 0;

    for ($i = 0; $i < 500; $i++) {
        $document = $base;

        for ($j = mt_rand(1, 3); $j > 0; $j--) {
            p4Mutate($document);
        }

        $started = microtime(true);
        $result = LottieValidator::inspect(json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '', new LottieLimits);
        $elapsed = microtime(true) - $started;

        expect($elapsed)->toBeLessThan(1.0);

        if ($result->passed()) {
            $accepted++;

            expect($result->durationMs)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(60000)
                ->and($result->width)->toBeGreaterThanOrEqual(16)->toBeLessThanOrEqual(2048)
                ->and($result->height)->toBeGreaterThanOrEqual(16)->toBeLessThanOrEqual(2048)
                ->and(LottieValidator::inspect((string) $result->json, new LottieLimits)->json)->toBe($result->json);
        } else {
            expect($result->reason)->toBeIn(LottieResult::REASONS);
        }
    }

    expect(memory_get_usage() - $memory)->toBeLessThan(128 * 1024 * 1024)
        ->and(memory_get_peak_usage())->toBeLessThan(512 * 1024 * 1024)
        ->and($accepted)->toBeGreaterThan(0);
});
