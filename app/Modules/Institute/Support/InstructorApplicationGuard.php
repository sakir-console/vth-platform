<?php

namespace App\Modules\Institute\Support;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstructorApplication;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;

/**
 * Row locks and state checks shared by instructor application writers.
 *
 * Lock order (docs/architecture.md): users → institute_applications →
 * institute_application_documents → institutes → instructor_applications →
 * institute_memberships.
 */
final class InstructorApplicationGuard
{
    /**
     * Instructors may apply to, and be added to, institutes that are active
     * and whose Institute Admin has confirmed the profile.
     */
    public static function isEligible(Institute $institute): bool
    {
        return $institute->status === InstituteStatus::Active && $institute->setup_completed_at !== null;
    }

    /**
     * Locks an institute that is not soft-deleted; null when it does not exist.
     */
    public static function lockInstitute(string $instituteId): ?Institute
    {
        return Institute::query()->whereKey($instituteId)->lockForUpdate()->first();
    }

    public static function lockEligibleInstitute(string $instituteId, ApiErrorCode $unavailable = ApiErrorCode::InstructorApplicationInstituteUnavailable): Institute
    {
        $institute = self::lockInstitute($instituteId);

        if ($institute === null || ! self::isEligible($institute)) {
            throw new RefusedRequest($unavailable, 422);
        }

        return $institute;
    }

    /**
     * An application of the institute in the path; any other answers 404.
     */
    public static function lockForInstitute(string $applicationId, string $instituteId): InstructorApplication
    {
        return InstructorApplication::query()
            ->whereKey($applicationId)
            ->where('institute_id', $instituteId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public static function lockForApplicant(string $applicationId, User $applicant): InstructorApplication
    {
        return InstructorApplication::query()
            ->whereKey($applicationId)
            ->where('applicant_user_id', $applicant->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public static function requireStatus(InstructorApplication $application, bool $allowed): void
    {
        if (! $allowed) {
            throw new RefusedRequest(ApiErrorCode::InstructorApplicationInvalidTransition, 409, ['status' => $application->status->value]);
        }
    }

    public static function requireVersion(InstructorApplication $application, int $version): void
    {
        if ($application->version !== $version) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $application->version]);
        }
    }

    /**
     * An Institute Admin never decides or requests information on their own application.
     */
    public static function refuseSelfReview(InstructorApplication $application, User $reviewer): void
    {
        if ($application->applicant_user_id === $reviewer->id) {
            throw new RefusedRequest(ApiErrorCode::InstructorApplicationSelfReviewForbidden, 403);
        }
    }
}
