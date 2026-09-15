<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\User;

final class PlatformAccessContributor implements ContributesAccountAccess
{
    public function __construct(private readonly PlatformAccess $access) {}

    public function contribute(User $user): AccessContribution
    {
        $permissions = $this->access->permissions($user);

        if ($permissions === []) {
            return new AccessContribution;
        }

        return new AccessContribution(
            roles: array_map(fn (RoleKey $role) => ['key' => $role->value, 'scope' => AccessScope::Platform->value], $this->access->roles($user)),
            contexts: [['type' => AccessScope::Platform->value, 'key' => AccessScope::Platform->value]],
            permissions: [[
                'scope' => AccessScope::Platform->value,
                'keys' => array_map(fn (PermissionKey $permission) => $permission->value, $permissions),
            ]],
        );
    }
}
