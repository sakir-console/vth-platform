<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Actions\AnswerQuestion;
use App\Modules\Learning\Actions\RecordConfusion;
use App\Modules\Learning\Actions\StartCheckRound;
use App\Modules\Learning\Actions\StartLessonRun;
use App\Modules\Learning\Actions\StartReviewRun;
use App\Modules\Learning\Http\LearnerJson;
use App\Modules\Learning\Http\Requests\AnswerRequest;
use App\Modules\Learning\Http\Requests\CheckRoundRequest;
use App\Modules\Learning\Http\Requests\ConfusionRequest;
use App\Modules\Learning\Http\Requests\LearnerReadRequest;
use App\Modules\Learning\Http\Requests\StartLessonRunRequest;
use App\Modules\Learning\Http\Requests\StartReviewRunRequest;
use App\Modules\Learning\Http\Resources\LearningRunPresenter;
use App\Modules\Learning\Support\LearnerClock;
use App\Modules\Learning\Support\LearnerScope;
use Illuminate\Http\JsonResponse;

/**
 * Lesson and review runs, explain again, check rounds and answers (L4–L9,
 * spec §6.2–§6.5, §8.2). Each write runs its Action under the student's
 * profile lock and presents the run from the transaction's instant.
 * L4, L5, L7 and L9 answer `Idempotent-Replayed`; L8 is state-idempotent
 * and sends no header.
 */
final class LearningRunController extends Controller
{
    /**
     * L4: POST …/learning/class-subjects/{classSubject}/lessons/{content}/runs.
     */
    public function startLesson(StartLessonRunRequest $request, StartLessonRun $action, LearningRunPresenter $presenter): JsonResponse
    {
        $result = $action->handle(
            $request->student(),
            $request->instituteId(),
            (string) $request->route('classSubject'),
            (string) $request->route('content'),
            $request->requestKey(),
        );

        return LearnerJson::respond(
            $presenter->run($result['run'], $result['enrollment'], $result['now'], app()->getLocale()),
            $result['created'] ? 201 : 200,
            $result['replayed'],
        );
    }

    /**
     * L5: POST …/learning/class-subjects/{classSubject}/reviews.
     */
    public function startReview(StartReviewRunRequest $request, StartReviewRun $action, LearningRunPresenter $presenter): JsonResponse
    {
        $locale = app()->getLocale();
        $result = $action->handle(
            $request->student(),
            $request->instituteId(),
            (string) $request->route('classSubject'),
            $request->conceptId(),
            $request->requestKey(),
            $locale,
        );

        return LearnerJson::respond(
            $presenter->run($result['run'], $result['enrollment'], $result['now'], $locale),
            $result['created'] ? 201 : 200,
            $result['replayed'],
        );
    }

    /**
     * L6: GET …/learning/runs/{learningRun}.
     */
    public function show(LearnerReadRequest $request, LearnerScope $scope, LearningRunPresenter $presenter): JsonResponse
    {
        $studentId = $request->student()->id;
        $current = $scope->currentEnrollment($studentId, $request->instituteId());
        $run = $scope->run($studentId, $request->instituteId(), $current, (string) $request->route('learningRun'));

        return LearnerJson::respond($presenter->run($run, $current, LearnerClock::now(), app()->getLocale()));
    }

    /**
     * L7: POST …/learning/runs/{learningRun}/confusions.
     */
    public function confusion(ConfusionRequest $request, RecordConfusion $action, LearningRunPresenter $presenter): JsonResponse
    {
        $locale = app()->getLocale();
        $result = $action->handle(
            $request->student(),
            $request->instituteId(),
            (string) $request->route('learningRun'),
            $request->fromVariant(),
            $request->blockLineageId(),
            $request->requestKey(),
            $locale,
        );

        return LearnerJson::respond(
            $presenter->confusion($result['run'], $result['to_variant'], $result['enrollment'], $result['now'], $locale),
            200,
            $result['replayed'],
        );
    }

    /**
     * L8: POST …/learning/runs/{learningRun}/checks.
     */
    public function check(CheckRoundRequest $request, StartCheckRound $action, LearningRunPresenter $presenter): JsonResponse
    {
        $locale = app()->getLocale();
        $result = $action->handle($request->student(), $request->instituteId(), (string) $request->route('learningRun'), $request->roundNumber(), $locale);

        return LearnerJson::respond($presenter->state($result['run'], $result['enrollment'], $result['now'], $locale));
    }

    /**
     * L9: POST …/learning/runs/{learningRun}/answers.
     */
    public function answer(AnswerRequest $request, AnswerQuestion $action, LearningRunPresenter $presenter): JsonResponse
    {
        $locale = app()->getLocale();
        $result = $action->handle(
            $request->student(),
            $request->instituteId(),
            (string) $request->route('learningRun'),
            $request->runQuestionId(),
            $request->answer(),
            $request->requestKey(),
            $locale,
        );

        return LearnerJson::respond(
            $presenter->answer($result['run'], $result['response_id'], $result['enrollment'], $result['now'], $locale),
            200,
            $result['replayed'],
        );
    }
}
