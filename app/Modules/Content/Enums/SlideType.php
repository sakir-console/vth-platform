<?php

namespace App\Modules\Content\Enums;

/**
 * The pre-made slide types (D-185, D-187, O-16): a picture (with optional
 * narration), a Lottie animation, or an interactive scene (a PowerPoint
 * converted in the author's browser into pictures plus an inert list of
 * tappable areas and effects; docs/interactive-slides.md). Each language
 * row's visual is a medium of the slide's own type, except a scene's, which
 * is one of its pictures (the poster).
 */
enum SlideType: string
{
    case Image = 'image';
    case Lottie = 'lottie';
    case Scene = 'scene';

    /**
     * The kind of the medium a language row's visual must be.
     */
    public function visualKind(): MediaKind
    {
        return $this === self::Lottie ? MediaKind::Lottie : MediaKind::Image;
    }
}
