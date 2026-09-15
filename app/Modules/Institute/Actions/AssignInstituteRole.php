<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The only writer of institute_membership_roles. Only institute-scoped roles
 * can be granted on a membership: a platform role (Global Admin) is refused
 * both by the code catalog and by the stored role row. The composite primary
 * key refuses a second grant of the same role. Must run inside the caller's
 * transaction, which also writes the audit record.
 */
final class AssignInstituteRole
{
    public function handle(InstituteMembership $membership, RoleKey $role, User $grantedBy): void
    {
        if ($role->scope() !== AccessScope::Institute) {
            throw new LogicException('Only institute-scoped roles can be assigned to a membership.');
        }

        $stored = Role::query()->where('key', $role->value)->where('scope', AccessScope::Institute)->firstOrFail();

        DB::table('institute_membership_roles')->insert([
            'membership_id' => $membership->id,
            'role_id' => $stored->id,
            'granted_by_user_id' => $grantedBy->id,
            'granted_at' => now(),
        ]);
    }
}
