<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Auth\ConfirmCurrentPassword;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\StudentApplication;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;

/**
 * The applying guardian sets the first password of a child whose account was
 * created by approving their application, after confirming their own
 * password. Allowed once: the child's password must still be null, checked on
 * the locked row, so a password that exists — chosen, temporary or set by a
 * concurrent request — is never replaced. The guardian's link must be
 * verified and the child's membership and institute active.
 */
final class SetStudentFirstPassword
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $guardian, string $applicationId, #[\SensitiveParameter] string $currentPassword, #[\SensitiveParameter] string $password): User
    {
        $application = StudentApplication::query()->whereKey($applicationId)->where('applicant_user_id', $guardian->id)->firstOrFail();

        if ($application->status !== StudentApplicationStatus::Approved || $application->student_user_id === null) {
            throw new RefusedRequest(ApiErrorCode::StudentApplicationInvalidTransition, 409, ['status' => $application->status->value]);
        }

        $this->confirm->handle($guardian, $currentPassword);

        return $this->transaction->run(function () use ($guardian, $application, $password): User {
            $users = StudentGuardianGuard::lockUsers($guardian->id, $application->student_user_id);
            $student = $users->get((string) $application->student_user_id) ?? throw new RefusedRequest(ApiErrorCode::StudentPasswordUnavailable, 409);

            $link = GuardianStudentLink::query()
                ->where('source_student_application_id', $application->id)
                ->where('guardian_user_id', $guardian->id)
                ->where('student_user_id', $student->id)
                ->where('status', GuardianLinkStatus::Verified)
                ->lockForUpdate()
                ->first();

            if ($link === null || StudentGuardianGuard::usableStudentMembership($student, $application->institute_id) === null) {
                throw new RefusedRequest(ApiErrorCode::GuardianLinkInactive, 403);
            }

            if ($student->password !== null || $student->must_change_password || $student->password_changed_at !== null) {
                throw new RefusedRequest(ApiErrorCode::StudentPasswordUnavailable, 409);
            }

            $student->forceFill([
                'password' => $password,
                'password_changed_at' => now(),
                'must_change_password' => false,
                'temporary_password_expires_at' => null,
            ])->save();

            $this->audit->record('student_account.first_password_set', $guardian, 'user', $student->id, [
                'guardian_link_id' => $link->id,
                'student_application_id' => $application->id,
            ], $application->institute_id);

            return $student;
        });
    }
}
