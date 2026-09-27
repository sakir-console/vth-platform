<?php

namespace App\Modules\Curriculum\Enums;

/**
 * A concept taught in this class, or a foundation concept from a lower class
 * (with its level number).
 */
enum ConceptRole: string
{
    case Taught = 'taught';
    case Foundation = 'foundation';
}
