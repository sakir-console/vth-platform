<?php

namespace App\Modules\Content\Enums;

/**
 * The two pre-made slide types (D-185, D-187): a picture (with optional
 * narration) or a Lottie animation. Each language row's visual is a medium
 * of the slide's own type.
 */
enum SlideType: string
{
    case Image = 'image';
    case Lottie = 'lottie';
}
