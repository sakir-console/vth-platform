<?php

/*
| Unit tests of the interactive scene format (owner decision O-16,
| docs/interactive-slides.md; the TypeScript contract is
| resources/js/components/slides/scene/types.ts): the closed allow-list, every
| limit and every refusal of SceneValidator with both sides of each edge, the
| text rules (plain words with a visible character), the size measured on the
| stored form, normalisation (and that it is idempotent), the poster rules of
| the scene row, the media ids of a scene, that every message exists in both
| languages with the same placeholders, and that the PHP limits and unions
| equal the contract's. The validator is pure; the file opts in to the
| application only for the translated messages.
*/

require_once __DIR__.'/../../Helpers/Scene.php';

use App\Modules\Content\Media\LottieValidator;
use App\Modules\Content\Slides\SceneMedia;
use App\Modules\Content\Slides\SceneValidator;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Every refusal: [name => [mutation of the valid scene, the problem it must report first]].
 *
 * @return array<string, array{0: callable(array<string, mixed>): array<string, mixed>, 1: string}>
 */
function sceneRefusals(): array
{
    $set = fn (string $path, mixed $value): callable => function (array $scene) use ($path, $value): array {
        data_set($scene, $path, $value);

        return $scene;
    };
    $unset = fn (string $path): callable => function (array $scene) use ($path): array {
        $parts = explode('.', $path);
        $last = array_pop($parts);
        $node = &$scene;

        foreach ($parts as $part) {
            $node = &$node[$part];
        }

        unset($node[$last]);

        return $scene;
    };
    $hotspot = 'slides.0.hotspots.0';
    $step = 'slides.0.hotspots.1.steps.0';
    $effect = 'slides.0.animations.0.effect';
    $fade = 'slides.1.animations.0.effect';
    $rotate = 'slides.1.animations.1.effect';

    return [
        // The scene and its closed shape
        'an unknown root key' => [$set('extra', 1), 'extra => unknown_key'],
        'a missing root key' => [$unset('start'), 'start => required'],
        'another version' => [$set('v', 2), 'v => version'],
        'the version as text' => [$set('v', '1'), 'v => version'],
        'a size that is not an object' => [$set('size', 'big'), 'size => shape'],
        'a size without width' => [$unset('size.w'), 'size.w => required'],
        'a size too narrow' => [$set('size.w', 319), 'size.w => size_range'],
        'a size too wide' => [$set('size.w', 3841), 'size.w => size_range'],
        'a size too low' => [$set('size.h', 179), 'size.h => size_range'],
        'a size too high' => [$set('size.h', 2161), 'size.h => size_range'],
        'a size that is text' => [$set('size.h', '720'), 'size.h => number_type'],
        'an unknown size key' => [$set('size.d', 1), 'size.d => unknown_key'],
        'a start that is not a slide' => [$set('start', 's9'), 'start => start_unknown'],
        'a start that is a number' => [$set('start', 1), 'start => start_unknown'],
        // Slides
        'slides that are not a list' => [$set('slides', ['a' => 1]), 'slides => shape'],
        'no slides' => [$set('slides', []), 'slides => slides_empty'],
        'a slide that is not an object' => [$set('slides.1', 5), 'slides.1 => shape'],
        'an unknown slide key' => [$set('slides.0.speed', 2), 'slides.0.speed => unknown_key'],
        'a missing slide key' => [$unset('slides.0.onEnter'), 'slides.0.onEnter => required'],
        'a slide key in capitals' => [$set('slides.1.key', 'S2'), 'slides.1.key => key_pattern'],
        'a slide key that starts with a digit' => [$set('slides.1.key', '2s'), 'slides.1.key => key_pattern'],
        'a slide key with a dash' => [$set('slides.1.key', 's-2'), 'slides.1.key => key_pattern'],
        'a slide key of 17 characters' => [$set('slides.1.key', 's'.str_repeat('a', 16)), 'slides.1.key => key_pattern'],
        'a slide key with a line break' => [$set('slides.1.key', "s2\n"), 'slides.1.key => key_pattern'],
        'a slide key that is a number' => [$set('slides.1.key', 2), 'slides.1.key => key_pattern'],
        'a slide key used twice' => [$set('slides.1.key', 's1'), 'slides.1.key => key_duplicate'],
        'an empty alt text' => [$set('slides.0.alt', ''), 'slides.0.alt => alt_empty'],
        'an alt text of spaces' => [$set('slides.0.alt', "  \n "), 'slides.0.alt => alt_empty'],
        'an alt text that is null (a blank text arrives as null)' => [$set('slides.0.alt', null), 'slides.0.alt => alt_empty'],
        'an alt text that is a number' => [$set('slides.0.alt', 7), 'slides.0.alt => text_type'],
        'an alt text of 601 characters' => [$set('slides.0.alt', str_repeat('ক', 601)), 'slides.0.alt => text_length'],
        'an alt text with a tag' => [$set('slides.0.alt', 'দেখো <b>এটা</b>'), 'slides.0.alt => text_markup'],
        'an alt text with a script tag' => [$set('slides.0.alt', '<script>alert(1)</script>'), 'slides.0.alt => text_markup'],
        'an alt text with a comment' => [$set('slides.0.alt', 'ক <!-- x --> খ'), 'slides.0.alt => text_markup'],
        'an alt text with a web address' => [$set('slides.0.alt', 'যাও https://example.com/x এ'), 'slides.0.alt => text_markup'],
        'an alt text with a script address' => [$set('slides.0.alt', 'javascript:alert(1)'), 'slides.0.alt => text_markup'],
        'altAuto as text' => [$set('slides.0.altAuto', 'yes'), 'slides.0.altAuto => bool_type'],
        'a base picture that is an address' => [$set('slides.0.base', 'https://example.com/a.png'), 'slides.0.base => media_ref'],
        'a base picture that is not an id' => [$set('slides.0.base', 'not-a-ulid'), 'slides.0.base => media_ref'],
        'a base picture that is null' => [$set('slides.0.base', null), 'slides.0.base => media_ref'],
        'a base picture id with a line break' => [$set('slides.0.base', sceneUlid(1)."\n"), 'slides.0.base => media_ref'],
        // Layers
        'layers that are not a list' => [$set('slides.0.layers', ['a' => 1]), 'slides.0.layers => shape'],
        'a layer that is not an object' => [$set('slides.0.layers.0', 'x'), 'slides.0.layers.0 => shape'],
        'an unknown layer key' => [$set('slides.0.layers.0.z', 1), 'slides.0.layers.0.z => unknown_key'],
        'a layer without a picture' => [$unset('slides.0.layers.0.media'), 'slides.0.layers.0.media => required'],
        'a layer picture that is an address' => [$set('slides.0.layers.0.media', 'data:image/png;base64,AAAA'), 'slides.0.layers.0.media => media_ref'],
        'a layer label of 201 characters' => [$set('slides.0.layers.0.label', str_repeat('ক', 201)), 'slides.0.layers.0.label => text_length'],
        'a layer label that is a number' => [$set('slides.0.layers.0.label', 5), 'slides.0.layers.0.label => text_type'],
        'a layer label with a tag' => [$set('slides.0.layers.0.label', '<img src=x onerror=alert(1)>'), 'slides.0.layers.0.label => text_markup'],
        'hidden as a number' => [$set('slides.0.layers.0.hidden', 1), 'slides.0.layers.0.hidden => bool_type'],
        'a layer key used twice' => [function (array $scene): array {
            data_set($scene, 'slides.0.layers', [...$scene['slides'][0]['layers'], $scene['slides'][0]['layers'][0]]);

            return $scene;
        }, 'slides.0.layers.1.key => key_duplicate'],
        'a layer key in capitals' => [$set('slides.0.layers.0.key', 'L1'), 'slides.0.layers.0.key => key_pattern'],
        // Boxes
        'a box 3 wide' => [$set('slides.0.layers.0.w', 3), 'slides.0.layers.0.w => box_small'],
        'a box 3 high' => [$set('slides.0.layers.0.h', 3), 'slides.0.layers.0.h => box_small'],
        'a box with a negative width' => [$set("{$hotspot}.w", -10), "{$hotspot}.w => box_small"],
        'a box 65 left of the slide' => [$set('slides.0.layers.0.x', -65), 'slides.0.layers.0 => box_outside'],
        'a box 65 above the slide' => [$set('slides.0.layers.0.y', -65), 'slides.0.layers.0 => box_outside'],
        'a box 65 beyond the right edge' => [$set('slides.0.layers.0.x', 1280 + 65 - 440), 'slides.0.layers.0 => box_outside'],
        'a box 65 beyond the bottom edge' => [$set('slides.0.layers.0.y', 720 + 65 - 52), 'slides.0.layers.0 => box_outside'],
        'a box position that is text' => [$set("{$hotspot}.x", '220'), "{$hotspot}.x => number_type"],
        'a box position that is not finite' => [$set("{$hotspot}.y", INF), '(scene) => shape'],
        // Hotspots
        'hotspots that are not a list' => [$set('slides.0.hotspots', ['a' => 1]), 'slides.0.hotspots => shape'],
        'a missing hotspot key' => [$unset("{$hotspot}.steps"), "{$hotspot}.steps => required"],
        'an unknown hotspot key' => [$set("{$hotspot}.tab", 1), "{$hotspot}.tab => unknown_key"],
        'a hotspot without a name' => [$set("{$hotspot}.label", ''), "{$hotspot}.label => label_empty"],
        'a hotspot name of spaces' => [$set("{$hotspot}.label", '   '), "{$hotspot}.label => label_empty"],
        'a hotspot name of 201 characters' => [$set("{$hotspot}.label", str_repeat('ক', 201)), "{$hotspot}.label => text_length"],
        'a hotspot name that is null (a blank text arrives as null)' => [$set("{$hotspot}.label", null), "{$hotspot}.label => label_empty"],
        'a hotspot key used twice' => [$set('slides.0.hotspots.1.key', 'h1'), 'slides.0.hotspots.1.key => key_duplicate'],
        'a hotspot that does nothing' => [function (array $scene) use ($hotspot): array {
            data_set($scene, "{$hotspot}.jump", null);
            data_set($scene, "{$hotspot}.steps", []);

            return $scene;
        }, "{$hotspot} => hotspot_inert"],
        'a hotspot name of one zero-width space' => [$set("{$hotspot}.label", "\u{200B}"), "{$hotspot}.label => label_empty"],
        'a hotspot without the layer it sits on' => [$unset("{$hotspot}.layer"), "{$hotspot}.layer => required"],
        'a hotspot on a layer that is not there' => [$set("{$hotspot}.layer", 'l7'), "{$hotspot}.layer => layer_unknown"],
        'a hotspot on a layer of another slide' => [$set("{$hotspot}.layer", 'l9'), "{$hotspot}.layer => layer_unknown"],
        'a hotspot layer that is a number' => [$set("{$hotspot}.layer", 5), "{$hotspot}.layer => layer_unknown"],
        // Jumps
        'a jump to a slide that is not there' => [$set("{$hotspot}.jump.to", 's9'), "{$hotspot}.jump.to => jump_unknown"],
        'a jump that is text' => [$set("{$hotspot}.jump", 'next'), "{$hotspot}.jump => jump_shape"],
        'a jump with two targets' => [$set("{$hotspot}.jump", ['to' => 's2', 'rel' => 'next']), "{$hotspot}.jump => jump_shape"],
        'an empty jump' => [$set("{$hotspot}.jump", []), "{$hotspot}.jump => jump_shape"],
        'a jump of an unknown relation' => [$set("{$hotspot}.jump", ['rel' => 'sideways']), "{$hotspot}.jump.rel => enum"],
        'a jump that does not end' => [$set("{$hotspot}.jump", ['end' => false]), "{$hotspot}.jump.end => jump_shape"],
        'a jump of an unknown kind' => [$set("{$hotspot}.jump", ['url' => 'https://example.com']), "{$hotspot}.jump.url => unknown_key"],
        // Steps
        'too many steps' => [$set('slides.0.hotspots.1.steps', array_fill(0, 17, ['at' => 0, 'op' => 'show', 'layer' => 'l1'])), 'slides.0.hotspots.1.steps => limit_steps'],
        'a step on a layer that is not there' => [$set("{$step}.layer", 'l7'), "{$step}.layer => layer_unknown"],
        'a step on a layer of another slide' => [$set("{$step}.layer", 'l9'), "{$step}.layer => layer_unknown"],
        'a step before the click' => [$set("{$step}.at", -1), "{$step}.at => number_range"],
        'a step after a minute' => [$set("{$step}.at", 60001), "{$step}.at => number_range"],
        'a step time that is text' => [$set("{$step}.at", '5'), "{$step}.at => number_type"],
        'a step that toggles' => [$set("{$step}.op", 'toggle'), "{$step}.op => enum"],
        'an unknown step key' => [$set("{$step}.then", 'x'), "{$step}.then => unknown_key"],
        'a missing step time' => [$unset("{$step}.at"), "{$step}.at => required"],
        'an on-enter step on a layer that is not there' => [$set('slides.1.onEnter.0.layer', 'l1'), 'slides.1.onEnter.0.layer => layer_unknown'],
        'too many on-enter steps' => [$set('slides.1.onEnter', array_fill(0, 33, ['at' => 0, 'op' => 'hide', 'layer' => 'l9'])), 'slides.1.onEnter => limit_steps'],
        // Animations
        'too many animations' => [$set('slides.0.animations', array_fill(0, 25, ['layer' => 'l1', 'effect' => ['kind' => 'rotate', 'keyframes' => [[0, 0], [1, 5]], 'dur' => 10, 'repeat' => 1, 'delay' => 0]])), 'slides.0.animations => limit_animations'],
        'an animation on a layer that is not there' => [$set('slides.0.animations.0.layer', 'l9'), 'slides.0.animations.0.layer => layer_unknown'],
        'an effect that is not an object' => [$set($effect, 'pulse'), "{$effect} => shape"],
        'an effect of an unknown kind' => [$set("{$effect}.kind", 'spin'), "{$effect}.kind => enum"],
        'an effect without a kind' => [$unset("{$effect}.kind"), "{$effect}.kind => required"],
        'a scale of a key the kind does not have' => [$set("{$effect}.byDeg", 3), "{$effect}.byDeg => unknown_key"],
        'a scale below a tenth' => [$set("{$effect}.by", [0.05, 1]), "{$effect}.by.0 => number_range"],
        'a scale above four' => [$set("{$effect}.by", [1, 4.5]), "{$effect}.by.1 => number_range"],
        'a scale of one number' => [$set("{$effect}.by", [1]), "{$effect}.by => by_shape"],
        'a scale that is a number' => [$set("{$effect}.by", 1.05), "{$effect}.by => by_shape"],
        'a duration of zero' => [$set("{$effect}.dur", 0), "{$effect}.dur => number_range"],
        'a duration over a minute' => [$set("{$effect}.dur", 60001), "{$effect}.dur => number_range"],
        'a delay below zero' => [$set("{$effect}.delay", -1), "{$effect}.delay => number_range"],
        'autoRev as text' => [$set("{$effect}.autoRev", 'yes'), "{$effect}.autoRev => bool_type"],
        'a repeat of zero' => [$set("{$effect}.repeat", 0), "{$effect}.repeat => repeat"],
        'a repeat over 1000' => [$set("{$effect}.repeat", 1001), "{$effect}.repeat => repeat"],
        'a repeat that is a word' => [$set("{$effect}.repeat", 'forever'), "{$effect}.repeat => repeat"],
        'a repeat that is text' => [$set("{$effect}.repeat", '3'), "{$effect}.repeat => repeat"],
        'a repeat of one and a half' => [$set("{$effect}.repeat", 1.5), "{$effect}.repeat => repeat"],
        'a fade repeated two and a half times' => [$set("{$fade}.repeat", 2.5), "{$fade}.repeat => repeat"],
        'a rotation repeated two and a half times' => [$set("{$rotate}.repeat", 2.5), "{$rotate}.repeat => repeat"],
        'a repeat that is not finite' => [$set("{$rotate}.repeat", INF), '(scene) => shape'],
        // A cycle shorter than 400 ms that runs more than once flickers or shakes
        'an endless pulse with a 399 ms cycle' => [$set("{$effect}.dur", 399), "{$effect}.dur => cycle_short"],
        'a scale repeated twice with a 1 ms cycle' => [function (array $scene) use ($effect): array {
            data_set($scene, "{$effect}.repeat", 2);
            data_set($scene, "{$effect}.dur", 1);

            return $scene;
        }, "{$effect}.dur => cycle_short"],
        'a fade repeated 4 times with a 399 ms cycle' => [$set("{$fade}.dur", 399), "{$fade}.dur => cycle_short"],
        'an endless fade with a 50 ms cycle' => [function (array $scene) use ($fade): array {
            data_set($scene, "{$fade}.repeat", 'indefinite');
            data_set($scene, "{$fade}.dur", 50);

            return $scene;
        }, "{$fade}.dur => cycle_short"],
        'a rotation repeated 10 times with a 399 ms cycle' => [$set("{$rotate}.dur", 399), "{$rotate}.dur => cycle_short"],
        'an endless rotation with a 1 ms cycle' => [function (array $scene) use ($rotate): array {
            data_set($scene, "{$rotate}.repeat", 'indefinite');
            data_set($scene, "{$rotate}.dur", 1);

            return $scene;
        }, "{$rotate}.dur => cycle_short"],
        // Rotation: keyframes of degrees, like a fade of opacities
        'a rotation in the old format (one angle)' => [$set("{$rotate}.byDeg", 5), "{$rotate}.byDeg => unknown_key"],
        'a rotation without keyframes' => [$unset("{$rotate}.keyframes"), "{$rotate}.keyframes => required"],
        'a rotation beyond a full turn' => [$set("{$rotate}.keyframes", [[0, 0], [1, 361]]), "{$rotate}.keyframes.1.1 => number_range"],
        'a rotation beyond a full turn the other way' => [$set("{$rotate}.keyframes", [[0, -361], [1, 0]]), "{$rotate}.keyframes.0.1 => number_range"],
        'a rotation with one step' => [$set("{$rotate}.keyframes", [[0, 0]]), "{$rotate}.keyframes => keyframes_few"],
        'a rotation without steps' => [$set("{$rotate}.keyframes", []), "{$rotate}.keyframes => keyframes_few"],
        'a rotation of 9 steps' => [$set("{$rotate}.keyframes", array_map(fn (int $i): array => [$i / 8, $i], range(0, 8))), "{$rotate}.keyframes => limit_keyframes"],
        'a rotation whose offsets go back' => [$set("{$rotate}.keyframes", [[0, 0], [0.8, 5], [0.4, -5], [1, 0]]), "{$rotate}.keyframes.2.0 => offsets_order"],
        'a rotation that starts late' => [$set("{$rotate}.keyframes", [[0.1, 0], [1, 5]]), "{$rotate}.keyframes.0.0 => offsets_edge"],
        'a rotation that ends early' => [$set("{$rotate}.keyframes", [[0, 0], [0.9, 5]]), "{$rotate}.keyframes.1.0 => offsets_edge"],
        'a rotation step that is not a pair' => [$set("{$rotate}.keyframes", [[0, 0, 1], [1, 0]]), "{$rotate}.keyframes.0 => keyframe_shape"],
        // Fade
        'a fade without steps' => [$set("{$fade}.keyframes", []), "{$fade}.keyframes => keyframes_few"],
        'a fade with one step' => [$set("{$fade}.keyframes", [[0.3, 0.5]]), "{$fade}.keyframes => keyframes_few"],
        'a fade of 9 steps' => [$set("{$fade}.keyframes", array_map(fn (int $i): array => [$i / 10, 0.5], range(0, 8))), "{$fade}.keyframes => limit_keyframes"],
        'a fade whose offsets go back' => [$set("{$fade}.keyframes", [[0.5, 1], [0.2, 0]]), "{$fade}.keyframes.1.0 => offsets_order"],
        'a fade whose offsets stand still' => [$set("{$fade}.keyframes", [[0, 1], [0.5, 1], [0.5, 0]]), "{$fade}.keyframes.2.0 => offsets_order"],
        'a fade that starts late' => [$set("{$fade}.keyframes", [[0.2, 1], [1, 0]]), "{$fade}.keyframes.0.0 => offsets_edge"],
        'a fade that ends early' => [$set("{$fade}.keyframes", [[0, 1], [0.8, 0]]), "{$fade}.keyframes.1.0 => offsets_edge"],
        'a fade offset above one' => [$set("{$fade}.keyframes", [[0, 1], [1.5, 0]]), "{$fade}.keyframes.1.0 => number_range"],
        'a fade opacity below zero' => [$set("{$fade}.keyframes", [[0, -0.1], [1, 0]]), "{$fade}.keyframes.0.1 => number_range"],
        'a fade opacity above one' => [$set("{$fade}.keyframes", [[0, 1.1], [1, 0]]), "{$fade}.keyframes.0.1 => number_range"],
        'a fade step of three numbers' => [$set("{$fade}.keyframes", [[0, 1, 1], [1, 0]]), "{$fade}.keyframes.0 => keyframe_shape"],
        'a fade step that is a number' => [$set("{$fade}.keyframes", [0, 1]), "{$fade}.keyframes.0 => keyframe_shape"],
        'a fade that is a list of text' => [$set("{$fade}.keyframes", 'fade'), "{$fade}.keyframes => shape"],
        // Motion safety (SceneMotion): the cycle may be long enough and the picture still flash or shake too fast
        'a fade that flashes 9 times a second inside a 400 ms cycle' => [function (array $scene) use ($fade): array {
            data_set($scene, "{$fade}.keyframes", [[0, 0], [0.14, 1], [0.28, 0], [0.42, 1], [0.57, 0], [0.71, 1], [0.85, 0], [1, 1]]);
            data_set($scene, "{$fade}.dur", 400);
            data_set($scene, "{$fade}.repeat", 'indefinite');

            return $scene;
        }, "{$fade} => flash_rate"],
        'a rotation that zigzags between -360 and 360 degrees' => [function (array $scene) use ($rotate): array {
            data_set($scene, "{$rotate}.keyframes", [[0, -360], [0.14, 360], [0.28, -360], [0.42, 360], [0.57, -360], [0.71, 360], [0.85, -360], [1, 360]]);
            data_set($scene, "{$rotate}.dur", 400);
            data_set($scene, "{$rotate}.repeat", 'indefinite');

            return $scene;
        }, "{$rotate} => shake_rate"],
        'size changes chained 100 ms apart' => [function (array $scene): array {
            data_set($scene, 'slides.1.animations', array_map(
                fn (int $i): array => ['layer' => 'l9', 'effect' => ['kind' => 'scale', 'by' => [2, 2], 'dur' => 20, 'autoRev' => true, 'repeat' => 1, 'delay' => $i * 100]],
                range(0, 5),
            ));

            return $scene;
        }, 'slides.1.animations.3.effect => shake_rate'],
        'on-enter steps that show and hide a picture every 50 ms' => [function (array $scene): array {
            data_set($scene, 'slides.1.onEnter', array_map(
                fn (int $i): array => ['at' => $i * 50, 'op' => $i % 2 === 0 ? 'show' : 'hide', 'layer' => 'l9'],
                range(0, 31),
            ));

            return $scene;
        }, 'slides.1.onEnter => steps_dense'],
        'tap steps that show and hide a picture 7 times within 600 ms' => [function (array $scene): array {
            data_set($scene, 'slides.0.hotspots.1.steps', array_map(
                fn (int $i): array => ['at' => $i * 100, 'op' => $i % 2 === 0 ? 'show' : 'hide', 'layer' => 'l1'],
                range(0, 6),
            ));

            return $scene;
        }, 'slides.0.hotspots.1.steps => steps_dense'],
        'on-enter steps that make the fades of a picture flash too much together' => [function (array $scene): array {
            // The fade of l9 (200 ms, 0.5 swings from 200 ms on) is fine alone, and so are 6 toggles; together they are 7 swings in 500 ms.
            data_set($scene, 'slides.1.onEnter', array_map(
                fn (int $i): array => ['at' => $i * 100, 'op' => $i % 2 === 0 ? 'hide' : 'show', 'layer' => 'l9'],
                range(0, 5),
            ));

            return $scene;
        }, 'slides.1.onEnter => flash_rate'],
    ];
}

it('accepts a scene that uses every part of the format and keeps it unchanged', function () {
    $scene = unitScene();
    $result = SceneValidator::validate($scene);

    expect($result->ok())->toBeTrue()
        ->and($result->errors)->toBe([])
        ->and($result->scene)->toBe($scene)
        ->and($result->firstCode())->toBeNull();
});

it('refuses a scene that breaks the format, at the field that breaks it', function (callable $mutate, string $expected) {
    $scene = $mutate(unitScene());

    // A problem can cascade (a renamed slide leaves the jumps to it dangling); the one named here is always among them.
    expect(sceneProblems($scene))->toContain($expected)
        ->and(SceneValidator::validate($scene)->scene)->toBeNull();
})->with(sceneRefusals());

it('refuses non-object roots', function (mixed $scene) {
    expect(sceneProblems($scene))->toBe(['(scene) => shape']);
})->with([
    'text' => ['scene'],
    'null' => [null],
    'a number' => [5],
    'an empty list' => [[]],
    'a list' => [[1, 2, 3]],
]);

it('reaches every code it can report', function () {
    $seen = [];

    foreach (sceneRefusals() as [$mutate]) {
        foreach (SceneValidator::validate($mutate(unitScene()))->errors as $error) {
            $seen[$error['code']] = true;
        }
    }

    // Limits that need a big scene are tested below.
    foreach (['limit_slides', 'limit_layers', 'limit_hotspots', 'limit_media', 'limit_bytes'] as $code) {
        $seen[$code] = true;
    }

    expect(array_values(array_diff(SceneValidator::CODES, array_keys($seen))))->toBe([])
        ->and(array_values(array_diff(array_keys($seen), SceneValidator::CODES)))->toBe([]);
});

it('accepts each limit exactly and refuses one more', function () {
    $scene = unitScene();
    $layers = fn (int $count): array => array_map(fn (int $i): array => ['key' => 'l'.$i, 'media' => sceneUlid(200 + $i), 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'label' => null, 'hidden' => false], range(1, $count));
    $hotspots = fn (int $count): array => array_map(fn (int $i): array => ['key' => 'h'.$i, 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'label' => 'ক', 'jump' => ['rel' => 'next'], 'steps' => [], 'layer' => null], range(1, $count));

    $with = function (string $path, mixed $value) use ($scene): array {
        data_set($scene, $path, $value);

        return $scene;
    };

    // 12 layers per slide, 24 hotspots per slide, 16 steps per hotspot, 24 animations per slide, 32 on-enter steps, 2 to 8 keyframes.
    expect(sceneProblems($with('slides.0.layers', $layers(12))))->toBe([])
        ->and(sceneProblems($with('slides.0.layers', $layers(13))))->toBe(['slides.0.layers => limit_layers'])
        ->and(sceneProblems($with('slides.0.hotspots', $hotspots(24))))->toBe([])
        ->and(sceneProblems($with('slides.0.hotspots', $hotspots(25))))->toBe(['slides.0.hotspots => limit_hotspots'])
        ->and(sceneProblems($with('slides.0.hotspots.1.steps', array_fill(0, 16, ['at' => 0, 'op' => 'show', 'layer' => 'l1']))))->toBe([])
        ->and(sceneProblems($with('slides.0.animations', array_fill(0, 24, $scene['slides'][0]['animations'][0]))))->toBe([])
        ->and(sceneProblems($with('slides.1.onEnter', array_fill(0, 32, ['at' => 0, 'op' => 'hide', 'layer' => 'l9']))))->toBe([])
        ->and(sceneProblems($with('slides.1.onEnter', array_fill(0, 33, ['at' => 0, 'op' => 'hide', 'layer' => 'l9']))))->toBe(['slides.1.onEnter => limit_steps'])
        ->and(sceneProblems($with('slides.1.animations.0.effect.keyframes', array_map(fn (int $i): array => [$i / 7, 0.5], range(0, 7)))))->toBe([])
        ->and(sceneProblems($with('slides.1.animations.1.effect.keyframes', array_map(fn (int $i): array => [$i / 7, $i - 3], range(0, 7)))))->toBe([])
        ->and(sceneProblems($with('slides.1.animations.0.effect.keyframes', [[0, 0], [1, 1]])))->toBe([])
        ->and(sceneProblems($with('slides.1.animations.1.effect.keyframes', [[0, 0], [1, 90]])))->toBe([]);

    // 40 slides, 150 distinct pictures.
    expect(sceneProblems(sceneOfPictures(40, 0)))->toBe([])
        ->and(sceneProblems(sceneOfPictures(41, 0)))->toBe(['slides => limit_slides'])
        ->and(sceneProblems(sceneOfPictures(15, 9)))->toBe([])
        ->and(SceneMedia::ids(sceneOfPictures(15, 9)))->toHaveCount(150);

    $over = sceneOfPictures(15, 9);
    $over['slides'][0]['layers'][] = ['key' => 'l10', 'media' => sceneUlid(900), 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100, 'label' => null, 'hidden' => false];

    expect(sceneProblems($over))->toBe(['slides => limit_media']);
});

it('counts a picture used many times once', function () {
    $scene = sceneOfPictures(40, 3);

    foreach ($scene['slides'] as $index => $slide) {
        $scene['slides'][$index]['base'] = sceneUlid(1);

        foreach ($slide['layers'] as $layer => $_) {
            $scene['slides'][$index]['layers'][$layer]['media'] = sceneUlid(2 + $layer);
        }
    }

    expect(sceneProblems($scene))->toBe([])
        ->and(SceneMedia::ids($scene))->toBe([sceneUlid(1), sceneUlid(2), sceneUlid(3), sceneUlid(4)]);
});

it('limits the scene to 200 KiB of UTF-8 JSON exactly', function () {
    $size = fn (array $scene): int => strlen((string) json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $scene = sceneOfBytes(unitScene(), SceneValidator::JSON_BYTES_MAX);

    expect($size($scene))->toBe(SceneValidator::JSON_BYTES_MAX)
        ->and(count($scene['slides']))->toBeGreaterThan(20)->toBeLessThanOrEqual(40)
        ->and(sceneProblems($scene))->toBe([]);

    $scene['slides'][0]['alt'] .= 'a';

    expect(sceneProblems($scene))->toBe(['(scene) => limit_bytes']);

    // Bangla counts in bytes: 3 per letter.
    $bangla = unitScene();
    $bangla['slides'][0]['alt'] = str_repeat('ক', 200);
    $before = $size($bangla);
    $bangla['slides'][0]['alt'] = str_repeat('ক', 400);

    expect($size($bangla) - $before)->toBe(600);
});

it('measures the 200 KiB on the scene as it is stored, after cleaning and normalisation', function () {
    $size = fn (array $scene): int => strlen((string) json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    // The Bengali letters U+09DC, U+09DD and U+09DF are written as a letter and a nukta by NFC: 3 bytes become 6.
    $scene = unitScene();
    $filler = ['key' => 'f', 'alt' => 'ভরাট', 'altAuto' => false, 'base' => sceneUlid(1), 'layers' => [], 'hotspots' => [], 'animations' => [], 'onEnter' => []];

    foreach (range(1, 24) as $h) {
        $filler['hotspots'][] = ['key' => "h{$h}", 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'label' => str_repeat("\u{09DF}", 100), 'jump' => ['rel' => 'next'], 'steps' => [], 'layer' => null];
    }

    for ($n = 1; $size($scene) < 190000 && count($scene['slides']) < 40; $n++) {
        $scene['slides'][] = [...$filler, 'key' => "f{$n}"];
    }

    $stored = $size([...$scene, 'slides' => array_map(function (array $slide): array {
        foreach ($slide['hotspots'] as $i => $hotspot) {
            $slide['hotspots'][$i]['label'] = Normalizer::normalize($hotspot['label'], Normalizer::FORM_C);
        }

        return $slide;
    }, $scene['slides'])]);

    // Raw it is under the limit, as stored it is far over: refused, so that nothing stored ever fails its own re-check.
    expect($size($scene))->toBeLessThan(SceneValidator::JSON_BYTES_MAX)
        ->and($stored)->toBeGreaterThan(SceneValidator::JSON_BYTES_MAX)
        ->and(sceneProblems($scene))->toBe(['(scene) => limit_bytes']);

    // A scene that is accepted is accepted again as stored, and its stored form is within the limit.
    $ok = unitScene();
    $ok['slides'][0]['hotspots'][0]['label'] = "\u{09DF}\u{09DF}";
    $result = SceneValidator::validate($ok);

    expect($result->ok())->toBeTrue()
        ->and($size((array) $result->scene))->toBeLessThanOrEqual(SceneValidator::JSON_BYTES_MAX)
        ->and(SceneValidator::validate($result->scene)->scene)->toBe($result->scene);
});

it('does not read at all a scene of more than three times the limit', function () {
    $big = unitScene();
    $big['pad'] = str_repeat('a', SceneValidator::RAW_BYTES_MAX);

    // Refused whole, before any field is read: no unknown_key for `pad`.
    expect(sceneProblems($big))->toBe(['(scene) => limit_bytes'])
        ->and(SceneValidator::RAW_BYTES_MAX)->toBe(3 * SceneValidator::JSON_BYTES_MAX);
});

it('refuses absurd nesting, text that is not UTF-8 and numbers that are not finite', function () {
    $deep = unitScene();
    $node = [1];

    for ($i = 0; $i < 14; $i++) {
        $node = [$node];
    }

    $deep['slides'][0]['hotspots'][0]['steps'] = $node;

    $broken = unitScene();
    $broken['slides'][0]['alt'] = "ক\xFF";

    $infinite = unitScene();
    $infinite['slides'][0]['layers'][0]['x'] = INF;

    $notNumber = unitScene();
    $notNumber['size']['w'] = NAN;

    expect(sceneProblems($deep))->toBe(['(scene) => shape'])
        ->and(sceneProblems($broken))->toBe(['(scene) => shape'])
        ->and(sceneProblems($infinite))->toBe(['(scene) => shape'])
        ->and(sceneProblems($notNumber))->toBe(['(scene) => shape'])
        ->and(sceneProblems(json_decode('{"v":1,"size":{"w":1e999,"h":720},"start":"s1","slides":[]}', true)))->toBe(['(scene) => shape']);
});

it('accepts boxes exactly 64 outside the slide and exactly 4 wide', function () {
    $scene = unitScene();
    data_set($scene, 'slides.0.layers.0', [...$scene['slides'][0]['layers'][0], 'x' => -64, 'y' => -64, 'w' => 4, 'h' => 4]);
    data_set($scene, 'slides.0.hotspots.0', [...$scene['slides'][0]['hotspots'][0], 'x' => 1280 + 64 - 100, 'y' => 720 + 64 - 80, 'w' => 100, 'h' => 80]);

    expect(sceneProblems($scene))->toBe([]);
});

it('accepts a layer key and a hotspot key that repeat on another slide or in another kind', function () {
    $scene = unitScene();
    data_set($scene, 'slides.1.layers.0.key', 'l1');
    data_set($scene, 'slides.1.animations.0.layer', 'l1');
    data_set($scene, 'slides.1.animations.1.layer', 'l1');
    data_set($scene, 'slides.1.onEnter.0.layer', 'l1');
    data_set($scene, 'slides.1.hotspots.1.layer', 'l1');
    data_set($scene, 'slides.0.layers.0.key', 'h1');

    // A layer called h1 beside a hotspot called h1; the step and the animation then name the layer.
    data_set($scene, 'slides.0.hotspots.1.steps.0.layer', 'h1');
    data_set($scene, 'slides.0.hotspots.1.steps.1.layer', 'h1');
    data_set($scene, 'slides.0.animations.0.layer', 'h1');

    expect(sceneProblems($scene))->toBe([]);
});

it('normalises: lower-case ids, cleaned texts, integers for whole numbers, the order of the contract', function () {
    $scene = unitScene();
    $scene['slides'][0]['base'] = strtoupper(sceneUlid(1));
    $scene['slides'][0]['alt'] = "  প্রথম\r\nস্লাইড  ";
    $scene['slides'][0]['layers'][0]['label'] = '';
    $scene['slides'][0]['hotspots'][0]['x'] = 220.0;
    $scene['slides'][0]['hotspots'][0]['label'] = " ৭৭৮\u{0007} ";
    $scene['slides'][0]['animations'][0]['effect']['by'] = [1.05, 2.0];
    $scene = ['slides' => $scene['slides'], 'start' => 's1', 'size' => ['h' => 720.0, 'w' => 1280], 'v' => 1.0];

    $result = SceneValidator::validate($scene);
    $clean = $result->scene;

    expect($result->ok())->toBeTrue()
        ->and(array_keys($clean))->toBe(['v', 'size', 'start', 'slides'])
        ->and($clean['v'])->toBe(1)
        ->and($clean['size'])->toBe(['w' => 1280, 'h' => 720])
        ->and($clean['slides'][0]['base'])->toBe(sceneUlid(1))
        ->and($clean['slides'][0]['alt'])->toBe("প্রথম\nস্লাইড")
        ->and($clean['slides'][0]['layers'][0]['label'])->toBeNull()
        ->and($clean['slides'][0]['hotspots'][0]['x'])->toBe(220)
        ->and($clean['slides'][0]['hotspots'][0]['label'])->toBe('৭৭৮')
        ->and($clean['slides'][0]['animations'][0]['effect']['by'])->toBe([1.05, 2])
        ->and(array_keys($clean['slides'][0]))->toBe(['key', 'alt', 'altAuto', 'base', 'layers', 'hotspots', 'animations', 'onEnter'])
        ->and(array_keys($clean['slides'][0]['hotspots'][0]))->toBe(['key', 'x', 'y', 'w', 'h', 'label', 'jump', 'steps', 'layer'])
        ->and(array_keys($clean['slides'][0]['layers'][0]))->toBe(['key', 'media', 'x', 'y', 'w', 'h', 'label', 'hidden'])
        ->and(array_keys($clean['slides'][1]['animations'][0]['effect']))->toBe(['kind', 'keyframes', 'dur', 'repeat', 'delay'])
        ->and(array_keys($clean['slides'][1]['animations'][1]['effect']))->toBe(['kind', 'keyframes', 'dur', 'repeat', 'delay'])
        ->and($clean['slides'][1]['hotspots'][1]['layer'])->toBe('l9')
        // Normalising twice changes nothing: what is stored validates to itself.
        ->and(SceneValidator::validate($clean)->scene)->toBe($clean);
});

it('stops reporting after twenty problems', function () {
    $scene = unitScene();

    // 24 hotspots in all (the limit), 22 of them without a name.
    foreach (range(0, 21) as $i) {
        $scene['slides'][0]['hotspots'][] = ['key' => 'x'.$i, 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1, 'label' => '', 'jump' => null, 'steps' => [], 'layer' => null];
    }

    expect(count(SceneValidator::validate($scene)->errors))->toBe(20);
});

it('names the poster and the alt text of the scene row after the start slide', function () {
    $scene = unitScene();
    $scene['start'] = 's2';

    expect(SceneValidator::posterOf(unitScene()))->toBe(sceneUlid(1))
        ->and(SceneValidator::posterOf($scene))->toBe(sceneUlid(3))
        ->and(SceneValidator::altOf($scene))->toBe('দ্বিতীয় স্লাইড')
        ->and(SceneValidator::posterOf([...$scene, 'start' => 's9']))->toBeNull()
        ->and(SceneValidator::altOf([...$scene, 'start' => 's9']))->toBeNull();

    $long = unitScene();
    $long['slides'][0]['alt'] = str_repeat('ক', 249).' খ গ';
    $cut = SceneValidator::altOf($long);

    // Cut at 250 characters (code points), then trimmed: the cut falls on the space after the 249 letters.
    expect(mb_strlen((string) $cut))->toBe(249)
        ->and($cut)->toBe(str_repeat('ক', 249));

    $exact = unitScene();
    $exact['slides'][0]['alt'] = str_repeat('ক', 300);

    expect(mb_strlen((string) SceneValidator::altOf($exact)))->toBe(250);
});

it('lists the pictures of a scene in first-use order with the path that names each first', function () {
    $scene = unitScene();
    $scene['slides'][1]['layers'][0]['media'] = sceneUlid(2);

    expect(SceneMedia::ids($scene))->toBe([sceneUlid(1), sceneUlid(2), sceneUlid(3)])
        ->and(SceneMedia::references($scene))->toBe([
            sceneUlid(1) => 'slides.0.base',
            sceneUlid(2) => 'slides.0.layers.0.media',
            sceneUlid(3) => 'slides.1.base',
        ])
        ->and(SceneMedia::ids(['slides' => 'x']))->toBe([])
        ->and(SceneMedia::ids(['slides' => [5, ['base' => 7, 'layers' => 'x'], ['base' => 'a', 'layers' => [null, ['media' => 'b']]]]]))->toBe(['a', 'b']);
});

it('has a translated message, in both languages, for every code and none without one', function () {
    $codes = array_map(fn (string $code): string => 'scene_'.$code, SceneValidator::CODES);
    $rows = ['scene_missing', 'scene_not_here', 'scene_row_plain', 'scene_no_timing', 'scene_alone', 'scene_poster_mismatch', 'scene_alt_mismatch'];
    $placeholders = [];

    foreach (['en', 'bn'] as $locale) {
        $messages = array_filter(
            (array) trans('content.validation', [], $locale),
            fn (string $key): bool => str_starts_with($key, 'scene_'),
            ARRAY_FILTER_USE_KEY,
        );

        expect(array_keys($messages))->toEqualCanonicalizing([...$codes, ...$rows])
            ->and(array_filter($messages, fn (mixed $message): bool => trim((string) $message) === ''))->toBe([]);

        foreach ($messages as $key => $message) {
            preg_match_all('/:[a-z]+/', (string) $message, $found);
            $names = array_unique($found[0]);
            sort($names);
            $placeholders[$key][$locale] = $names;
        }
    }

    // The same placeholders in both languages, so that no number is lost in one of them.
    expect(array_keys(array_filter($placeholders, fn (array $byLocale): bool => $byLocale['bn'] !== $byLocale['en'])))->toBe([]);
});

it('fills every placeholder of every message the validator gives, in both languages', function () {
    $seen = [];

    foreach (sceneRefusals() as [$mutate]) {
        foreach (SceneValidator::validate($mutate(unitScene()))->errors as $error) {
            $seen[$error['code']] = $error['replace'];
        }
    }

    // The limits that need a big scene.
    $seen['limit_slides'] = ['max' => 40];
    $seen['limit_layers'] = ['max' => 12];
    $seen['limit_hotspots'] = ['max' => 24];
    $seen['limit_media'] = ['max' => 150];
    $seen['limit_bytes'] = ['max' => SceneValidator::JSON_BYTES_MAX];

    expect(array_keys($seen))->toEqualCanonicalizing(SceneValidator::CODES);

    $unfilled = [];

    foreach (['en', 'bn'] as $locale) {
        foreach ($seen as $code => $replace) {
            if (preg_match('/:[a-z]+/', (string) trans('content.validation.scene_'.$code, $replace, $locale)) === 1) {
                $unfilled[] = "{$locale} scene_{$code}";
            }
        }
    }

    expect($unfilled)->toBe([]);
});

it('equals the limits of the TypeScript contract', function () {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/slides/scene/types.ts');
    $number = function (string $name) use ($source): int {
        if (preg_match('/^\s*'.preg_quote($name, '/').':\s*([0-9_]+),/m', $source, $match) !== 1) {
            throw new RuntimeException("SCENE_LIMITS.{$name} is not in types.ts");
        }

        return (int) str_replace('_', '', $match[1]);
    };
    $range = function (string $name) use ($source): array {
        if (preg_match('/^\s*'.preg_quote($name, '/').':\s*\{\s*min:\s*(\d+),\s*max:\s*(\d+)\s*\}/m', $source, $match) !== 1) {
            throw new RuntimeException("SCENE_LIMITS.{$name} is not in types.ts");
        }

        return [(int) $match[1], (int) $match[2]];
    };
    $decimal = function (string $name) use ($source): float {
        if (preg_match('/^\s*'.preg_quote($name, '/').':\s*([0-9]+\.[0-9]+),/m', $source, $match) !== 1) {
            throw new RuntimeException("SCENE_LIMITS.{$name} is not a decimal number in types.ts");
        }

        return (float) $match[1];
    };

    // The motion safety numbers (D-244, D-248): the validator, the player's guard and the converter use the same ones.
    expect($number('flashWindowMs'))->toBe(SceneValidator::FLASH_WINDOW_MS)
        ->and($number('flashMaxTransitions'))->toBe(SceneValidator::FLASH_MAX_TRANSITIONS)
        ->and($decimal('flashMinSwing'))->toBe(SceneValidator::FLASH_MIN_SWING)
        ->and($number('shakeMaxSwings'))->toBe(SceneValidator::SHAKE_MAX_SWINGS)
        ->and($number('shakeMinSwingDeg'))->toBe(SceneValidator::SHAKE_MIN_SWING_DEG)
        ->and($decimal('shakeMinSwingScale'))->toBe(SceneValidator::SHAKE_MIN_SWING_SCALE)
        ->and($number('stepMaxToggles'))->toBe(SceneValidator::STEP_MAX_TOGGLES)
        ->and($number('motionMaxCycles'))->toBe(SceneValidator::MOTION_MAX_CYCLES);

    expect($number('slides'))->toBe(SceneValidator::SLIDES_MAX)
        ->and($number('layersPerSlide'))->toBe(SceneValidator::LAYERS_MAX)
        ->and($number('hotspotsPerSlide'))->toBe(SceneValidator::HOTSPOTS_MAX)
        ->and($number('stepsPerHotspot'))->toBe(SceneValidator::STEPS_MAX)
        ->and($number('animationsPerSlide'))->toBe(SceneValidator::ANIMATIONS_MAX)
        ->and($number('fadeKeyframes'))->toBe(SceneValidator::KEYFRAMES_MAX)
        ->and($number('minKeyframes'))->toBe(SceneValidator::KEYFRAMES_MIN)
        ->and($number('onEnterSteps'))->toBe(SceneValidator::ON_ENTER_MAX)
        ->and($number('minCycleMs'))->toBe(SceneValidator::MIN_CYCLE_MS)
        ->and($number('media'))->toBe(SceneValidator::MEDIA_MAX)
        ->and($number('jsonBytes'))->toBe(SceneValidator::JSON_BYTES_MAX)
        ->and($number('labelChars'))->toBe(SceneValidator::LABEL_MAX)
        ->and($number('altChars'))->toBe(SceneValidator::ALT_MAX)
        ->and($number('maxMs'))->toBe(SceneValidator::MS_MAX)
        ->and($number('maxRepeat'))->toBe(SceneValidator::REPEAT_MAX)
        ->and($number('overhang'))->toBe(SceneValidator::OVERHANG)
        ->and($range('sizeW'))->toBe([SceneValidator::SIZE_W_MIN, SceneValidator::SIZE_W_MAX])
        ->and($range('sizeH'))->toBe([SceneValidator::SIZE_H_MIN, SceneValidator::SIZE_H_MAX])
        ->and(preg_match('/SCENE_VERSION\s*=\s*(\d+)/', $source, $version))->toBe(1)
        ->and((int) $version[1])->toBe(SceneValidator::VERSION)
        ->and($source)->toContain('keyPattern: /^[a-z][a-z0-9]{0,15}$/')
        ->and(SceneValidator::KEY_PATTERN)->toBe('/^[a-z][a-z0-9]{0,15}$/D');
});

it('equals the unions and keys of the TypeScript contract', function () {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/slides/scene/types.ts');
    // The members of a union written as `'a' | 'b'` on the line that declares `$field`.
    $union = function (string $field) use ($source): array {
        if (preg_match('/\b'.preg_quote($field, '/').':\s*((?:\'[a-z]+\'\s*\|?\s*)+)/', $source, $match) !== 1) {
            throw new RuntimeException("{$field} is not a union in types.ts");
        }

        preg_match_all('/\'([a-z]+)\'/', $match[1], $members);

        return $members[1];
    };
    // The kinds of the SceneEffect union: `kind: 'scale'`, `kind: 'fade'`, `kind: 'rotate'`.
    preg_match_all('/kind:\s*\'([a-z]+)\'/', $source, $kinds);

    expect($union('rel'))->toBe(SceneValidator::JUMP_RELS)
        ->and($union('op'))->toBe(SceneValidator::STEP_OPS)
        ->and($kinds[1])->toBe(SceneValidator::EFFECT_KINDS);

    // The keys of each shape, in the contract's order, are the keys the validator keeps in that order.
    $clean = SceneValidator::validate(unitScene())->scene;
    $keys = fn (string $shape): array => (function () use ($source, $shape): array {
        if (preg_match('/interface '.$shape.' [^{]*\{(.*?)
\}/s', $source, $match) !== 1) {
            throw new RuntimeException("interface {$shape} is not in types.ts");
        }

        preg_match_all('/^    (\w+)\??:/m', $match[1], $names);

        return $names[1];
    })();

    expect($keys('SceneSlide'))->toBe(array_keys($clean['slides'][0]))
        ->and([...$keys('SceneRect'), ...$keys('SceneLayer')])->toEqualCanonicalizing(array_keys($clean['slides'][0]['layers'][0]))
        ->and([...$keys('SceneRect'), ...$keys('SceneHotspot')])->toEqualCanonicalizing(array_keys($clean['slides'][0]['hotspots'][0]))
        ->and($keys('SceneStep'))->toBe(array_keys($clean['slides'][0]['hotspots'][1]['steps'][0]))
        ->and($keys('SceneAnimation'))->toBe(array_keys($clean['slides'][0]['animations'][0]));
});

// ——— What the converter really makes: every relation, endless effects, the longest texts ———

it('accepts every jump relation, endless fades and rotations, a button on a layer and the longest texts', function () {
    foreach (SceneValidator::JUMP_RELS as $rel) {
        $scene = unitScene();
        data_set($scene, 'slides.0.hotspots.0.jump', ['rel' => $rel]);

        expect(sceneProblems($scene))->toBe([])
            ->and(SceneValidator::validate($scene)->scene['slides'][0]['hotspots'][0]['jump'])->toBe(['rel' => $rel]);
    }

    $scene = unitScene();
    data_set($scene, 'slides.1.animations.0.effect.repeat', 'indefinite');
    data_set($scene, 'slides.1.animations.1.effect.repeat', 'indefinite');
    data_set($scene, 'slides.0.alt', str_repeat('ক', 600));
    data_set($scene, 'slides.0.hotspots.0.label', str_repeat('ক', 200));
    data_set($scene, 'slides.0.layers.0.label', str_repeat('ক', 200));
    $result = SceneValidator::validate($scene);
    $clean = (array) $result->scene;

    expect($result->errors)->toBe([])
        ->and($clean['slides'][1]['animations'][0]['effect']['repeat'])->toBe('indefinite')
        ->and($clean['slides'][1]['animations'][1]['effect']['repeat'])->toBe('indefinite')
        ->and($clean['slides'][1]['hotspots'][1]['layer'])->toBe('l9')
        ->and(mb_strlen($clean['slides'][0]['alt']))->toBe(600)
        ->and(mb_strlen($clean['slides'][0]['hotspots'][0]['label']))->toBe(200)
        ->and(mb_strlen((string) $clean['slides'][0]['layers'][0]['label']))->toBe(200)
        // The scene row's alt text is the start slide's, cut at 250 characters.
        ->and(mb_strlen((string) SceneValidator::altOf($clean)))->toBe(250);
});

it('refuses a text one character over its limit and counts characters, not bytes', function () {
    $with = function (string $path, string $text): array {
        $scene = unitScene();
        data_set($scene, $path, $text);

        return sceneProblems($scene);
    };

    // 200 Bangla letters are 600 bytes: they fit, because the limit is in characters; 201 do not.
    expect($with('slides.0.hotspots.0.label', str_repeat('ক', 200)))->toBe([])
        ->and(strlen(str_repeat('ক', 200)))->toBe(600)
        ->and($with('slides.0.hotspots.0.label', str_repeat('ক', 201)))->toBe(['slides.0.hotspots.0.label => text_length'])
        ->and($with('slides.0.alt', str_repeat('ক', 600)))->toBe([])
        ->and($with('slides.0.alt', str_repeat('ক', 601)))->toBe(['slides.0.alt => text_length'])
        // A character outside the basic plane is one character.
        ->and($with('slides.0.alt', str_repeat("\u{1F600}", 600)))->toBe([])
        ->and($with('slides.0.alt', str_repeat("\u{1F600}", 601)))->toBe(['slides.0.alt => text_length']);
});

// ——— Boxes against the scene's own size ———

it('keeps hotspots and layers inside the slide to within 64 pixels, on a slide of any size', function () {
    $box = function (string $node, array $box, ?array $size = null): array {
        $scene = unitScene();

        if ($size !== null) {
            $scene['size'] = $size;
        }

        foreach ($box as $name => $value) {
            data_set($scene, "{$node}.{$name}", $value);
        }

        // Only the problems of the node under test: a smaller slide leaves the other boxes of the fixture outside.
        return array_values(array_filter(sceneProblems($scene), fn (string $problem): bool => str_starts_with($problem, $node.' ')));
    };
    $own = ['w' => 110, 'h' => 64];
    $big = ['w' => 1920, 'h' => 1080];
    $small = ['w' => 320, 'h' => 180];

    foreach (['slides.0.hotspots.0', 'slides.0.layers.0'] as $node) {
        $refused = ["{$node} => box_outside"];

        // The default 1280 x 720: 64 outside on every side is allowed, 65 is not.
        expect($box($node, ['x' => -64, 'y' => 0, ...$own]))->toBe([])
            ->and($box($node, ['x' => -65, 'y' => 0, ...$own]))->toBe($refused)
            ->and($box($node, ['x' => 0, 'y' => -64, ...$own]))->toBe([])
            ->and($box($node, ['x' => 0, 'y' => -65, ...$own]))->toBe($refused)
            ->and($box($node, ['x' => 1280 + 64 - 110, 'y' => 0, ...$own]))->toBe([])
            ->and($box($node, ['x' => 1280 + 65 - 110, 'y' => 0, ...$own]))->toBe($refused)
            ->and($box($node, ['x' => 0, 'y' => 720 + 64 - 64, ...$own]))->toBe([])
            ->and($box($node, ['x' => 0, 'y' => 720 + 65 - 64, ...$own]))->toBe($refused)
            // A box far away, in either direction.
            ->and($box($node, ['x' => -5000, 'y' => 0, ...$own]))->toBe($refused)
            ->and($box($node, ['x' => 0, 'y' => 90000, ...$own]))->toBe($refused)
            // The slide's own size is the measure: a bigger slide takes what 1280 x 720 refuses, a smaller one refuses what it takes.
            ->and($box($node, ['x' => 1500, 'y' => 0, ...$own]))->toBe($refused)
            ->and($box($node, ['x' => 1500, 'y' => 0, ...$own], $big))->toBe([])
            ->and($box($node, ['x' => 1920 + 64 - 110, 'y' => 0, ...$own], $big))->toBe([])
            ->and($box($node, ['x' => 1920 + 65 - 110, 'y' => 0, ...$own], $big))->toBe($refused)
            ->and($box($node, ['x' => 0, 'y' => 1080 + 65 - 64, ...$own], $big))->toBe($refused)
            ->and($box($node, ['x' => 320 + 64 - 110, 'y' => 0, ...$own], $small))->toBe([])
            ->and($box($node, ['x' => 320 + 65 - 110, 'y' => 0, ...$own], $small))->toBe($refused)
            ->and($box($node, ['x' => 300, 'y' => 0, 'w' => 100, 'h' => 64], $small))->toBe($refused);
    }
});

// ——— Numbers at their edges, one side accepted and the next refused ———

it('accepts the edge values and refuses one beyond', function () {
    $edge = unitScene();
    data_set($edge, 'slides.0.animations.0.effect', ['kind' => 'scale', 'by' => [0.1, 4], 'dur' => 1, 'autoRev' => false, 'repeat' => 1, 'delay' => 0]);
    data_set($edge, 'slides.1.animations.0.effect', ['kind' => 'fade', 'keyframes' => [[0, 0], [1, 1]], 'dur' => 60000, 'repeat' => 1, 'delay' => 60000]);
    data_set($edge, 'slides.1.animations.1.effect', ['kind' => 'rotate', 'keyframes' => [[0, 360], [1, -360]], 'dur' => 400, 'repeat' => 1000, 'delay' => 0]);
    data_set($edge, 'slides.0.hotspots.1.steps.0.at', 60000);
    data_set($edge, 'slides.1.onEnter.0.at', 60000);

    expect(sceneProblems($edge))->toBe([]);

    $effect = 'slides.1.animations.0.effect';
    $rotate = 'slides.1.animations.1.effect';
    $scale = 'slides.0.animations.0.effect';
    $cases = [
        'a delay of 60001' => ["{$effect}.delay", 60001, "{$effect}.delay => number_range"],
        'a duration of 60001' => ["{$effect}.dur", 60001, "{$effect}.dur => number_range"],
        'a duration of 0' => ["{$effect}.dur", 0, "{$effect}.dur => number_range"],
        'a repeat of 0' => ["{$rotate}.repeat", 0, "{$rotate}.repeat => repeat"],
        'a repeat of 1001' => ["{$rotate}.repeat", 1001, "{$rotate}.repeat => repeat"],
        'a rotation to 361 degrees' => ["{$rotate}.keyframes", [[0, 0], [1, 361]], "{$rotate}.keyframes.1.1 => number_range"],
        'a rotation to -361 degrees' => ["{$rotate}.keyframes", [[0, 0], [1, -361]], "{$rotate}.keyframes.1.1 => number_range"],
        'a scale of 0.09' => ["{$scale}.by", [0.09, 1], "{$scale}.by.0 => number_range"],
        'a scale of 4.01' => ["{$scale}.by", [1, 4.01], "{$scale}.by.1 => number_range"],
        'a scale of three numbers' => ["{$scale}.by", [1, 1, 1], "{$scale}.by => by_shape"],
        'a step at 60001' => ['slides.0.hotspots.1.steps.0.at', 60001, 'slides.0.hotspots.1.steps.0.at => number_range'],
        'an end jump of 1' => ['slides.0.hotspots.0.jump', ['end' => 1], 'slides.0.hotspots.0.jump.end => jump_shape'],
        'an end jump of "true"' => ['slides.0.hotspots.0.jump', ['end' => 'true'], 'slides.0.hotspots.0.jump.end => jump_shape'],
        'a label of 201 letters' => ['slides.0.hotspots.0.label', str_repeat('ক', 201), 'slides.0.hotspots.0.label => text_length'],
    ];
    $refused = [];

    foreach ($cases as $name => [$path, $value, $expected]) {
        $scene = $edge;
        data_set($scene, $path, $value);
        $refused[$name] = sceneProblems($scene);
    }

    expect($refused)->toBe(array_map(fn (array $case): array => [$case[2]], $cases));
});

it('lets a single short effect through and a repeating one from 400 ms, never faster', function () {
    $with = function (array $effect): array {
        $scene = unitScene();
        data_set($scene, 'slides.0.animations.0.effect', $effect);

        return sceneProblems($scene);
    };
    $effects = [
        'scale' => ['kind' => 'scale', 'by' => [1.1, 1.1], 'autoRev' => true, 'delay' => 0],
        'fade' => ['kind' => 'fade', 'keyframes' => [[0, 0], [0.5, 1], [1, 0]], 'delay' => 0],
        'rotate' => ['kind' => 'rotate', 'keyframes' => [[0, 0], [0.25, -5], [0.75, 5], [1, 0]], 'delay' => 0],
    ];
    $tooFast = ['slides.0.animations.0.effect.dur => cycle_short'];
    $seen = [];

    foreach ($effects as $kind => $effect) {
        // One cycle may be as short as a millisecond; from the second cycle on 400 ms is the least.
        $seen[$kind] = [
            'once' => $with([...$effect, 'dur' => 1, 'repeat' => 1]),
            'twice at 399' => $with([...$effect, 'dur' => 399, 'repeat' => 2]),
            'twice at 400' => $with([...$effect, 'dur' => 400, 'repeat' => 2]),
            'endless at 399' => $with([...$effect, 'dur' => 399, 'repeat' => 'indefinite']),
            'endless at 400' => $with([...$effect, 'dur' => 400, 'repeat' => 'indefinite']),
            '1000 times at 1' => $with([...$effect, 'dur' => 1, 'repeat' => 1000]),
        ];
    }

    $expected = ['once' => [], 'twice at 399' => $tooFast, 'twice at 400' => [], 'endless at 399' => $tooFast, 'endless at 400' => [], '1000 times at 1' => $tooFast];

    expect($seen)->toBe(['scale' => $expected, 'fade' => $expected, 'rotate' => $expected]);

    // 3 and 3.0 are the same JSON number.
    $scene = unitScene();
    data_set($scene, 'slides.1.animations.0.effect.repeat', 3.0);
    $result = SceneValidator::validate($scene);

    expect($result->ok())->toBeTrue()
        ->and($result->scene['slides'][1]['animations'][0]['effect']['repeat'])->toBe(3);
});

// ——— Motion safety: nothing flashes or shakes more than three times a second (D-244, D-248) ———

/**
 * The shared vectors (tests/Fixtures/scene/motion-cases.json; the player's guard and the converter read the same file):
 * the cases keyed by name.
 *
 * @return array<string, array{0: array<string, mixed>}>
 */
function motionCases(): array
{
    $cases = (array) json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/scene/motion-cases.json'), true, 512, JSON_THROW_ON_ERROR);
    $named = [];

    foreach ($cases as $case) {
        if (isset($named[$case['name']])) {
            throw new RuntimeException("The motion case \"{$case['name']}\" is there twice.");
        }

        $named[$case['name']] = [$case];
    }

    return $named;
}

/**
 * The scene of one vector: one slide with the layer under test (l1, from the case), a plain visible layer (l2), one
 * hotspot for every step list of the case, and the animations and on-enter steps as the case has them.
 *
 * @param  array<string, mixed>  $case
 * @return array<string, mixed>
 */
function motionScene(array $case): array
{
    $hotspots = [];

    foreach ($case['hotspotSteps'] as $index => $steps) {
        $hotspots[] = ['key' => 'h'.($index + 1), 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100, 'label' => 'ক', 'jump' => null, 'steps' => $steps, 'layer' => null];
    }

    return [
        'v' => 1, 'size' => ['w' => 1280, 'h' => 720], 'start' => 's1',
        'slides' => [[
            'key' => 's1', 'alt' => 'স্লাইড ১', 'altAuto' => true, 'base' => sceneUlid(1),
            'layers' => [
                ['key' => 'l1', 'media' => sceneUlid(2), 'x' => 0, 'y' => 0, 'w' => $case['layer']['w'], 'h' => $case['layer']['h'], 'label' => null, 'hidden' => $case['layer']['hidden']],
                ['key' => 'l2', 'media' => sceneUlid(3), 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100, 'label' => null, 'hidden' => false],
            ],
            'hotspots' => $hotspots, 'animations' => $case['animations'], 'onEnter' => $case['onEnter'],
        ]],
    ];
}

it('judges every shared motion vector the same way as the player and the converter: the one code, at the one path, or nothing', function (array $case) {
    $result = SceneValidator::validate(motionScene($case));
    $problems = array_map(fn (array $error): array => [$error['path'], $error['code']], $result->errors);

    expect($problems)->toBe($case['expect'] === 'ok' ? [] : [['slides.0.'.$case['path'], $case['expect']]])
        ->and($result->ok())->toBe($case['expect'] === 'ok');
})->with(motionCases());

it('has shared motion vectors for every code, for the owner\'s deck and for both sides of the edges', function () {
    $cases = array_map(fn (array $row): array => $row[0], array_values(motionCases()));
    $codes = array_count_values(array_column($cases, 'expect'));

    expect(array_keys($codes))->toEqualCanonicalizing(['ok', 'flash_rate', 'shake_rate', 'steps_dense'])
        ->and(min($codes))->toBeGreaterThanOrEqual(5)
        ->and(array_values(array_filter(array_column($cases, 'name'), fn (string $name): bool => str_starts_with($name, 'owner:'))))->not->toBeEmpty();

    // Every case says why it is there, names a path exactly when it is refused, and is made of the parts the harness knows.
    foreach ($cases as $case) {
        expect(array_keys($case))->toBe(['name', 'note', 'layer', 'animations', 'onEnter', 'hotspotSteps', 'expect', 'path'])
            ->and(array_keys($case['layer']))->toBe(['hidden', 'w', 'h'])
            ->and($case['path'] === '')->toBe($case['expect'] === 'ok');
    }
});

it('uses the numbers of the Lottie standard for flashing', function () {
    $constant = fn (string $name): mixed => (new ReflectionClassConstant(LottieValidator::class, $name))->getValue();

    // A flash is two transitions; a transition is a change of 20 of 100 opacity points; both in a window of one second.
    expect(SceneValidator::FLASH_MAX_TRANSITIONS)->toBe($constant('MAX_TRANSITIONS'))
        ->and(SceneValidator::FLASH_MIN_SWING * 100)->toEqual($constant('OPACITY_STEP'))
        ->and(SceneValidator::SHAKE_MAX_SWINGS)->toBe($constant('MAX_TRANSITIONS'))
        ->and(SceneValidator::STEP_MAX_TOGGLES)->toBe($constant('MAX_TRANSITIONS'))
        ->and(SceneValidator::FLASH_WINDOW_MS)->toBe(1000);
});

it('reports a flash, a shake and a busy step list of one slide each once, and every layer on its own', function () {
    $strobe = ['kind' => 'fade', 'keyframes' => [[0, 0], [0.14, 1], [0.28, 0], [0.42, 1], [0.57, 0], [0.71, 1], [0.85, 0], [1, 1]], 'dur' => 400, 'repeat' => 'indefinite', 'delay' => 0];
    $zigzag = ['kind' => 'rotate', 'keyframes' => [[0, -90], [0.5, 90], [1, -90]], 'dur' => 400, 'repeat' => 'indefinite', 'delay' => 0];
    $case = [
        'layer' => ['hidden' => false, 'w' => 100, 'h' => 100],
        'animations' => [
            ['layer' => 'l1', 'effect' => $strobe], ['layer' => 'l1', 'effect' => $strobe], ['layer' => 'l2', 'effect' => $strobe],
            ['layer' => 'l1', 'effect' => $zigzag], ['layer' => 'l1', 'effect' => $zigzag],
        ],
        'onEnter' => array_map(fn (int $i): array => ['at' => $i * 10, 'op' => $i % 2 === 0 ? 'show' : 'hide', 'layer' => 'l2'], range(0, 9)),
        'hotspotSteps' => [[['at' => 0, 'op' => 'show', 'layer' => 'l1']], array_map(fn (int $i): array => ['at' => $i * 10, 'op' => $i % 2 === 0 ? 'show' : 'hide', 'layer' => 'l1'], range(0, 9))],
    ];

    // The first animation that makes a layer's timeline too busy is the one named, once per timeline (a single zigzag is
    // 5 swings a second, two together are not allowed: the second is named); l2's strobe is its own; the busy lists are
    // named by their own path and not reported a second time as a flash.
    expect(sceneProblems(motionScene($case)))->toBe([
        'slides.0.onEnter => steps_dense',
        'slides.0.hotspots.1.steps => steps_dense',
        'slides.0.animations.0.effect => flash_rate',
        'slides.0.animations.4.effect => shake_rate',
        'slides.0.animations.2.effect => flash_rate',
    ]);
});

it('does not look at a part that was refused already, and says nothing more about it', function () {
    $strobe = [[0, 0], [0.14, 1], [0.28, 0], [0.42, 1], [0.57, 0], [0.71, 1], [0.85, 0], [1, 1]];
    $with = function (array $animations): array {
        $scene = motionScene(['layer' => ['hidden' => false, 'w' => 100, 'h' => 100], 'animations' => $animations, 'onEnter' => [], 'hotspotSteps' => []]);

        return sceneProblems($scene);
    };
    $fade = fn (array $keyframes, mixed $dur, mixed $repeat): array => ['layer' => 'l1', 'effect' => ['kind' => 'fade', 'keyframes' => $keyframes, 'dur' => $dur, 'repeat' => $repeat, 'delay' => 0]];

    // A cycle under 400 ms that repeats is the floor's to report, not a second time as a flash.
    expect($with([$fade($strobe, 399, 'indefinite')]))->toBe(['slides.0.animations.0.effect.dur => cycle_short'])
        // Keyframes that are not numbers, a repeat that is not a number, an unknown layer: the format's own refusals only.
        ->and($with([$fade([[0, 'a'], [0.5, 1], [1, 0]], 400, 'indefinite')]))->toBe(['slides.0.animations.0.effect.keyframes.0.1 => number_type'])
        ->and($with([$fade($strobe, 400, 'forever')]))->toBe(['slides.0.animations.0.effect.repeat => repeat'])
        ->and($with([['layer' => 'l9', 'effect' => $fade($strobe, 400, 'indefinite')['effect']]]))->toBe(['slides.0.animations.0.layer => layer_unknown'])
        ->and($with([$fade($strobe, 400, 'indefinite')]))->toBe(['slides.0.animations.0.effect => flash_rate']);
});

it('looks at the first 16 cycles of an effect and counts every swing, however the keyframes are spread', function () {
    $pulse = [[0, 1], [0.2, 0.5], [0.8, 0.5], [1, 1]];
    $with = function (array $animations): array {
        return sceneProblems(motionScene(['layer' => ['hidden' => false, 'w' => 100, 'h' => 100], 'animations' => $animations, 'onEnter' => [], 'hotspotSteps' => []]));
    };
    $fade = fn (array $keyframes, int $dur, int|string $repeat, int $delay = 0): array => ['layer' => 'l1', 'effect' => ['kind' => 'fade', 'keyframes' => $keyframes, 'dur' => $dur, 'repeat' => $repeat, 'delay' => $delay]];

    // 1000 repeats and 'indefinite' are the same to the check; 24 effects of 1000 repeats, 2.5 s apart, are looked at in
    // no time and never meet in one second.
    expect($with([$fade($pulse, 400, 1000)]))->toBe([])
        ->and($with(array_map(fn (int $i): array => $fade($pulse, 60000, 1000, $i * 2500), range(0, 23))))->toBe([])
        // The same pulse on top of itself, three times, makes 6 swings in the same instants: the 4th makes 8.
        ->and($with([$fade($pulse, 1000, 'indefinite'), $fade($pulse, 1000, 'indefinite'), $fade($pulse, 1000, 'indefinite')]))->toBe([])
        ->and($with(array_fill(0, 4, $fade($pulse, 1000, 'indefinite'))))->toBe(['slides.0.animations.3.effect => flash_rate']);
});

// ——— Text: plain words with a visible character ———

it('refuses text that is not plain words, in whatever spelling, in a description, a button name and a layer name', function (string $text) {
    foreach (['slides.0.alt', 'slides.0.hotspots.0.label', 'slides.0.layers.0.label'] as $path) {
        $scene = unitScene();
        data_set($scene, $path, $text);

        expect(sceneProblems($scene))->toBe(["{$path} => text_markup"]);
    }
})->with([
    'a tag' => ['দেখো <b>এটা</b>'],
    'an upper-case tag' => ['<IMG SRC=x>'],
    'a tag with slashes for spaces' => ['<img/src=x onerror=alert(1)>'],
    'a svg tag with slashes' => ['<svg/onload=alert(1)>'],
    'a script tag with slashes' => ['<script/src=//x>'],
    'a tag that is never closed' => ['<img src=x onerror=alert(1)'],
    'a comment' => ['ক <!-- x --> খ'],
    'a processing instruction' => ['<?php echo 1; ?>'],
    'a letter, a bracket, a letter' => ['a<b'],
    'a closing bracket alone' => ['a>b'],
    'a less-than sign in a sum' => ['3 < 5'],
    'a greater-than sign in a sum' => ['৯ > ৪'],
    'a lower-case http address' => ['যাও https://example.com/x এ'],
    'an upper-case http address' => ['HTTP://x'],
    'an ftp address' => ['ftp://x'],
    'a file address' => ['file:///etc/passwd'],
    'an address of any scheme' => ['myapp://open'],
    'www' => ['www.evil.example'],
    'WWW in capitals' => ['দেখো WWW.EXAMPLE.COM'],
    'a script address' => ['javascript:alert(1)'],
    'a script address with a space after the colon' => ['javascript: alert(1)'],
    'a script address in capitals' => ['JaVaScRiPt:x'],
    'a vbscript address' => ['VBScript:x'],
    'a script address with a hidden character' => ["java\u{200B}script:alert(1)"],
    'a data address' => ['data:image/png;base64,AAAA'],
    'a mail address' => ['mailto:a@b.c'],
    'a mail address with a space' => ['mailto: a@b.c'],
    'a telephone address' => ['tel:+8801'],
]);

it('accepts plain words, full-width brackets and text that only looks like an address', function (string $text) {
    foreach (['slides.0.alt', 'slides.0.hotspots.0.label', 'slides.0.layers.0.label'] as $path) {
        $scene = unitScene();
        data_set($scene, $path, $text);

        expect(sceneProblems($scene))->toBe([]);
    }
})->with([
    'a sum with full-width signs' => ['৩ ＜ ৫ এবং ৯ ＞ ৪'],
    'a sum without spaces' => ['5＜7'],
    'a colon and a space' => ['Note: see page 5'],
    'Data and a colon' => ['Data: 3, 5, 7'],
    'Tel and a colon' => ['Tel: 5'],
    'File and a colon' => ['File: notes'],
    'a time' => ['10:30'],
    'a ratio' => ['a:b'],
    'a Bangla heading with a colon' => ['প্রশ্ন ১: কোনটি বড়?'],
    'the letters www without a dot' => ['ওয়েব (www) কী?'],
    'a word that only starts with http' => ['https is secure'],
    'a full stop in a sentence' => ['e.g. the sum.'],
    'a Bangla sentence' => ['কোন সংখ্যাটি সঠিক?'],
]);

it('refuses a description or a button name without a visible character, and drops such a layer name', function (string $text) {
    $alt = unitScene();
    data_set($alt, 'slides.0.alt', $text);
    $label = unitScene();
    data_set($label, 'slides.0.hotspots.0.label', $text);
    $layer = unitScene();
    data_set($layer, 'slides.0.layers.0.label', $text);

    expect(sceneProblems($alt))->toBe(['slides.0.alt => alt_empty'])
        ->and(sceneProblems($label))->toBe(['slides.0.hotspots.0.label => label_empty'])
        // A layer name is optional: one that says nothing is none.
        ->and(sceneProblems($layer))->toBe([])
        ->and(SceneValidator::validate($layer)->scene['slides'][0]['layers'][0]['label'])->toBeNull();
})->with([
    'a zero-width space' => ["\u{200B}"],
    'a byte order mark' => ["\u{FEFF}"],
    'a word joiner' => ["\u{2060}"],
    'a soft hyphen' => ["\u{00AD}"],
    'a left-to-right mark' => ["\u{200E}"],
    'a Hangul filler' => ["\u{3164}"],
    'a Braille blank' => ["\u{2800}"],
    'a variation selector' => ["\u{FE0F}"],
    'a Mongolian variation selector' => ["\u{180B}"],
    'a shorthand format control' => ["\u{1BCA0}"],
    'an interlinear anchor' => ["\u{FFF9}"],
    'a tag character' => ["\u{E0001}"],
    'a grapheme joiner' => ["\u{034F}"],
    'an invisible times' => ["\u{2062}"],
    'a musical null notehead' => ["\u{1D159}"],
    'a joiner and a non-joiner' => ["\u{200C}\u{200D}"],
    'a vowel sign alone' => ["\u{09BE}"],
    'spaces and invisible characters' => [" \u{200B} \u{FEFF}\n "],
]);

it('accepts a name that has one visible character, whatever surrounds it', function (string $text) {
    $scene = unitScene();
    data_set($scene, 'slides.0.hotspots.0.label', $text);
    data_set($scene, 'slides.0.alt', $text);

    expect(sceneProblems($scene))->toBe([]);
})->with([
    'a Bangla letter' => ['ক'],
    'a digit' => ['৫'],
    'a question mark' => ['?'],
    'a plus sign' => ['+'],
    'an emoji' => ["\u{1F600}"],
    'a letter among invisible characters' => ["\u{200B}ক\u{200B}"],
    'a conjunct with a non-joiner' => ["র\u{200C}্য"],
]);

it('keeps a number that is not whole to 15 significant digits, so that it is stored and read back as it is', function () {
    $scene = unitScene();
    $scene['slides'][0]['hotspots'][0]['x'] = 1 / 3;
    $scene['slides'][0]['hotspots'][0]['y'] = 123.45678901234567;
    $scene['slides'][0]['hotspots'][0]['w'] = (0.1 + 0.2) * 100;
    $scene['slides'][0]['layers'][0]['x'] = 4.000000000000001;
    $scene['slides'][0]['animations'][0]['effect']['by'] = [1.0000000000000002, 0.1 + 0.7];
    $scene['slides'][1]['animations'][0]['effect']['keyframes'] = [[0, 0.1], [1 / 7, 0.30000000000000004], [0.5, 1 / 3], [1, 0]];
    $result = SceneValidator::validate($scene);
    $clean = (array) $result->scene;

    expect($result->errors)->toBe([])
        ->and($clean['slides'][0]['hotspots'][0]['x'])->toBe(0.333333333333333)
        ->and($clean['slides'][0]['hotspots'][0]['y'])->toBe(123.456789012346)
        // A float that is whole at 15 digits becomes the integer.
        ->and($clean['slides'][0]['hotspots'][0]['w'])->toBe(30)
        ->and($clean['slides'][0]['layers'][0]['x'])->toBe(4)
        ->and($clean['slides'][0]['animations'][0]['effect']['by'])->toBe([1, 0.8])
        ->and($clean['slides'][1]['animations'][0]['effect']['keyframes'])->toBe([[0, 0.1], [0.142857142857143, 0.3], [0.5, 0.333333333333333], [1, 0]])
        // Short numbers are untouched, and what is kept validates to itself.
        ->and($clean['slides'][0]['hotspots'][0]['h'])->toBe(64)
        ->and(SceneValidator::validate($clean)->scene)->toBe($clean);
});
