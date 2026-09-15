<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Models\User;

/**
 * Implemented by modules that add roles, memberships, contexts or
 * permissions to the account description. Tag implementations with
 * AccountAccess::TAG.
 */
interface ContributesAccountAccess
{
    public function contribute(User $user): AccessContribution;
}
