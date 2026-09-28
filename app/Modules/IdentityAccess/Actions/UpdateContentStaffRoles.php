<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAuthority;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Auth\ConfirmCurrentPassword;
use App\Modules\IdentityAccess\Auth\RevokeUserAccess;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Support\ContentStaffRevision;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A Global Admin grants or revokes the content roles of a content-staff
 * account (D-124).
 *
 * A content-staff account holds or held `content_author` or
 * `content_reviewer` and never held `global_admin`. Only such an account,
 * never the actor, is an eligible target; a grant additionally needs an
 * active account with no institute-side record in any status. Every other
 * target, an unknown id included, gets the identical 422
 * `platform_role.target_ineligible`, audited after the rollback.
 *
 * `changes` lists only the roles to change (role key => granted); unlisted
 * roles stay as they are. The write is pinned to the content-role revision
 * (ContentStaffRevision), compared under the target's locks. When a change
 * removes the target's last active content role, its sessions and tokens are
 * removed after the commit, so a later re-grant never revives an old token.
 *
 * Lock order: `users` (ascending id; actor shared, target FOR UPDATE) →
 * actor assignments (shared) → target assignments (FOR UPDATE).
 */
final class UpdateContentStaffRoles
{
    /**
     * Institute-side records (table => user columns) that make an account
     * ineligible for a grant, in any status.
     */
    private const INSTITUTE_RECORDS = [
        'institute_memberships' => ['user_id'],
        'institute_applications' => ['applicant_user_id'],
        'instructor_applications' => ['applicant_user_id'],
        'student_applications' => ['applicant_user_id', 'student_user_id'],
        'guardian_student_links' => ['guardian_user_id', 'student_user_id'],
        'account_role_assignments' => ['user_id'],
    ];

    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly PlatformAuthority $authority,
        private readonly RevokeUserAccess $revoke,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array<string, bool>  $changes  content role key => granted (validated by the request)
     */
    public function handle(User $admin, #[\SensitiveParameter] string $currentPassword, string $targetId, string $revision, array $changes): User
    {
        // Step 0: before any lookup, so every target answers a wrong password alike.
        $this->confirm->handle($admin, $currentPassword);

        $targetId = strtolower($targetId);

        try {
            [$target, $accessEnded] = $this->transaction->run(fn (): array => $this->apply($admin, $targetId, $revision, $changes));
        } catch (RefusedRequest $refused) {
            if ($refused->errorCode() === ApiErrorCode::PlatformRoleTargetIneligible) {
                $this->audit->record('platform_role.change_refused', $admin, 'user', $targetId);
            }

            throw $refused;
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }

        // Step 8: after the commit.
        if ($accessEnded) {
            $this->revoke->all($target);
            $this->audit->record('content_staff.access_revoked', $admin, 'user', $target->id);
        }

        return $target;
    }

    /**
     * @param  array<string, bool>  $changes
     * @return array{0: User, 1: bool} the target, and whether its last active content role was revoked
     */
    private function apply(User $admin, string $targetId, string $revision, array $changes): array
    {
        // Step 1: the actor or an unknown id. No target row is locked.
        if ($targetId === strtolower($admin->id) || ! User::query()->whereKey($targetId)->exists()) {
            $this->authority->recheck($admin, PermissionKey::PlatformContentStaffManage);

            throw self::ineligible();
        }

        // Step 2: both users in ascending id order.
        $lockActor = fn () => User::query()->whereKey($admin->id)->sharedLock()->firstOrFail();
        $lockTarget = fn (): User => User::query()->whereKey($targetId)->lockForUpdate()->firstOrFail();

        if (strcmp($admin->id, $targetId) < 0) {
            $lockActor();
            $target = $lockTarget();
        } else {
            $target = $lockTarget();
            $lockActor();
        }

        // Step 3.
        $this->authority->recheck($admin, PermissionKey::PlatformContentStaffManage);

        // Step 4: every platform assignment of the target.
        $assignments = PlatformRoleAssignment::query()->where('user_id', $target->id)->orderBy('id')->lockForUpdate()->with('role')->get();
        $contentRows = $assignments->filter(fn (PlatformRoleAssignment $row): bool => self::isContentRole($row))->values();

        // Step 5.
        if (! $this->eligible($target, $admin, $assignments, $contentRows->isNotEmpty(), in_array(true, $changes, true))) {
            throw self::ineligible();
        }

        // Step 6.
        $current = ContentStaffRevision::of($contentRows);

        if (! hash_equals($current, $revision)) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['revision' => $current]);
        }

        // Step 7.
        $revoked = false;

        foreach ($changes as $key => $granted) {
            $role = RoleKey::from($key);
            $active = $contentRows->first(fn (PlatformRoleAssignment $row): bool => $row->role->key === $role->value && $row->revoked_at === null);

            if ($granted && $active === null) {
                $assignment = new PlatformRoleAssignment;
                $assignment->forceFill([
                    'user_id' => $target->id,
                    'role_id' => Role::query()->where('key', $role->value)->where('scope', AccessScope::Platform)->firstOrFail()->id,
                    'granted_by_user_id' => $admin->id,
                    'granted_at' => now(),
                ])->save();

                $this->audit->record('platform_role.granted', $admin, 'user', $target->id, ['role' => $role->value, 'assignment_id' => $assignment->id]);
            } elseif (! $granted && $active !== null) {
                $active->forceFill(['revoked_at' => now(), 'revoked_by_user_id' => $admin->id])->save();
                $revoked = true;

                $this->audit->record('platform_role.revoked', $admin, 'user', $target->id, ['role' => $role->value, 'assignment_id' => $active->id]);
            }
        }

        $stillActive = ContentStaffRevision::assignments([$target->id])->whereNull('revoked_at')->exists();

        return [$target, $revoked && ! $stillActive];
    }

    /**
     * @param  Collection<int, PlatformRoleAssignment>  $assignments  every platform assignment of the target
     */
    private function eligible(User $target, User $admin, Collection $assignments, bool $heldContentRole, bool $grants): bool
    {
        if ($target->id === $admin->id || ! $heldContentRole) {
            return false;
        }

        if ($assignments->contains(fn (PlatformRoleAssignment $row): bool => $row->role->key === RoleKey::GlobalAdmin->value)) {
            return false;
        }

        if (! $grants) {
            return true;
        }

        return $target->status === AccountStatus::Active && ! $this->hasInstituteRecord($target->id);
    }

    private function hasInstituteRecord(string $userId): bool
    {
        // Locking reads, one per indexed user column: the target's users row
        // is held FOR UPDATE, and an institute writer that committed a
        // record while this transaction waited for it is invisible to the
        // snapshot taken in step 1, but not to a locking read.
        foreach (self::INSTITUTE_RECORDS as $table => $columns) {
            foreach ($columns as $column) {
                if (DB::table($table)->where($column, $userId)->limit(1)->sharedLock()->value($column) !== null) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isContentRole(PlatformRoleAssignment $row): bool
    {
        return $row->role->scope === AccessScope::Platform
            && in_array(RoleKey::tryFrom($row->role->key), RoleKey::contentRoles(), true);
    }

    private static function ineligible(): RefusedRequest
    {
        return new RefusedRequest(ApiErrorCode::PlatformRoleTargetIneligible, 422);
    }
}
