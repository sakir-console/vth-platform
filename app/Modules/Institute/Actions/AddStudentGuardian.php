<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Auth\ConfirmCurrentPassword;
use App\Modules\IdentityAccess\Identity\NormalizedIdentifier;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An Institute Admin adds a guardian to an existing student member of the
 * institute in the path, after confirming their own password.
 */
final class AddStudentGuardian
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ConfirmCurrentPassword $confirm,
        private readonly AddGuardianToStudent $guardians,
    ) {}

    /**
     * @param  list<NormalizedIdentifier>  $identifiers
     * @return array{state: string, link: GuardianStudentLink, credentials: array{temporary_password: string, expires_at: Carbon}|null}
     */
    public function handle(User $admin, CurrentInstitute $context, #[\SensitiveParameter] string $currentPassword, string $membershipId, string $displayName, array $identifiers, string $relationship, string $locale): array
    {
        $instituteId = $context->institute->id;
        $studentId = InstituteMembership::query()
            ->whereKey($membershipId)
            ->where('institute_id', $instituteId)
            ->whereHas('roles', fn ($role) => $role->where('key', RoleKey::Student->value))
            ->value('user_id');

        if ($studentId === null) {
            throw new NotFoundHttpException;
        }

        $this->confirm->handle($admin, $currentPassword);

        try {
            return $this->transaction->run(function () use ($admin, $instituteId, $studentId, $displayName, $identifiers, $relationship, $locale): array {
                $student = StudentGuardianGuard::lockUsers($studentId)->firstOrFail();
                InstructorApplicationGuard::lockEligibleInstitute($instituteId, ApiErrorCode::StudentApplicationInstituteUnavailable);

                if (StudentGuardianGuard::usableStudentMembership($student, $instituteId) === null) {
                    throw new RefusedRequest(ApiErrorCode::GuardianLinkStudentUnavailable, 422);
                }

                return $this->guardians->handle($admin, $instituteId, $student, $displayName, $identifiers, $relationship, $locale);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['guardian.phone' => [__('guardians.accounts.identifier_conflict')]]);
        }
    }
}
