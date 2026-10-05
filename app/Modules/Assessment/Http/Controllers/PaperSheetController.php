<?php

namespace App\Modules\Assessment\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Assessment\Actions\SavePaperSheet;
use App\Modules\Assessment\Http\PrivateJson;
use App\Modules\Assessment\Http\Requests\SavePaperSheetRequest;
use App\Modules\Assessment\Http\Requests\TeacherAssessmentReadRequest;
use App\Modules\Assessment\Http\Resources\PaperSheetPresenter;
use App\Modules\Assessment\Http\Resources\TeacherAssessmentPresenter;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentAudit;
use App\Modules\Assessment\Support\AssessmentLocks;
use App\Modules\Assessment\Support\TeachingScope;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Paper mark entry of a paper check (T13–T15, spec §5.6 Paper sheets,
 * D-209, D-217, D-233), in the signed-in browser only. The assignment
 * (404), then a `paper` check of its section and class subject (an in-app
 * check answers 404, never 409), then its status (a draft or cancelled
 * check answers 409 assessment.invalid_transition + status), then the path
 * child on the section's roster now (404). Reads write their audit row,
 * fail-closed, before the data is sent; a save writes it inside its
 * transaction.
 */
final class PaperSheetController extends Controller
{
    public function __construct(
        private readonly TeachingScope $scope,
        private readonly TeacherAssessmentPresenter $presenter,
        private readonly AssessmentAudit $audit,
    ) {}

    /**
     * T13: GET …/assessments/{assessment}/paper-sheets.
     */
    public function index(TeacherAssessmentReadRequest $request): JsonResponse
    {
        [$assignment, $assessment] = $this->paperCheck($request);
        $roster = $this->scope->roster($assignment);
        $data = PaperSheetPresenter::roster($this->presenter->one($assignment, $assessment), $assessment, $roster);

        $this->audit->rosterView('assessment_paper_sheets.viewed', $request->user(), $assessment, $assignment->id, $roster->pluck('id')->all());

        return PrivateJson::respond($data);
    }

    /**
     * T14: GET …/assessments/{assessment}/paper-sheets/{enrollment}.
     */
    public function show(TeacherAssessmentReadRequest $request): JsonResponse
    {
        [$assignment, $assessment] = $this->paperCheck($request);
        $enrollment = $this->scope->child($assignment, (string) $request->route('enrollment'));
        $data = PaperSheetPresenter::sheet($this->presenter->one($assignment, $assessment), $assessment, $enrollment, $this->scope->roster($assignment), app()->getLocale());

        $this->audit->childView('assessment_paper_sheet.viewed', $request->user(), $assessment, $assignment->id, $enrollment);

        return PrivateJson::respond($data);
    }

    /**
     * T15: PUT …/assessments/{assessment}/paper-sheets/{enrollment}.
     */
    public function update(SavePaperSheetRequest $request, SavePaperSheet $action): JsonResponse
    {
        $result = $action->handle(
            $request->actor(),
            $request->instituteId(),
            (string) $request->route('instructorAssignment'),
            (string) $request->route('assessment'),
            (string) $request->route('enrollment'),
            $request->version(),
            $request->absent(),
            $request->marks(),
        );
        $assignment = $this->scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $assessment = $result['assessment']->refresh();

        return PrivateJson::respond(PaperSheetPresenter::sheet(
            $this->presenter->one($assignment, $assessment),
            $assessment,
            $result['enrollment'],
            $this->scope->roster($assignment),
            app()->getLocale(),
        ));
    }

    /**
     * The assignment and its paper check, readable (published or closed).
     *
     * @return array{0: InstructorAssignment, 1: Assessment}
     */
    private function paperCheck(TeacherAssessmentReadRequest $request): array
    {
        $assignment = $this->scope->assignment($request->context(), (string) $request->route('instructorAssignment'));
        $assessment = $this->scope->assessment($assignment, (string) $request->route('assessment'));

        if ($assessment->delivery->value !== 'paper') {
            throw new NotFoundHttpException;
        }

        AssessmentLocks::status($assessment, 'published', 'closed');

        return [$assignment, $assessment];
    }
}
