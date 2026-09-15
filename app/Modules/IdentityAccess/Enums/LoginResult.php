<?php

namespace App\Modules\IdentityAccess\Enums;

enum LoginResult: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Throttled = 'throttled';
}
