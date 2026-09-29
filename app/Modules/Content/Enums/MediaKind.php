<?php

namespace App\Modules\Content\Enums;

/**
 * The kinds of the private media library: WebP images, MP3 audio and
 * (Phase 4, D-188) validated Lottie animations stored as JSON.
 */
enum MediaKind: string
{
    case Image = 'image';
    case Audio = 'audio';
    case Lottie = 'lottie';
}
