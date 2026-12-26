<?php

/*
| Helpers for the interactive slide (scene deck) tests (owner decision O-16,
| docs/interactive-slides.md): a small valid scene that uses every part of
| the format, and the slide input that carries it. All text is synthetic.
*/

require_once __DIR__.'/ContentApi.php';

use App\Modules\Content\Slides\SceneValidator;

if (! function_exists('sceneFixture')) {
    /**
     * A synthetic media id (a valid ULID).
     */
    function sceneUlid(int $n): string
    {
        return '01j'.str_pad((string) $n, 23, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    function unitScene(): array
    {
        return sceneFixture([sceneUlid(1), sceneUlid(2), sceneUlid(3), sceneUlid(4)]);
    }

    /**
     * The `path => code` problems of a scene, in the order found.
     *
     * @return list<string>
     */
    function sceneProblems(mixed $scene): array
    {
        return array_map(fn (array $error): string => ($error['path'] === '' ? '(scene)' : $error['path']).' => '.$error['code'], SceneValidator::validate($scene)->errors);
    }

    /**
     * A scene made of `$slides` slides, each with a base and `$layers` layers, every picture different.
     *
     * @return array<string, mixed>
     */
    function sceneOfPictures(int $slides, int $layers): array
    {
        $n = 100;
        $list = [];

        for ($i = 1; $i <= $slides; $i++) {
            $slide = ['key' => 's'.$i, 'alt' => 'স্লাইড '.$i, 'altAuto' => true, 'base' => sceneUlid($n++), 'layers' => [], 'hotspots' => [], 'animations' => [], 'onEnter' => []];

            for ($l = 1; $l <= $layers; $l++) {
                $slide['layers'][] = ['key' => 'l'.$l, 'media' => sceneUlid($n++), 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100, 'label' => null, 'hidden' => false];
            }

            $list[] = $slide;
        }

        return ['v' => 1, 'size' => ['w' => 1280, 'h' => 720], 'start' => 's1', 'slides' => $list];
    }

    /**
     * A valid two-slide scene using every part of the format: a base picture
     * and a hidden layer with a pulsing animation, one hotspot that jumps and
     * one that shows and hides the layer, a second slide with a fade and a
     * teetering rotation, a jump back and a jump out of the scene from a
     * button that sits on a layer, and a step that runs when the slide
     * appears.
     *
     * @param  list<string>  $pictures  four media ids: slide 1's base and layer, slide 2's base and layer
     * @return array<string, mixed>
     */
    function sceneFixture(array $pictures): array
    {
        [$base1, $layer1, $base2, $layer2] = $pictures;

        return [
            'v' => 1,
            'size' => ['w' => 1280, 'h' => 720],
            'start' => 's1',
            'slides' => [
                [
                    'key' => 's1', 'alt' => 'প্রথম স্লাইড: কোন সংখ্যাটি সঠিক?', 'altAuto' => true, 'base' => $base1,
                    'layers' => [
                        ['key' => 'l1', 'media' => $layer1, 'x' => 4, 'y' => 640, 'w' => 440, 'h' => 52, 'label' => 'আবার চেস্টা করো', 'hidden' => true],
                    ],
                    'hotspots' => [
                        ['key' => 'h1', 'x' => 220, 'y' => 600, 'w' => 110, 'h' => 64, 'label' => '৭৭৮', 'jump' => ['to' => 's2'], 'steps' => [], 'layer' => null],
                        ['key' => 'h2', 'x' => 560, 'y' => 590, 'w' => 140, 'h' => 64, 'label' => '৭৬৮', 'jump' => null, 'steps' => [
                            ['at' => 0, 'op' => 'show', 'layer' => 'l1'],
                            ['at' => 1500, 'op' => 'hide', 'layer' => 'l1'],
                        ], 'layer' => null],
                    ],
                    'animations' => [
                        ['layer' => 'l1', 'effect' => ['kind' => 'scale', 'by' => [1.05, 1.05], 'dur' => 500, 'autoRev' => true, 'repeat' => 'indefinite', 'delay' => 0]],
                    ],
                    'onEnter' => [],
                ],
                [
                    'key' => 's2', 'alt' => 'দ্বিতীয় স্লাইড', 'altAuto' => false, 'base' => $base2,
                    'layers' => [
                        ['key' => 'l9', 'media' => $layer2, 'x' => 100, 'y' => 300, 'w' => 300, 'h' => 120, 'label' => null, 'hidden' => false],
                    ],
                    'hotspots' => [
                        ['key' => 'h1', 'x' => 100, 'y' => 100, 'w' => 200, 'h' => 80, 'label' => 'আবার', 'jump' => ['rel' => 'back'], 'steps' => [], 'layer' => null],
                        ['key' => 'h2', 'x' => 400, 'y' => 100, 'w' => 200, 'h' => 80, 'label' => 'শেষ', 'jump' => ['end' => true], 'steps' => [], 'layer' => 'l9'],
                    ],
                    'animations' => [
                        ['layer' => 'l9', 'effect' => ['kind' => 'fade', 'keyframes' => [[0, 0], [0.2, 0.5], [0.8, 0.5], [1, 0]], 'dur' => 1000, 'repeat' => 4, 'delay' => 200]],
                        ['layer' => 'l9', 'effect' => ['kind' => 'rotate', 'keyframes' => [[0, 0], [0.25, -4], [0.75, 4], [1, 0]], 'dur' => 400, 'repeat' => 10, 'delay' => 0]],
                    ],
                    'onEnter' => [['at' => 500, 'op' => 'hide', 'layer' => 'l9']],
                ],
            ],
        ];
    }

    /**
     * A plain scene of `$count` slides in a row, all with the one picture
     * `$picture`: each slide has a button to the next, the last one leaves the
     * scene. For the tests of what a scene's length does (the slide caps and
     * the minimum reading time).
     *
     * @return array<string, mixed>
     */
    function sceneOfSlides(string $picture, int $count): array
    {
        $slides = [];

        foreach (range(1, $count) as $n) {
            $slides[] = [
                'key' => "s{$n}", 'alt' => "স্লাইড {$n}", 'altAuto' => true, 'base' => $picture, 'layers' => [],
                'hotspots' => [['key' => 'h1', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100, 'label' => 'পরের', 'jump' => $n === $count ? ['end' => true] : ['rel' => 'next'], 'steps' => [], 'layer' => null]],
                'animations' => [], 'onEnter' => [],
            ];
        }

        return ['v' => 1, 'size' => ['w' => 1280, 'h' => 720], 'start' => 's1', 'slides' => $slides];
    }

    /**
     * The scene with filler slides (24 hotspots, each with a long name) added
     * until it is as near `$bytes` of JSON as the filler allows, then the
     * names grown with the ASCII letter `a` to exactly `$bytes`. Every
     * filler picture is the first slide's base picture, so no new picture is
     * needed. For the tests of the 200 KiB limit.
     *
     * @param  array<string, mixed>  $scene
     * @return array<string, mixed>
     */
    function sceneOfBytes(array $scene, int $bytes): array
    {
        $size = fn (array $scene): int => strlen((string) json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $filler = ['key' => 'f', 'alt' => 'ভরাট', 'altAuto' => false, 'base' => $scene['slides'][0]['base'], 'layers' => [], 'hotspots' => [], 'animations' => [], 'onEnter' => []];

        foreach (range(1, 24) as $h) {
            $filler['hotspots'][] = ['key' => "h{$h}", 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'label' => str_repeat('a', 150), 'jump' => ['rel' => 'next'], 'steps' => [], 'layer' => null];
        }

        $slideBytes = $size(['slides' => [$filler]]) - $size(['slides' => []]);
        $first = count($scene['slides']);

        for ($n = 1; $size($scene) + $slideBytes <= $bytes && count($scene['slides']) < 40; $n++) {
            $scene['slides'][] = [...$filler, 'key' => "f{$n}"];
        }

        for ($slide = $first; $size($scene) < $bytes; $slide++) {
            foreach (array_keys($scene['slides'][$slide]['hotspots']) as $hotspot) {
                if ($size($scene) < $bytes && strlen($scene['slides'][$slide]['hotspots'][$hotspot]['label']) < 200) {
                    $scene['slides'][$slide]['hotspots'][$hotspot]['label'] .= str_repeat('a', min(50, $bytes - $size($scene)));
                }
            }
        }

        return $scene;
    }

    /**
     * A scene slide input (`type: 'scene'`) for the whole-document save: the
     * row of each language is the scene's poster (the start slide's base
     * picture and alt text) and the scene itself.
     *
     * @param  array<string, mixed>  $scene  the Bangla scene
     * @param  array<string, mixed>|null  $english  the English scene, null for none
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function sceneSlideInput(array $scene, ?array $english = null, array $overrides = []): array
    {
        return [
            'id' => null,
            'type' => 'scene',
            'hold_seconds' => null,
            'loop' => false,
            'still_frame' => null,
            'translations' => ['bn' => sceneRowInput($scene), 'en' => $english === null ? null : sceneRowInput($english)],
            ...$overrides,
        ];
    }

    /**
     * The language row of a scene slide.
     *
     * @param  array<string, mixed>  $scene
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function sceneRowInput(array $scene, array $overrides = []): array
    {
        return [
            'visual_media_id' => SceneValidator::posterOf($scene),
            'alt' => SceneValidator::altOf($scene),
            'caption' => null,
            'transcript' => null,
            'audio_media_id' => null,
            'scene' => $scene,
            ...$overrides,
        ];
    }
}
