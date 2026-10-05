<?php

namespace App\Modules\Learning\Enums;

/**
 * The state of a misconception for one child (D-205), computed on read by
 * MisconceptionTracker from observations and never stored: `seen` (a hit in
 * the window), `recurring` ("keeps coming back": hits on two different
 * days and two different questions) or `fading` ("no longer coming back").
 */
enum MisconceptionState: string
{
    case Seen = 'seen';
    case Recurring = 'recurring';
    case Fading = 'fading';
}
