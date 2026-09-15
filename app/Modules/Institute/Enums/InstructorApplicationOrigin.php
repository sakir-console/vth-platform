<?php

namespace App\Modules\Institute\Enums;

/**
 * How an instructor application came to exist. Institute Admin records are
 * approved when created and never carry an applicant declaration.
 */
enum InstructorApplicationOrigin: string
{
    case SelfService = 'self_service';
    case InstituteAdmin = 'institute_admin';
}
