<?php

namespace App\Modules\Analytics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Http\Requests\ClassInsightsRequest;
use App\Modules\Analytics\Http\Resources\ClassInsightsPresenter;
use App\Modules\Analytics\Http\Resources\StudentInsightPresenter;
use App\Modules\Analytics\Support\ClassInsightsQuery;
use App\Modules\Analytics\Support\InsightAudit;
use App\Modules\Analytics\Support\StudentInsightQuery;
use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Support\TeachingScope;
use Illuminate\Http\JsonResponse;

/**
 * The teacher's class insights of one active assignment (T1) and the page
 * of one child of its section (T2), spec §5.7 (D-212…D-217, D-233, D-235):
 * in the signed-in browser only; the assignment re-resolved (404, also for
 * a self-assigned Institute Admin, D-234) and, for T2, the path enrolment
 * an active enrolment of its section now (404). The read model is computed
 * on read; the audit row (fail-closed) is written after the data is built
 * and before it is sent.
 */
final class ClassInsightsController extends Controller
{
    public function __construct(
        private readonly TeachingScope $scope,
        private readonly InsightAudit $audit,
    ) {}

    /**
     * T1: GET …/my-classes/{instructorAssignment}/insights.
     */
    public function show(ClassInsightsRequest $request, ClassInsightsQuery $query): JsonResponse
    {
        $assignment = $this->scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $roster = $this->scope->roster($assignment);
        $insights = $query->forAssignment($assignment, $roster, app()->getLocale());
        $data = ClassInsightsPresenter::present(TeachingScope::assignmentRef($assignment), $insights);

        $this->audit->classViewed($request->user(), $assignment, $roster->pluck('id')->values()->all(), count($insights['misconceptions']));

        return PrivateJson::respond($data);
    }

    /**
     * T2: GET …/my-classes/{instructorAssignment}/insights/students/{enrollment}.
     */
    public function student(ClassInsightsRequest $request, StudentInsightQuery $query): JsonResponse
    {
        $assignment = $this->scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $enrollment = $this->scope->child($assignment, (string) $request->route('enrollment'));
        $data = StudentInsightPresenter::present(
            TeachingScope::assignmentRef($assignment),
            TeachingScope::studentRef($enrollment),
            $query->forChild($assignment, $enrollment, app()->getLocale()),
        );

        $this->audit->studentViewed($request->user(), $assignment, $enrollment);

        return PrivateJson::respond($data);
    }
}
