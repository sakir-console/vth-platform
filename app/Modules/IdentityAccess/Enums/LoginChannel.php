<?php

namespace App\Modules\IdentityAccess\Enums;

enum LoginChannel: string
{
    case WebSession = 'web_session';
    case ApiToken = 'api_token';
}
