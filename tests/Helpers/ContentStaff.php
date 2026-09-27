<?php

/*
| Shared helpers for database-backed content-staff tests. Each test file opts
| in to a database trait itself; the database guard refuses those traits
| outside vth_platform_test.
*/

require_once __DIR__.'/Institute.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use Database\Factories\UserFactory;

if (! function_exists('contentStaffUser')) {
    /**
     * An active content-staff account holding the given platform roles, with
     * the factory password and one email identity.
     *
     * @param  list<RoleKey|string>  $roles
     */
    function contentStaffUser(array $roles, string $email): User
    {
        $user = UserFactory::new()->withIdentity(IdentityType::Email, $email)->create(['display_name' => 'Content Staff']);

        foreach ($roles as $role) {
            $key = $role instanceof RoleKey ? $role->value : $role;

            (new PlatformRoleAssignment)->forceFill([
                'user_id' => $user->id,
                'role_id' => Role::query()->where('key', $key)->where('scope', AccessScope::Platform)->value('id'),
                'granted_at' => now(),
            ])->save();
        }

        // Loaded as a request would load it, with every column.
        return $user->refresh();
    }
}
