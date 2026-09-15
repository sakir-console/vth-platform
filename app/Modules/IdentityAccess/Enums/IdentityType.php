<?php

namespace App\Modules\IdentityAccess\Enums;

enum IdentityType: string
{
    case Phone = 'phone';
    case Email = 'email';
    case Username = 'username';
}
