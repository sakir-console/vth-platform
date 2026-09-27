<?php

namespace App\Modules\IdentityAccess\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\PlatformAuthority;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Auth\ConfirmCurrentPassword;
use App\Modules\IdentityAccess\Auth\TemporaryPassword;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A Global Admin creates a dedicated content-staff account (D-124). Staff
 * accounts are only ever created, never elevated: an email that already
 * belongs to any account is refused on `email` and nothing is created,
 * attached or changed.
 *
 * One transaction re-checks the actor (PlatformAuthority) and creates an
 * active account with a server-generated temporary password (hash only;
 * must be changed at first sign-in; expires), one unverified primary email
 * identity and one platform role assignment per requested content role.
 * The plain password is returned to the caller once, after commit, and
 * never logged or audited.
 *
 * Lock order: actor `users` (shared) → actor assignments (shared) → inserts.
 */
final class CreateContentStaffAccount
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly PlatformAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  list<RoleKey>  $roles  content roles only (validated by the request)
     * @return array{0: User, 1: string, 2: Carbon}
     */
    public function handle(User $admin, #[\SensitiveParameter] string $currentPassword, string $displayName, NormalizedIdentifier $email, array $roles, string $locale): array
    {
        $this->confirm->handle($admin, $currentPassword);

        $password = TemporaryPassword::generate();
        $expiresAt = now()->addHours((int) config('vth.content_staff.temporary_password_ttl_hours'));
        $identityTypes = [$email->type->value];

        try {
            $user = $this->transaction->run(function () use ($admin, $password, $expiresAt, $displayName, $email, $roles, $locale, $identityTypes): User {
                $this->authority->recheck($admin, PermissionKey::PlatformContentStaffManage);

                $user = new User;
                $user->forceFill([
                    'display_name' => $displayName,
                    'password' => $password,
                    'locale' => $locale,
                    'status' => AccountStatus::Active,
                    'must_change_password' => true,
                    'password_changed_at' => null,
                    'temporary_password_expires_at' => $expiresAt,
                ])->save();

                $user->identities()->create(['type' => $email->type, 'identifier' => $email->value, 'is_primary' => true, 'verified_at' => null]);

                $this->audit->record('content_staff.account_created', $admin, 'user', $user->id, ['identity_types' => $identityTypes]);

                foreach ($roles as $role) {
                    $assignment = new PlatformRoleAssignment;
                    $assignment->forceFill([
                        'user_id' => $user->id,
                        'role_id' => Role::query()->where('key', $role->value)->where('scope', AccessScope::Platform)->firstOrFail()->id,
                        'granted_by_user_id' => $admin->id,
                        'granted_at' => now(),
                    ])->save();

                    $this->audit->record('platform_role.granted', $admin, 'user', $user->id, ['role' => $role->value, 'assignment_id' => $assignment->id]);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            $this->audit->record('content_staff.account_refused', $admin, 'user', null, ['identity_types' => $identityTypes]);

            throw ValidationException::withMessages(['email' => [__('content_staff.email_unavailable')]]);
        }

        return [$user->refresh(), $password, $expiresAt];
    }
}
