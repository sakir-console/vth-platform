<?php

namespace App\Modules\Academic\Enums;

/** Session classes, sections and class subjects; archived records are kept and read-only. */
enum AcademicRecordStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
