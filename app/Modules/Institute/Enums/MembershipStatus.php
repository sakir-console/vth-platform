<?php

namespace App\Modules\Institute\Enums;

/**
 * Status of one membership. Suspending or revoking it never changes the
 * user's account status or other memberships.
 */
enum MembershipStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Revoked = 'revoked';
}
