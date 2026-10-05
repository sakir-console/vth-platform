<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Http\Requests\TeacherAssessmentReadRequest;
use App\Modules\Assessment\Http\Resources\AssessmentResultsPresenter;
use App\Modules\Assessment\Http\Resources\TeacherAssessmentPresenter;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\Assessment\Support\AssessmentResultsQuery;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\Learning\Support\LearnerClock;
use Illuminate\Http\JsonResponse;

/**
 * The results of a class check for its teachers (T12, spec §5.6 Results,
 * D-213, D-217, D-233): signed-in browser only; the assignment (404) and the
 * check (404) in scope; a draft or a cancelled check answers 409
 * assessment.invalid_transition + status; the results of the section's
 * children now, in roll order; the audit row, fail-closed, is written after
 * the data is built and before it is sent.
 */
final class AssessmentResultsController extends Controller
{
    /**
     * T12: GET …/my-classes/{instructorAssignment}/assessments/{assessment}/results.
     */
    public function show(
        TeacherAssessmentReadRequest $request,
        TeachingScope $scope,
        AssessmentResultsQuery $query,
        TeacherAssessmentPresenter $presenter,
        AssessmentAudit $audit,
    ): JsonResponse {
        $assignment = $scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $assessment = $scope->assessment($assignment, (string) $request->route('assessment'));
        AssessmentLocks::status($assessment, 'published', 'closed');

        $roster = $scope->roster($assignment);
        $pinned = $scope->concepts($assessment->curriculum_version_id);
        $current = $scope->curriculum($assignment)['concepts'] ?? $pinned;
        $locale = app()->getLocale();
        $data = AssessmentResultsPresenter::present(
            $presenter->one($assignment, $assessment),
            $query->forAssessment($assessment, $roster, $current, $pinned, LearnerClock::today(), $locale),
        );

        $audit->rosterView('assessment_results.viewed', $request->user(), $assessment, $assignment->id, $roster->pluck('id')->all());

        return PrivateJson::respond($data);
    }
}
