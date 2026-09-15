<?php

namespace App\Modules\Institute\Support;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;

/**
 * Row locks and state checks shared by application writers. Every writer
 * that touches an application's documents locks the application row first,
 * which serialises uploads, deletions, submission, withdrawal and cleanup
 * for that application.
 */
final class ApplicationGuard
{
    public static function lockForApplicant(string $applicationId, User $applicant): InstituteApplication
    {
        return InstituteApplication::query()
            ->whereKey($applicationId)
            ->where('applicant_user_id', $applicant->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public static function lockForReview(string $applicationId): InstituteApplication
    {
        return InstituteApplication::query()
            ->whereKey($applicationId)
            ->where('submission_count', '>', 0)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public static function requireStatus(InstituteApplication $application, bool $allowed): void
    {
        if (! $allowed) {
            throw new RefusedRequest(ApiErrorCode::ApplicationInvalidTransition, 409, ['status' => $application->status->value]);
        }
    }

    public static function requireVersion(InstituteApplication $application, int $version): void
    {
        if ($application->version !== $version) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409, ['version' => $application->version]);
        }
    }

    /**
     * Call after locking the application.
     */
    public static function refuseDuringUpload(InstituteApplication $application): void
    {
        if ($application->documents()->where('status', DocumentStatus::Uploading)->lockForUpdate()->count() > 0) {
            throw new RefusedRequest(ApiErrorCode::ApplicationUploadInProgress, 409);
        }
    }
}
