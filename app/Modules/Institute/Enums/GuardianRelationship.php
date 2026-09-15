<?php

namespace App\Modules\Institute\Enums;

enum GuardianRelationship: string
{
    case Mother = 'mother';
    case Father = 'father';
    case OtherGuardian = 'other_guardian';
}
