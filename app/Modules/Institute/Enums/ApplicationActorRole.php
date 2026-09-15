<?php

namespace App\Modules\Institute\Enums;

enum ApplicationActorRole: string
{
    case Applicant = 'applicant';
    case GlobalAdmin = 'global_admin';
    case InstituteAdmin = 'institute_admin';
}
