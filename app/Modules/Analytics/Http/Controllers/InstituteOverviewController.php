<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Http\Requests\InstituteOverviewRequest;
use App\Modules\Analytics\Http\Resources\InstituteOverviewPresenter;
use App\Modules\Analytics\Support\InstituteOverviewQuery;
use App\Modules\Assessment\Http\PrivateJson;
use Illuminate\Http\JsonResponse;

/**
 * The Institute Admin's learning overview (O1, spec §5.7, D-214): the
 * active session's classes and class subjects, counts only, suppressed
 * below the group threshold. Aggregates are not audited (D-217) and stay
 * available to API tokens.
 */
final class InstituteOverviewController extends Controller
{
    /**
     * O1: GET /institutes/{institute}/oversight/learning.
     */
    public function show(InstituteOverviewRequest $request, InstituteOverviewQuery $query): JsonResponse
    {
        return PrivateJson::respond(InstituteOverviewPresenter::present($query->forInstitute($request->instituteId(), app()->getLocale())));
    }
}
