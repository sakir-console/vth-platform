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
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentCredentialEligibility;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Replaces the unused temporary password of a student account this institute
 * created, under its own permission and after the admin confirms their own
 * password. Every StudentCredentialEligibility condition is evaluated on
 * locked rows; the account's sessions and tokens are revoked.
 */
final class ReissueStudentTemporaryPassword
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly InstituteAuthority $authority,
        private readonly StudentCredentialEligibility $eligibility,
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
        $expiresAt = now()->addHours((int) config('vth.guardians.temporary_password_ttl_hours'));

        $this->transaction->run(function () use ($admin, $instituteId, $targetId, $membershipId, $password, $expiresAt): void {
            $target = StudentGuardianGuard::lockUsers($targetId)->firstOrFail();
            InstructorApplicationGuard::lockEligibleInstitute($instituteId, ApiErrorCode::StudentApplicationInstituteUnavailable);
            $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteStudentCredentialsReissue);
            $memberships = InstituteMembership::query()->where('user_id', $target->id)->lockForUpdate()->get()->load('roles');

            if ($target->id === $admin->id || ! $this->eligibility->allows($target, $instituteId, $memberships)) {
                throw new RefusedRequest(ApiErrorCode::StudentTemporaryPasswordUnavailable, 409);
            }

            $target->forceFill(['password' => $password, 'temporary_password_expires_at' => $expiresAt])->save();
            $this->revoke->all($target);

            $this->audit->record('student_account.temporary_password_reissued', $admin, 'user', $target->id, [
                'institute_id' => $instituteId,
                'membership_id' => $membershipId,
            ], $instituteId);
        });

        return [$password, $expiresAt];
    }
}
