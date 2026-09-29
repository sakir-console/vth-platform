<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Requests\LearnerReadRequest;
use App\Modules\Learning\Http\Resources\LearningProgressPresenter;
use Illuminate\Http\JsonResponse;

/**
 * The student's own progress page (L3): lessons finished and concept
 * states per subject of the current class.
 */
final class LearningProgressController extends Controller
{
    /**
     * L3: GET …/learning/progress.
     */
    public function show(LearnerReadRequest $request, LearningProgressPresenter $presenter): JsonResponse
    {
        return LearnerJson::respond($presenter->forStudent($request->student()->id, $request->instituteId(), app()->getLocale()));
    }
}
