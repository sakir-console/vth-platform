<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Http\Requests\AssessmentOversightRequest;
use App\Modules\Analytics\Http\Resources\AssessmentOversightPresenter;
use App\Modules\Analytics\Support\AssessmentOversightQuery;
use App\Modules\Assessment\Http\PrivateJson;
use Illuminate\Http\JsonResponse;

/**
 * The Institute Admin's oversight of the active session's class checks
 * (O2, spec §5.7, D-214): published, closed and cancelled checks, newest
 * first, with participation as a suppressed CountBand and no results.
 * Aggregates are not audited and stay available to API tokens.
 */
final class AssessmentOversightController extends Controller
{
    /**
     * O2: GET /institutes/{institute}/oversight/assessments.
     */
    public function index(AssessmentOversightRequest $request, AssessmentOversightQuery $query): JsonResponse
    {
        $result = $query->page($request->instituteId(), $request->page(), $request->perPage());

        // The configured small-group threshold travels with the page, so its legend states the rule the server applied.
        return PrivateJson::page(
            $result['rows'],
            AssessmentOversightPresenter::meta($result['page'], $request->page(), $request->perPage()),
            ['min_group_size' => (int) config('vth.analytics.min_group_size')],
        );
    }
}
