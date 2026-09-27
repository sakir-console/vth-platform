<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;

/**
 * The author submits their draft for review.
 */
final class SubmitCurriculumVersionRequest extends CurriculumVersionPinRequest
{
    protected function permission(): PermissionKey
    {
        return PermissionKey::PlatformCurriculumAuthor;
    }
}
