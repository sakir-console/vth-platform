<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;

/**
 * A reviewer publishes a version in review.
 */
final class PublishCurriculumVersionRequest extends CurriculumVersionPinRequest
{
    protected function permission(): PermissionKey
    {
        return PermissionKey::PlatformCurriculumReview;
    }
}
