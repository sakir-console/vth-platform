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
     * @param  list<PermissionKey>  $permissions  effective permissions
     * @param  list<PermissionKey>  $paused  authorised by a role but paused by a disabled feature
     */
    public function __construct(
        public Institute $institute,
        public InstituteMembership $membership,
        public array $permissions,
        public array $paused = [],
    ) {}

    public function can(PermissionKey $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * 403 institute.feature_disabled when the permission is paused by a
     * disabled feature, otherwise 403 auth.forbidden.
     */
    public function authorize(PermissionKey $permission): void
    {
        $this->authorizeAny($permission);
    }

    public function authorizeAny(PermissionKey ...$permissions): void
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return;
            }
        }

        foreach ($permissions as $permission) {
            if (in_array($permission, $this->paused, true)) {
                throw InstitutePermissionMap::featureDisabled($permission);
            }
        }

        throw new AuthorizationException;
    }
}
