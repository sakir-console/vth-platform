<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Requests\LearnerReadRequest;
use App\Modules\Learning\Http\Resources\LearnerRewardsPresenter;
use Illuminate\Http\JsonResponse;

/**
 * The child's own stars, badges and streak (L16). They belong to the child
 * across institutes (D-196), so this answers also without a current class.
 */
final class LearnerRewardsController extends Controller
{
    /**
     * L16: GET …/learning/rewards.
     */
    public function show(LearnerReadRequest $request, LearnerRewardsPresenter $presenter): JsonResponse
    {
        return LearnerJson::respond($presenter->forStudent($request->student()->id, app()->getLocale()));
    }
}
