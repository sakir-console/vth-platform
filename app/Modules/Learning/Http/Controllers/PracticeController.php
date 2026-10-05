<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Actions\StartPracticeRun;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Requests\StartPracticeRunRequest;
use App\Modules\Learning\Http\Resources\LearningRunPresenter;
use Illuminate\Http\JsonResponse;

/**
 * Starts or resumes the child's targeted practice of one recurring
 * misconception (P1, D-206, spec §5.5): the Action under the student's
 * profile lock, then the run presented from the transaction's instant as a
 * LearningRun, 201 when created and 200 when resumed or replayed, with
 * `Idempotent-Replayed`.
 */
final class PracticeController extends Controller
{
    /**
     * P1: POST …/learning/class-subjects/{classSubject}/practice-runs.
     */
    public function store(StartPracticeRunRequest $request, StartPracticeRun $action, LearningRunPresenter $presenter): JsonResponse
    {
        $result = $action->handle(
            $request->student(),
            $request->instituteId(),
            (string) $request->route('classSubject'),
            $request->misconceptionId(),
            $request->requestKey(),
        );

        return LearnerJson::respond(
            $presenter->run($result['run'], $result['enrollment'], $result['now'], app()->getLocale()),
            $result['created'] ? 201 : 200,
            $result['replayed'],
        );
    }
}
