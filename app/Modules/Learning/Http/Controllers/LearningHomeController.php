<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Requests\LearnerReadRequest;
use App\Modules\Learning\Http\Resources\LearningHomePresenter;
use Illuminate\Http\JsonResponse;

/**
 * The student's learning home (L1): their current class at the path
 * institute, what to continue, refreshers, walks, offers and their own
 * reward summary.
 */
final class LearningHomeController extends Controller
{
    /**
     * L1: GET …/learning.
     */
    public function show(LearnerReadRequest $request, LearningHomePresenter $presenter): JsonResponse
    {
        return LearnerJson::respond($presenter->forStudent($request->student()->id, $request->instituteId(), app()->getLocale()));
    }
}
