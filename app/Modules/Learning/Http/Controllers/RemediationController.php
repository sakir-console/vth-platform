<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Actions\LeaveRemediation;
use App\Modules\Learning\Actions\StartRemediation;
use App\Modules\Learning\Actions\StartRemediationStep;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Requests\LearnerReadRequest;
use App\Modules\Learning\Http\Requests\RemediationCommandRequest;
use App\Modules\Learning\Http\Requests\StartRemediationRequest;
use App\Modules\Learning\Http\Resources\RemediationPresenter;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use Illuminate\Http\JsonResponse;

/**
 * The foundation walk (L11–L14, D-164, spec §6.8, §8.2). Each write runs
 * its Action under the student's profile lock and presents the walk from
 * the transaction's instant. L11 and L13 answer `Idempotent-Replayed`; L14
 * is state-idempotent and sends no header.
 */
final class RemediationController extends Controller
{
    /**
     * L11: POST …/learning/class-subjects/{classSubject}/remediations.
     */
    public function store(StartRemediationRequest $request, StartRemediation $action, RemediationPresenter $presenter): JsonResponse
    {
        $result = $action->handle(
            $request->student(),
            $request->instituteId(),
            (string) $request->route('classSubject'),
            $request->conceptId(),
            $request->requestKey(),
        );

        return LearnerJson::respond(
            $presenter->remediation($result['walk'], $result['enrollment'], $result['now'], app()->getLocale()),
            $result['created'] ? 201 : 200,
            $result['replayed'],
        );
    }

    /**
     * L12: GET …/learning/remediations/{learningRemediation}.
     */
    public function show(LearnerReadRequest $request, LearnerScope $scope, RemediationPresenter $presenter): JsonResponse
    {
        $studentId = $request->student()->id;
        $current = $scope->currentEnrollment($studentId, $request->instituteId());
        $walk = $scope->remediation($studentId, $request->instituteId(), $current, (string) $request->route('learningRemediation'));

        return LearnerJson::respond($presenter->remediation($walk, $current, LearnerClock::now(), app()->getLocale()));
    }

    /**
     * L13: POST …/learning/remediations/{learningRemediation}/runs.
     */
    public function startStep(RemediationCommandRequest $request, StartRemediationStep $action, RemediationPresenter $presenter): JsonResponse
    {
        $locale = app()->getLocale();
        $result = $action->handle(
            $request->student(),
            $request->instituteId(),
            (string) $request->route('learningRemediation'),
            $request->requestKey(),
            $locale,
        );

        return LearnerJson::respond(
            $presenter->stepStart($result['run'], $result['walk'], $result['enrollment'], $result['now'], $locale),
            $result['created'] ? 201 : 200,
            $result['replayed'],
        );
    }

    /**
     * L14: POST …/learning/remediations/{learningRemediation}/leave.
     */
    public function leave(RemediationCommandRequest $request, LeaveRemediation $action, RemediationPresenter $presenter): JsonResponse
    {
        $result = $action->handle($request->student(), $request->instituteId(), (string) $request->route('learningRemediation'));

        return LearnerJson::respond($presenter->remediation($result['walk'], $result['enrollment'], $result['now'], app()->getLocale()));
    }
}
