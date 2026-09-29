<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Requests\LearnerSubjectRequest;
use App\Modules\Learning\Http\Resources\LearnerSubjectPresenter;
use App\Modules\Learning\Support\LearnerScope;
use Illuminate\Http\JsonResponse;

/**
 * One subject of the student's current class (L2): the curriculum tree with
 * the student's lesson statuses, concept states, refreshers, walk and
 * offers. A class subject outside the current class answers 404.
 */
final class LearnerSubjectController extends Controller
{
    /**
     * L2: GET …/learning/class-subjects/{classSubject}.
     */
    public function show(LearnerSubjectRequest $request, LearnerScope $scope, LearnerSubjectPresenter $presenter): JsonResponse
    {
        $studentId = $request->student()->id;
        $current = $scope->currentEnrollment($studentId, $request->instituteId());
        $classSubject = $scope->classSubject($current, (string) $request->route('classSubject'));

        return LearnerJson::respond($presenter->forSubject($studentId, $current, $classSubject, $request->textbookPage(), app()->getLocale()));
    }
}
