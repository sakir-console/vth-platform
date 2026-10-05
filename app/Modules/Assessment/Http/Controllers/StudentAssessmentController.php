<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\AnswerAttemptItem;
use App\Modules\Assessment\Actions\StartAttempt;
use App\Modules\Assessment\Actions\SubmitAttempt;
use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Http\Requests\AttemptAnswerRequest;
use App\Modules\Assessment\Http\Requests\StudentAssessmentCommandRequest;
use App\Modules\Assessment\Http\Requests\StudentAssessmentReadRequest;
use App\Modules\Assessment\Http\Resources\StudentAssessmentPresenter;
use App\Modules\Assessment\Support\StudentAssessmentScope;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use Illuminate\Http\JsonResponse;

/**
 * The child's own in-app class checks (S1–S5, spec §4.5, §5.6, D-208,
 * D-227): the list, one check, and the attempt writers under the child's
 * profile lock. Only checks of the **current** enrolment's section answer;
 * drafts, cancelled and paper checks, and every check of a section the
 * child moved away from, answer 404. Responses never carry a correctness.
 */
final class StudentAssessmentController extends Controller
{
    public function __construct(private readonly StudentAssessmentPresenter $presenter) {}

    /**
     * S1: GET /institutes/{institute}/my-assessments.
     */
    public function index(StudentAssessmentReadRequest $request): JsonResponse
    {
        return PrivateJson::respond($this->presenter->list($request->actor()->id, $request->instituteId()));
    }

    /**
     * S2: GET /institutes/{institute}/my-assessments/{assessment}.
     */
    public function show(StudentAssessmentReadRequest $request, LearnerScope $learner, StudentAssessmentScope $scope): JsonResponse
    {
        $studentId = $request->actor()->id;
        $current = $learner->currentEnrollment($studentId, $request->instituteId());
        $assessment = $scope->find($current, (string) $request->route('assessment'));

        return PrivateJson::respond($this->presenter->view(
            $assessment,
            $studentId,
            $current,
            LearnerClock::now(),
            $request->context()->can(PermissionKey::InstituteLearningUse),
            app()->getLocale(),
        ));
    }

    /**
     * S3: POST /institutes/{institute}/my-assessments/{assessment}/attempt.
     */
    public function start(StudentAssessmentCommandRequest $request, StartAttempt $action): JsonResponse
    {
        $result = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('assessment'), $request->requestKey());

        return PrivateJson::respond(
            $this->presenter->view($result['assessment'], $request->actor()->id, $result['enrollment'], $result['now'], $request->context()->can(PermissionKey::InstituteLearningUse), app()->getLocale()),
            $result['created'] ? 201 : 200,
            $result['replayed'],
        );
    }

    /**
     * S4: POST /institutes/{institute}/my-assessments/{assessment}/attempt/answers.
     */
    public function answer(AttemptAnswerRequest $request, AnswerAttemptItem $action): JsonResponse
    {
        $result = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('assessment'), $request->itemId(), $request->answer(), $request->requestKey());

        return PrivateJson::respond(
            $this->presenter->answered($result['assessment'], $result['attempt'], $result['item']->id, $result['now'], app()->getLocale()),
            200,
            $result['replayed'],
        );
    }

    /**
     * S5: POST /institutes/{institute}/my-assessments/{assessment}/attempt/submit.
     */
    public function submit(StudentAssessmentCommandRequest $request, SubmitAttempt $action): JsonResponse
    {
        $result = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('assessment'));

        return PrivateJson::respond($this->presenter->view(
            $result['assessment'],
            $request->actor()->id,
            $result['enrollment'],
            $result['now'],
            $request->context()->can(PermissionKey::InstituteLearningUse),
            app()->getLocale(),
        ));
    }
}
