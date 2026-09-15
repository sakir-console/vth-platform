<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\InstituteApplication;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;

final class ReviewerGuard
{
    /**
     * A reviewer never decides or requests information on their own application.
     */
    public static function refuseSelfReview(InstituteApplication $application, User $reviewer): void
    {
        if ($application->applicant_user_id === $reviewer->id) {
            throw new RefusedRequest(ApiErrorCode::ApplicationSelfReviewForbidden, 403);
        }
    }
}
