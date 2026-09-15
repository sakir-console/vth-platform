<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\User;

/**
 * Adds account-scoped roles to /me. A guardian gets a "guardian" context even
 * with no verified child, so pending applications, requests and invitations
 * stay reachable; the context never carries child access.
 */
final class AccountRoleContributor implements ContributesAccountAccess
{
    public function __construct(private readonly AccountRoleAccess $access) {}

    public function contribute(User $user): AccessContribution
    {
        $permissions = $this->access->permissions($user);

        if ($permissions === []) {
            return new AccessContribution;
        }

        $roles = $this->access->roles($user);

        return new AccessContribution(
            roles: array_map(fn (RoleKey $role) => ['key' => $role->value, 'scope' => AccessScope::Account->value], $roles),
            contexts: in_array(RoleKey::Guardian, $roles, true) ? [['type' => 'guardian', 'key' => 'guardian']] : [],
            permissions: [[
                'scope' => AccessScope::Account->value,
                'keys' => array_map(fn (PermissionKey $permission) => $permission->value, $permissions),
            ]],
        );
    }
}
