<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessment\Actions\CancelAssessment;
use App\Modules\Assessment\Actions\CloseAssessment;
use App\Modules\Assessment\Actions\CreateAssessment;
use App\Modules\Assessment\Actions\PublishAssessment;
use App\Modules\Assessment\Actions\SaveAssessmentDraft;
use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Http\Requests\AssessmentTransitionRequest;
use App\Modules\Assessment\Http\Requests\CreateAssessmentRequest;
use App\Modules\Assessment\Http\Requests\PrintAssessmentRequest;
use App\Modules\Assessment\Http\Requests\SaveAssessmentRequest;
use App\Modules\Assessment\Http\Requests\TeacherAssessmentListRequest;
use App\Modules\Assessment\Http\Requests\TeacherAssessmentReadRequest;
use App\Modules\Assessment\Http\Resources\PrintPresenter;
use App\Modules\Assessment\Http\Resources\TeacherAssessmentPresenter;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\TeachingScope;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The teacher's class checks of one assignment (T5–T11, T16; spec §5.6,
 * §6.1): list, build, publish, close, cancel and print. Reads resolve the
 * assignment (TeachingScope, 404) and the check in its section and class
 * subject (404); writes run their Action in one teacher transaction and
 * present the saved check. No child data, so API tokens with the needed
 * ability may use these routes; the lifecycle writes are audited inside
 * their transactions.
 */
final class TeacherAssessmentController extends Controller
{
    public function __construct(
        private readonly TeachingScope $scope,
        private readonly TeacherAssessmentPresenter $presenter,
    ) {}

    /**
     * T5: GET …/my-classes/{instructorAssignment}/assessments.
     */
    public function index(TeacherAssessmentListRequest $request): JsonResponse
    {
        $assignment = $this->scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $page = Assessment::query()
            ->where('institute_id', $assignment->institute_id)
            ->where('class_section_id', $assignment->class_section_id)
            ->where('class_subject_id', $assignment->class_subject_id)
            ->when($request->status() !== null, fn ($query) => $query->where('status', $request->status()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->perPage(), ['*'], 'page', $request->page());

        return PrivateJson::page($this->presenter->rows($assignment, $page->items()), [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ]);
    }

    /**
     * T6: POST …/my-classes/{instructorAssignment}/assessments.
     */
    public function store(CreateAssessmentRequest $request, CreateAssessment $action): JsonResponse
    {
        $result = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('instructorAssignment'), $request->createKey(), $request->title(), $request->delivery());

        return PrivateJson::respond($this->detail($request->context(), $request, $result['assessment']), $result['created'] ? 201 : 200, ! $result['created']);
    }

    /**
     * T7: GET …/my-classes/{instructorAssignment}/assessments/{assessment}.
     */
    public function show(TeacherAssessmentReadRequest $request): JsonResponse
    {
        $assignment = $this->scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $assessment = $this->scope->assessment($assignment, (string) $request->route('assessment'));

        return PrivateJson::respond($this->presenter->detail($assignment, $assessment, app()->getLocale()));
    }

    /**
     * T8: PUT …/my-classes/{instructorAssignment}/assessments/{assessment}.
     */
    public function update(SaveAssessmentRequest $request, SaveAssessmentDraft $action): JsonResponse
    {
        $assessment = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('instructorAssignment'), (string) $request->route('assessment'), $request->draft());

        return PrivateJson::respond($this->detail($request->context(), $request, $assessment));
    }

    /**
     * T9: POST …/assessments/{assessment}/publish.
     */
    public function publish(AssessmentTransitionRequest $request, PublishAssessment $action): JsonResponse
    {
        $assessment = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('instructorAssignment'), (string) $request->route('assessment'), $request->version());

        return PrivateJson::respond($this->detail($request->context(), $request, $assessment));
    }

    /**
     * T10: POST …/assessments/{assessment}/close.
     */
    public function close(AssessmentTransitionRequest $request, CloseAssessment $action): JsonResponse
    {
        $assessment = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('instructorAssignment'), (string) $request->route('assessment'), $request->version());

        return PrivateJson::respond($this->detail($request->context(), $request, $assessment));
    }

    /**
     * T11: POST …/assessments/{assessment}/cancel.
     */
    public function cancel(AssessmentTransitionRequest $request, CancelAssessment $action): JsonResponse
    {
        $assessment = $action->handle($request->actor(), $request->instituteId(), (string) $request->route('instructorAssignment'), (string) $request->route('assessment'), $request->version());

        return PrivateJson::respond($this->detail($request->context(), $request, $assessment));
    }

    /**
     * T16: GET …/assessments/{assessment}/print.
     */
    public function print(PrintAssessmentRequest $request): JsonResponse
    {
        $assignment = $this->scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $assessment = $this->scope->assessment($assignment, (string) $request->route('assessment'));

        if ($assessment->status->value === 'cancelled') {
            throw new RefusedRequest(ApiErrorCode::AssessmentInvalidTransition, 409, ['status' => 'cancelled']);
        }

        return PrivateJson::respond(PrintPresenter::assessment($assignment, $assessment, $request->copy(), app()->getLocale()));
    }

    /**
     * The saved check presented after its write.
     *
     * @return array<string, mixed>
     */
    private function detail(CurrentInstitute $context, Request $request, Assessment $assessment): array
    {
        $assignment = $this->scope->assignment($context, (string) $request->route('instructorAssignment'));

        return $this->presenter->detail($assignment, $assessment->refresh(), app()->getLocale());
    }
}
