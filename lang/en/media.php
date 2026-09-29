<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content media library (Phase 3; Lottie animations Phase 4)
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'file' => 'file',
        'label' => 'label',
        'kind' => 'kind',
        'q' => 'search',
    ],

    'invalid_file' => 'The file must be a PNG or JPEG image, an MP3 audio file or a Lottie animation (.json) that can be read, within the size limits.',

    // Why a Lottie animation was refused (spec §5.9); one message per reason.
    'lottie' => [
        'too_large' => 'This animation file is larger than 1 MB. Export a smaller animation.',
        'invalid_json' => 'This file cannot be read as a Lottie animation. Export it again as a Lottie .json file.',
        'too_deep' => 'This animation is nested too deeply. Simplify it and export it again.',
        'too_many_nodes' => 'This animation has too many parts. Simplify it and export it again.',
        'not_lottie' => 'This file is not a Lottie animation. Export it again as a Lottie .json file.',
        'unknown_key' => 'This animation has settings that are not supported. Export it again as a plain Lottie animation.',
        'frame_rate' => 'The animation must run at 1 to 60 frames a second.',
        'duration' => 'The animation must be at least one frame and at most 60 seconds long.',
        'dimensions' => 'The animation must be between 16 and 2048 pixels wide and high.',
        'three_d' => 'This animation uses 3D layers. Export it again without 3D.',
        'layer_type' => 'This animation uses images, text or other layers that are not supported. Use only shape, solid, null and precomposition layers.',
        'too_many_layers' => 'This animation has too many layers or masks. Simplify it and export it again.',
        'expressions' => 'This animation uses expressions. Export it again without expressions.',
        'effects' => 'This animation uses effects, layer styles or repeaters. Export it again without them.',
        'image_asset' => 'This animation contains pictures, sounds or other embedded files. Export it again without them.',
        'external_reference' => 'This animation refers to something outside the file, such as a web address. Export it again without it.',
        'fonts' => 'This animation uses fonts or text. Export it again without text; put the text in the slide\'s caption instead.',
        'precomp_reference' => 'This animation\'s precompositions are missing, repeated or refer to each other in a loop. Export it again.',
        'parent_reference' => 'This animation\'s layer parenting is broken or too deep. Export it again.',
        'value_range' => 'This animation contains values that are not allowed (a number, colour or text out of range). Export it again.',
        'time_remap' => 'This animation uses time remapping. Export it again without time remapping.',
        'flashing' => 'This animation may flash more than three times a second. Space appearances and changes at least a sixth of a second apart.',
    ],

];
