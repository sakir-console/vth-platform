<?php

namespace App\Modules\Content\Enums;

/**
 * A reservation while its file is written, then stored. Only stored media are
 * referenced, listed or streamed.
 */
enum MediaStatus: string
{
    case Uploading = 'uploading';
    case Stored = 'stored';
}
