<?php

namespace App\Modules\Institute\Enums;

/**
 * Operational status of a registered institute, independent of any user's
 * account status or membership status.
 */
enum InstituteStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Inactive = 'inactive';
}
