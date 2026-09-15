<?php

namespace App\Modules\Institute\Support;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\StudentApplication;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Database\Eloquent\Collection;

/**
 * Row locks and state checks shared by student application and guardian link
 * writers.
 *
 * Lock order (docs/architecture.md): users (ascending id) → institutes →
 * student_applications → institute_memberships → guardian_student_links →
 * account_role_assignments. Every writer that changes a child's guardians
 * locks the child's users row first, which serialises verification,
 * acceptance, revocation and primary changes for that child.
 */
final class StudentGuardianGuard
{
    /**
     * @return Collection<string, User> keyed by id
     */
    public static function lockUsers(?string ...$ids): Collection
    {
        $ids = array_values(array_unique(array_filter($ids)));
        sort($ids);

        return User::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * A student account is never a guardian.
     */
    public static function refuseStudentAccount(User $user): void
    {
        $isStudent = InstituteMembership::query()
            ->where('user_id', $user->id)
            ->whereHas('roles', fn ($role) => $role->where('key', RoleKey::Student->value))
            ->exists();

        if ($isStudent) {
            throw new RefusedRequest(ApiErrorCode::GuardianAccountIneligible, 422);
        }
    }

    /**
     * The student's active Student membership of an active institute, or null.
     */
    public static function usableStudentMembership(User $student, string $instituteId): ?InstituteMembership
    {
        if (! $student->status->canAuthenticate()) {
            return null;
        }

        return InstituteMembership::query()
            ->where('user_id', $student->id)
            ->where('institute_id', $instituteId)
            ->where('status', MembershipStatus::Active)
            ->whereHas('roles', fn ($role) => $role->where('key', RoleKey::Student->value))
            ->whereHas('institute', fn ($institute) => $institute->where('status', InstituteStatus::Active))
            ->first();
    }

    public static function lockApplicationForApplicant(string $applicationId, User $applicant): StudentApplication
    {
        return StudentApplication::query()->whereKey($applicationId)->where('applicant_user_id', $applicant->id)->lockForUpdate()->firstOrFail();
    }

    public static function lockApplicationForInstitute(string $applicationId, string $instituteId): StudentApplication
    {
        return StudentApplication::query()->whereKey($applicationId)->where('institute_id', $instituteId)->lockForUpdate()->firstOrFail();
    }

    public static function requireApplicationStatus(StudentApplication $application, bool $allowed): void
    {
        if (! $allowed) {
            throw new RefusedRequest(ApiErrorCode::StudentApplicationInvalidTransition, 409, ['status' => $application->status->value]);
        }
    }

    public static function requireApplicationVersion(StudentApplication $application, int $version): void
    {
        if ($application->version !== $version) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $application->version]);
        }
    }

    public static function lockLinkForGuardian(string $linkId, User $guardian): GuardianStudentLink
    {
        return GuardianStudentLink::query()->whereKey($linkId)->where('guardian_user_id', $guardian->id)->lockForUpdate()->firstOrFail();
    }

    public static function lockLinkForInstitute(string $linkId, string $instituteId): GuardianStudentLink
    {
        return GuardianStudentLink::query()->whereKey($linkId)->where('institute_id', $instituteId)->lockForUpdate()->firstOrFail();
    }

    public static function requireLinkStatus(GuardianStudentLink $link, bool $allowed): void
    {
        if (! $allowed) {
            throw new RefusedRequest(ApiErrorCode::GuardianLinkInvalidTransition, 409, ['status' => $link->status->value]);
        }
    }

    public static function requireLinkVersion(GuardianStudentLink $link, int $version): void
    {
        if ($link->version !== $version) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $link->version]);
        }
    }

    /**
     * How a student's credentials look to a guardian or reviewer.
     */
    public static function credentialsState(User $student): string
    {
        return match (true) {
            $student->password === null => 'not_set',
            $student->must_change_password => 'temporary',
            default => 'set',
        };
    }
}
