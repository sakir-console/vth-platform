<?php

namespace App\Modules\IdentityAccess\Enums;

/**
 * Where a role or permission applies: to the whole platform (assigned to a
 * user) or to one institute (assigned to a membership).
 */
enum AccessScope: string
{
    case Platform = 'platform';
    case Institute = 'institute';
}
