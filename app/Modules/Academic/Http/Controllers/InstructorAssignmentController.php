<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Actions\ManageInstructorAssignments;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Http\Requests\EndInstructorAssignmentRequest;
use App\Modules\Academic\Http\Requests\InstructorAssignmentListRequest;
use App\Modules\Academic\Http\Requests\StoreInstructorAssignmentRequest;
use App\Modules\Academic\Http\Resources\AcademicPage;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Http\Resources\InstructorAssignmentPresenter;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Instructor assignments of the institute in the path, for Institute Admins.
 */
final class InstructorAssignmentController extends Controller
{
    public function index(InstructorAssignmentListRequest $request, CurrentInstitute $context): JsonResponse
    {
        $session = $this->session($request, $context);
        $manage = $context->can(PermissionKey::InstituteInstructorAssignmentsManage) && $session->status !== AcademicSessionStatus::Closed;

        return AcademicPage::json(
            $request->assignments($session)->paginate($request->perPage()),
            fn (InstructorAssignment $assignment) => InstructorAssignmentPresenter::adminRow($assignment, $manage),
            ['session' => AcademicPresenter::sessionSummary($session)],
        );
    }

    public function assignable(InstructorAssignmentListRequest $request, CurrentInstitute $context): JsonResponse
    {
        $session = $this->session($request, $context);
        $page = $request->assignable($session)->paginate($request->perPage());
        $counts = InstructorAssignment::query()
            ->where('academic_session_id', $session->id)
            ->whereIn('status', InstructorAssignmentStatus::liveValues())
            ->whereIn('membership_id', collect($page->items())->pluck('id'))
            ->selectRaw('membership_id, count(*) as total')
            ->groupBy('membership_id')
            ->pluck('total', 'membership_id');

        return AcademicPage::json(
            $page,
            fn (InstituteMembership $membership) => InstructorAssignmentPresenter::assignable($membership, (int) ($counts[$membership->id] ?? 0)),
            ['session' => AcademicPresenter::sessionSummary($session)],
        );
    }

    public function store(StoreInstructorAssignmentRequest $request, CurrentInstitute $context, ManageInstructorAssignments $action): JsonResponse
    {
        $assignment = $action->assign($this->user($request), $context->institute->id, $request->membershipId(), $request->sectionId(), $request->classSubjectId());

        return $this->row($assignment, $context, 201);
    }

    public function end(EndInstructorAssignmentRequest $request, CurrentInstitute $context, ManageInstructorAssignments $action): JsonResponse
    {
        $assignment = $action->end($this->user($request), $context->institute->id, $this->assignmentId($request), InstructorAssignmentStatus::Ended, $request->reason(), $request->version());

        return $this->row($assignment, $context);
    }

    public function cancel(EndInstructorAssignmentRequest $request, CurrentInstitute $context, ManageInstructorAssignments $action): JsonResponse
    {
        $assignment = $action->end($this->user($request), $context->institute->id, $this->assignmentId($request), InstructorAssignmentStatus::Cancelled, null, $request->version());

        return $this->row($assignment, $context);
    }

    private function row(InstructorAssignment $assignment, CurrentInstitute $context, int $status = 200): JsonResponse
    {
        $assignment = $assignment->refresh()->load(['section', 'classSubject.subject', 'instructor']);

        return response()->json([
            'data' => InstructorAssignmentPresenter::adminRow($assignment, $context->can(PermissionKey::InstituteInstructorAssignmentsManage)),
        ], $status);
    }

    private function session(Request $request, CurrentInstitute $context): AcademicSession
    {
        return AcademicLocks::find(AcademicSession::class, $context->institute->id, (string) $request->route('academicSession'));
    }

    private function assignmentId(Request $request): string
    {
        return (string) $request->route('instructorAssignment');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
