<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;

/**
 * The child selected by the request path, resolved by ResolveGuardianChild
 * from the signed-in guardian's own verified link. Never built from client
 * input.
 */
final readonly class CurrentGuardianChild
{
    public function __construct(
        public GuardianStudentLink $link,
        public User $student,
        public InstituteMembership $membership,
    ) {}
}
