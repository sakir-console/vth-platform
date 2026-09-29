<?php

/*
| Synthetic Lottie animations for Phase 4 tests (D-175, D-188): a
| hand-built document of a 200 × 200 composition at 30 fps for 60 frames
| (2 seconds) with one shape layer (a filled circle), no expressions,
| effects, assets, text or external references. Top-level overrides
| replace keys; a null override removes the key.
*/

require_once __DIR__.'/Content.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\IdentityAccess\Models\User;

if (! function_exists('lottieDocument')) {
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function lottieDocument(array $overrides = []): array
    {
        $static = fn (mixed $value): array => ['a' => 0, 'k' => $value];

        $document = [
            'v' => '5.7.4',
            'fr' => 30,
            'ip' => 0,
            'op' => 60,
            'w' => 200,
            'h' => 200,
            'nm' => 'VTH test circle',
            'ddd' => 0,
            'assets' => [],
            'layers' => [[
                'ddd' => 0,
                'ind' => 1,
                'ty' => 4,
                'nm' => 'circle',
                'sr' => 1,
                'ks' => [
                    'o' => $static(100),
                    'r' => $static(0),
                    'p' => $static([100, 100, 0]),
                    'a' => $static([0, 0, 0]),
                    's' => $static([100, 100, 100]),
                ],
                'ao' => 0,
                'shapes' => [[
                    'ty' => 'gr',
                    'nm' => 'group',
                    'it' => [
                        ['ty' => 'el', 'nm' => 'ellipse', 'p' => $static([0, 0]), 's' => $static([80, 80])],
                        ['ty' => 'fl', 'nm' => 'fill', 'c' => $static([0.2, 0.5, 0.9, 1]), 'o' => $static(100), 'r' => 1],
                        ['ty' => 'tr', 'p' => $static([0, 0]), 'a' => $static([0, 0]), 's' => $static([100, 100]), 'r' => $static(0), 'o' => $static(100)],
                    ],
                ]],
                'ip' => 0,
                'op' => 60,
                'st' => 0,
                'bm' => 0,
            ]],
            'markers' => [],
        ];

        foreach ($overrides as $key => $value) {
            if ($value === null) {
                unset($document[$key]);
            } else {
                $document[$key] = $value;
            }
        }

        return $document;
    }

    /**
     * The JSON bytes of a document, as an authoring tool would export them.
     *
     * @param  array<string, mixed>  $document
     */
    function lottieBytes(array $document): string
    {
        return json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    /**
     * A stored `lottie` media row (no file is written): 200 × 200, 2 seconds.
     *
     * @param  array<string, mixed>  $state
     */
    function lottieMediaFor(User $by, array $state = []): MediaAsset
    {
        return mediaAssetFor($by, MediaKind::Lottie, ['mime_type' => 'application/json', 'width' => 200, 'height' => 200, 'duration_ms' => 2000, ...$state]);
    }
}
