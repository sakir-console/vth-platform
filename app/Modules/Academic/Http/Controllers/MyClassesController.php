<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Http\Requests\MyClassRosterRequest;
use App\Modules\Academic\Http\Resources\AcademicPage;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Http\Resources\InstructorAssignmentPresenter;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The classes the signed-in instructor teaches. Every request re-resolves the
 * active user, membership, institute, feature and permission (middleware and
 * CurrentInstitute) and then the assignment itself: only an active assignment
 * of this membership, in an active session, with an active section and
 * subject, opens a roster. Anything else answers 404, so no unassigned
 * student is ever reachable through these endpoints.
 */
final class MyClassesController extends Controller
{
    public function index(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteAssignedClassesView);

        $assignments = $this->assignments($context)
            ->with(['section', 'sessionClass.level', 'classSubject.subject', 'session'])
            ->get();

        $students = StudentEnrollment::query()
            ->whereIn('class_section_id', $assignments->pluck('class_section_id')->unique())
            ->where('status', EnrollmentStatus::Active)
            ->selectRaw('class_section_id, count(*) as total')
            ->groupBy('class_section_id')
            ->pluck('total', 'class_section_id');

        return response()->json([
            'data' => [
                'session' => $assignments->first() === null ? null : AcademicPresenter::sessionSummary($assignments->first()->session),
                'classes' => $assignments
                    ->sortBy(fn (InstructorAssignment $assignment) => [$assignment->sessionClass->level->sort_order, $assignment->section->name, $assignment->classSubject->subject->sort_order])
                    ->map(fn (InstructorAssignment $assignment) => InstructorAssignmentPresenter::myClass($assignment, (int) ($students[$assignment->class_section_id] ?? 0)))
                    ->values()
                    ->all(),
            ],
        ]);
    }

    public function students(MyClassRosterRequest $request, CurrentInstitute $context): JsonResponse
    {
        $assignment = $this->assignments($context)
            ->whereKey((string) $request->route('instructorAssignment'))
            ->with(['section', 'sessionClass.level', 'classSubject.subject'])
            ->first() ?? throw new NotFoundHttpException;

        $roster = StudentEnrollment::query()
            ->where('class_section_id', $assignment->class_section_id)
            ->where('status', EnrollmentStatus::Active)
            ->with('student')
            ->orderByRaw('roll_number is null')
            ->orderByRaw('char_length(roll_number)')
            ->orderBy('roll_number')
            ->orderBy('id');

        return AcademicPage::json(
            $roster->paginate($request->perPage()),
            fn (StudentEnrollment $enrollment) => InstructorAssignmentPresenter::rosterRow($enrollment),
            [
                'section' => ['id' => $assignment->section->id, 'name' => $assignment->section->name],
                'class' => ['level' => AcademicPresenter::level($assignment->sessionClass->level)],
                'subject' => AcademicPresenter::subject($assignment->classSubject->subject),
            ],
        );
    }

    /**
     * Active assignments of this membership in the institute's active session.
     *
     * @return Builder<InstructorAssignment>
     */
    private function assignments(CurrentInstitute $context): Builder
    {
        return InstructorAssignment::query()
            ->where('institute_id', $context->institute->id)
            ->where('membership_id', $context->membership->id)
            ->where('status', InstructorAssignmentStatus::Active)
            ->whereHas('session', fn (Builder $session) => $session->where('status', AcademicSessionStatus::Active))
            ->whereHas('section', fn (Builder $section) => $section->where('status', AcademicRecordStatus::Active))
            ->whereHas('classSubject', fn (Builder $subject) => $subject->where('status', AcademicRecordStatus::Active));
    }
}
