<?php

namespace App\Modules\Content\Enums;

/**
 * A full lesson, or a short primary-only refresher.
 */
enum ContentKind: string
{
    case Lesson = 'lesson';
    case Refresher = 'refresher';
}
