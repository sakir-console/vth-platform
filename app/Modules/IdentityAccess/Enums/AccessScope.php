<?php

namespace App\Modules\IdentityAccess\Enums;

/**
 * Where a role or permission applies: to the whole platform (assigned to a
 * user), to one institute (assigned to a membership), or to the account
 * itself without any institute membership (Guardian).
 */
enum AccessScope: string
{
    case Platform = 'platform';
    case Institute = 'institute';
    case Account = 'account';
}
