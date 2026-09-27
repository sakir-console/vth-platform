<?php

namespace App\Modules\Content\Enums;

/**
 * The kinds of the private media library: WebP images and MP3 audio.
 */
enum MediaKind: string
{
    case Image = 'image';
    case Audio = 'audio';
}
