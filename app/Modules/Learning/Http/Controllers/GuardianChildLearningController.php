<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentGuardianChild;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Resources\GuardianLearningPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * A verified guardian's learning card of one child (L15, D-157): the child
 * comes from the guardian's own verified link (`guardian.child`), the
 * figures from the link's institute only. Not feature-gated: a paused
 * `learning` is reported as `paused`.
 */
final class GuardianChildLearningController extends Controller
{
    /**
     * L15: GET /guardian/children/{student}/learning.
     */
    public function show(CurrentGuardianChild $child, GuardianLearningPresenter $presenter): JsonResponse
    {
        Gate::authorize(PermissionKey::GuardianChildrenView->value);

        return LearnerJson::respond($presenter->forChild($child->link->institute_id, $child->student->id, app()->getLocale()));
    }
}
