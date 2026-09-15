<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\AccountRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use LogicException;

/**
 * The only writer of account_role_assignments. Only account-scoped roles are
 * accepted, and other roles the user holds are never touched. Idempotent: an
 * active assignment is left as it is. Must run inside the caller's
 * transaction.
 */
final class AssignAccountRole
{
    public function __construct(private readonly AuditRecorder $audit) {}

    /**
     * @return bool whether a new assignment was created
     */
    public function handle(User $user, RoleKey $role, ?User $grantedBy): bool
    {
        if ($role->scope() !== AccessScope::Account) {
            throw new LogicException('Only account-scoped roles can be assigned to an account.');
        }

        $stored = Role::query()->where('key', $role->value)->where('scope', AccessScope::Account)->firstOrFail();

        if (AccountRoleAssignment::query()->active()->where('user_id', $user->id)->where('role_id', $stored->id)->exists()) {
            return false;
        }

        $assignment = new AccountRoleAssignment;

        try {
            $assignment->forceFill([
                'user_id' => $user->id,
                'role_id' => $stored->id,
                'granted_by_user_id' => $grantedBy?->id,
                'granted_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            // A concurrent request assigned the same role first.
            return false;
        }

        $this->audit->record('account_role.assigned', $grantedBy ?? $user, 'user', $user->id, [
            'role' => $role->value,
            'assignment_id' => $assignment->id,
        ]);

        return true;
    }
}
