<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Auth\ConfirmCurrentPassword;
use App\Modules\IdentityAccess\Auth\RevokeUserAccess;
use App\Modules\IdentityAccess\Auth\TemporaryPassword;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\InstructorCredentialEligibility;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Replaces the unused temporary password of an instructor account this
 * institute created, after the Institute Admin confirms their own password.
 *
 * Every condition of InstructorCredentialEligibility is evaluated on rows
 * locked in the shared order (users → institutes → instructor_applications
 * → institute_memberships), together with the admin's own current
 * permission, so a password the person has chosen, or an account that has
 * gained any other relationship, is never overwritten. Existing sessions and
 * tokens of the account are revoked. The plain password is returned once and
 * never logged or audited.
 */
final class ReissueInstructorTemporaryPassword
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly InstituteAuthority $authority,
        private readonly InstructorCredentialEligibility $eligibility,
        private readonly RevokeUserAccess $revoke,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @return array{0: string, 1: Carbon}
     */
    public function handle(User $admin, CurrentInstitute $context, #[\SensitiveParameter] string $currentPassword, string $membershipId): array
    {
        $instituteId = $context->institute->id;
        $targetId = InstituteMembership::query()->whereKey($membershipId)->where('institute_id', $instituteId)->value('user_id');

        if ($targetId === null) {
            throw new NotFoundHttpException;
        }

        $this->confirm->handle($admin, $currentPassword);

        $password = TemporaryPassword::generate();
        $expiresAt = now()->addHours((int) config('vth.instructors.temporary_password_ttl_hours'));

        $this->transaction->run(function () use ($admin, $instituteId, $targetId, $membershipId, $password, $expiresAt): void {
            $target = User::query()->whereKey($targetId)->lockForUpdate()->firstOrFail();
            InstructorApplicationGuard::lockEligibleInstitute($instituteId);
            $applications = InstructorApplication::query()->where('applicant_user_id', $target->id)->lockForUpdate()->get();
            $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteInstructorCredentialsReissue);
            $memberships = InstituteMembership::query()->where('user_id', $target->id)->lockForUpdate()->get()->load('roles');

            if ($target->id === $admin->id || ! $this->eligibility->allows($target, $instituteId, $applications, $memberships)) {
                throw new RefusedRequest(ApiErrorCode::InstructorTemporaryPasswordUnavailable, 409);
            }

            $target->forceFill(['password' => $password, 'temporary_password_expires_at' => $expiresAt])->save();
            $this->revoke->all($target);

            $this->audit->record('instructor_account.temporary_password_reissued', $admin, 'user', $target->id, [
                'institute_id' => $instituteId,
                'membership_id' => $membershipId,
            ], $instituteId);
        });

        return [$password, $expiresAt];
    }
}
