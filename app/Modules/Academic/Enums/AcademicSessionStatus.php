<?php

namespace App\Modules\Academic\Enums;

/**
 * draft → active → closed, or draft → closed. A closed session and
 * everything in it are immutable.
 */
enum AcademicSessionStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Closed = 'closed';
}
