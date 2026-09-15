<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Auth\ConfirmCurrentPassword;
use App\Modules\IdentityAccess\Auth\TemporaryPassword;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationOrigin;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * An Institute Admin creates a new instructor account after confirming
 * their own password.
 *
 * One transaction creates an active account with a server-generated
 * temporary password (hash only; must be changed at first sign-in; expires),
 * unverified identifiers, an approved admin-created instructor record
 * without an applicant declaration, an active membership and the Instructor
 * role. An identifier that already belongs to any account is refused and
 * nothing is created, attached, elevated or reset. The plain password is
 * returned to the caller once, after commit, and never logged or audited.
 */
final class CreateInstructorAccount
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly InstituteAuthority $authority,
        private readonly AssignInstituteRole $roles,
        private readonly RecordInstructorApplicationTransition $history,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     * @return array{0: InstituteMembership, 1: InstructorApplication, 2: string, 3: Carbon}
     */
    public function handle(User $admin, CurrentInstitute $context, #[\SensitiveParameter] string $currentPassword, string $displayName, array $identifiers, ?string $designation, string $locale): array
    {
        $this->confirm->handle($admin, $currentPassword);

        $instituteId = $context->institute->id;
        $password = TemporaryPassword::generate();
        $expiresAt = now()->addHours((int) config('vth.instructors.temporary_password_ttl_hours'));
        $identityTypes = array_map(fn (NormalizedIdentifier $identifier) => $identifier->type->value, $identifiers);

        try {
            [$membership, $application] = $this->transaction->run(function () use ($admin, $instituteId, $password, $expiresAt, $displayName, $identifiers, $identityTypes, $designation, $locale): array {
                InstructorApplicationGuard::lockEligibleInstitute($instituteId);
                $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteInstructorAccountsCreate);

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

                foreach ($identifiers as $identifier) {
                    $user->identities()->create(['type' => $identifier->type, 'identifier' => $identifier->value, 'is_primary' => true, 'verified_at' => null]);
                }

                $this->audit->record('account.created_by_institute_admin', $admin, 'user', $user->id, ['identity_types' => $identityTypes, 'institute_id' => $instituteId], $instituteId);

                $application = new InstructorApplication;
                $application->forceFill([
                    'applicant_user_id' => $user->id,
                    'institute_id' => $instituteId,
                    'origin' => InstructorApplicationOrigin::InstituteAdmin,
                    'status' => InstructorApplicationStatus::Approved,
                    'designation' => $designation,
                    'applicant_message' => null,
                    'declaration_accepted_at' => null,
                    'submission_count' => 0,
                    'decided_at' => now(),
                    'decided_by_user_id' => $admin->id,
                    'created_by_user_id' => $admin->id,
                    'version' => 1,
                ])->save();

                $membership = new InstituteMembership;
                $membership->forceFill([
                    'institute_id' => $instituteId,
                    'user_id' => $user->id,
                    'status' => MembershipStatus::Active,
                    'source' => MembershipSource::InstituteAdmin->value,
                    'created_by_user_id' => $admin->id,
                    'activated_at' => now(),
                ])->save();

                $this->roles->handle($membership, RoleKey::Instructor, $admin);
                $application->forceFill(['membership_id' => $membership->id])->save();

                $this->history->handle($application, null, $admin, ApplicationActorRole::InstituteAdmin, 'instructor_application.created_by_institute_admin');
                $this->audit->record('institute_membership.created', $admin, 'institute_membership', $membership->id, ['instructor_application_id' => $application->id], $instituteId);
                $this->audit->record('institute_membership.role_assigned', $admin, 'institute_membership', $membership->id, [
                    'role' => RoleKey::Instructor->value,
                    'instructor_application_id' => $application->id,
                ], $instituteId);

                return [$membership, $application];
            });
        } catch (UniqueConstraintViolationException) {
            $this->audit->record('instructor_account.creation_refused', $admin, 'institute', $instituteId, ['identity_types' => $identityTypes], $instituteId);

            throw ValidationException::withMessages(['identifier' => [__('instructors.accounts.identifier_unavailable')]]);
        }

        return [$membership, $application, $password, $expiresAt];
    }
}
