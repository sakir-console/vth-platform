<?php

namespace App\Modules\Institute\Access;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The institute selected by the request path, resolved from the signed-in
 * user's own active membership by ResolveInstituteMembership. Never built
 * from client input.
 */
final readonly class CurrentInstitute
{
    /**
     * @param  list<PermissionKey>  $permissions
     */
    public function __construct(
        public Institute $institute,
        public InstituteMembership $membership,
        public array $permissions,
    ) {}

    public function can(PermissionKey $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function authorize(PermissionKey $permission): void
    {
        if (! $this->can($permission)) {
            throw new AuthorizationException;
        }
    }
}
