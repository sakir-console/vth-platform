<?php

namespace App\Modules\Curriculum\Enums;

/**
 * What the textbook calls its top-level sections.
 */
enum SectionTerm: string
{
    case Chapter = 'chapter';
    case Unit = 'unit';
    case Lesson = 'lesson';
}
