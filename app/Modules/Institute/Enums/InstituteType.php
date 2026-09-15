<?php

namespace App\Modules\Institute\Enums;

enum InstituteType: string
{
    case GovernmentPrimary = 'government_primary';
    case NonGovernmentPrimary = 'non_government_primary';
    case Kindergarten = 'kindergarten';
    case EbtedayeeMadrasa = 'ebtedayee_madrasa';
    case SecondaryWithPrimary = 'secondary_with_primary';
    case NgoSchool = 'ngo_school';
    case Other = 'other';
}
