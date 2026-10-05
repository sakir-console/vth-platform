<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Http\Requests\GuardianWeeklyRequest;
use App\Modules\Analytics\Http\Resources\GuardianWeeklyPresenter;
use App\Modules\Analytics\Support\GuardianWeeklyQuery;
use App\Modules\Assessment\Http\PrivateJson;
use Illuminate\Http\JsonResponse;

/**
 * The guardian's weekly summary card of a verified child (G1, D-219): the
 * child and the institute come from the guardian's own verified link
 * (`guardian.child`), every figure from rows recorded at that institute.
 * Not feature-gated: paused features are reported as `paused`. Not audited
 * (D-166).
 */
final class GuardianWeeklyController extends Controller
{
    /**
     * G1: GET /guardian/children/{student}/weekly-summary.
     */
    public function show(GuardianWeeklyRequest $request, GuardianWeeklyQuery $query): JsonResponse
    {
        $child = $request->child();

        return PrivateJson::respond(GuardianWeeklyPresenter::present(
            $query->forChild($child->link->institute_id, $child->student->id, $request->week(), app()->getLocale()),
        ));
    }
}
