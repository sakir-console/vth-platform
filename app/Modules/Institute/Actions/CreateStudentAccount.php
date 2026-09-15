<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Auth\ConfirmCurrentPassword;
use App\Modules\IdentityAccess\Auth\TemporaryPassword;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Identity\StudentUsernames;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * An Institute Admin creates a student account, optionally with a guardian,
 * in one transaction after confirming their own password: a server-generated
 * username, a one-time temporary password (72 hours, forced change), an
 * active membership with the Student role, and the guardian result of
 * AddGuardianToStudent. Any failure creates nothing. Temporary passwords are
 * returned once, after commit, and never logged or audited.
 */
final class CreateStudentAccount
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly InstituteAuthority $authority,
        private readonly AssignInstituteRole $instituteRoles,
        private readonly AddGuardianToStudent $guardians,
        private readonly StudentUsernames $usernames,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array{display_name: string, identifiers: list<NormalizedIdentifier>, relationship: string}|null  $guardian
     * @return array{membership: InstituteMembership, username: string, credentials: array{temporary_password: string, expires_at: Carbon}, guardian: array{state: string, link: GuardianStudentLink, credentials: array{temporary_password: string, expires_at: Carbon}|null}|null}
     */
    public function handle(User $admin, CurrentInstitute $context, #[\SensitiveParameter] string $currentPassword, string $displayName, string $locale, ?array $guardian): array
    {
        $this->confirm->handle($admin, $currentPassword);

        $instituteId = $context->institute->id;
        $password = TemporaryPassword::generate();
        $expiresAt = now()->addHours((int) config('vth.guardians.temporary_password_ttl_hours'));

        try {
            $result = $this->transaction->run(function () use ($admin, $instituteId, $displayName, $locale, $guardian, $password, $expiresAt): array {
                InstructorApplicationGuard::lockEligibleInstitute($instituteId, ApiErrorCode::StudentApplicationInstituteUnavailable);
                $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteStudentAccountsCreate);

                $student = new User;
                $student->forceFill([
                    'display_name' => $displayName,
                    'password' => $password,
                    'locale' => $locale,
                    'status' => AccountStatus::Active,
                    'must_change_password' => true,
                    'password_changed_at' => null,
                    'temporary_password_expires_at' => $expiresAt,
                ])->save();
                $username = $this->usernames->assign($student);

                $membership = new InstituteMembership;
                $membership->forceFill([
                    'institute_id' => $instituteId,
                    'user_id' => $student->id,
                    'status' => MembershipStatus::Active,
                    'source' => MembershipSource::InstituteAdmin->value,
                    'created_by_user_id' => $admin->id,
                    'activated_at' => now(),
                ])->save();
                $this->instituteRoles->handle($membership, RoleKey::Student, $admin);

                $this->audit->record('student_account.created_by_institute_admin', $admin, 'user', $student->id, ['identity_types' => ['username'], 'institute_id' => $instituteId], $instituteId);
                $this->audit->record('institute_membership.created', $admin, 'institute_membership', $membership->id, ['student_user_id' => $student->id], $instituteId);
                $this->audit->record('institute_membership.role_assigned', $admin, 'institute_membership', $membership->id, ['role' => RoleKey::Student->value], $instituteId);

                $added = $guardian === null ? null : $this->guardians->handle($admin, $instituteId, $student, $guardian['display_name'], $guardian['identifiers'], $guardian['relationship'], $locale);

                return ['membership' => $membership, 'username' => $username, 'guardian' => $added];
            });
        } catch (UniqueConstraintViolationException) {
            $this->audit->record('student_account.creation_refused', $admin, 'institute', $instituteId, [], $instituteId);

            throw ValidationException::withMessages(['guardian.phone' => [__('guardians.accounts.identifier_conflict')]]);
        }

        return [...$result, 'credentials' => ['temporary_password' => $password, 'expires_at' => $expiresAt]];
    }
}
