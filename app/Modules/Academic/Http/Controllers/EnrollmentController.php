<?php

namespace App\Modules\Academic\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Actions\ManageEnrollments;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Http\Requests\CancelEnrollmentRequest;
use App\Modules\Academic\Http\Requests\EndEnrollmentRequest;
use App\Modules\Academic\Http\Requests\EnrollmentListRequest;
use App\Modules\Academic\Http\Requests\MoveEnrollmentRequest;
use App\Modules\Academic\Http\Requests\StoreEnrollmentRequest;
use App\Modules\Academic\Http\Requests\UpdateEnrollmentRollRequest;
use App\Modules\Academic\Http\Resources\AcademicPage;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Http\Resources\EnrollmentPresenter;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Academic\Models\StudentEnrollmentEvent;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Enrollments of the institute in the path for Institute Admins. Sections,
 * sessions and enrollments of other institutes answer 404.
 */
final class EnrollmentController extends Controller
{
    public function section(EnrollmentListRequest $request, CurrentInstitute $context): JsonResponse
    {
        $section = AcademicLocks::find(ClassSection::class, $context->institute->id, (string) $request->route('classSection'))->load('session');
        $manage = $this->canManage($context, $section->session);

        return AcademicPage::json(
            $request->sectionEnrollments($section)->paginate($request->perPage()),
            fn (StudentEnrollment $enrollment) => EnrollmentPresenter::row($enrollment, $manage),
            ['section' => ['id' => $section->id, 'name' => $section->name, 'status' => $section->status->value], 'session' => AcademicPresenter::sessionSummary($section->session)],
        );
    }

    public function unenrolled(EnrollmentListRequest $request, CurrentInstitute $context): JsonResponse
    {
        $session = AcademicLocks::find(AcademicSession::class, $context->institute->id, (string) $request->route('academicSession'));
        $page = $request->unenrolled($session)->paginate($request->perPage());
        $current = StudentEnrollment::query()
            ->whereIn('student_user_id', collect($page->items())->pluck('user_id'))
            ->where('status', EnrollmentStatus::Active)
            ->pluck('institute_id', 'student_user_id')
            ->all();

        return AcademicPage::json(
            $page,
            fn (InstituteMembership $membership) => EnrollmentPresenter::unenrolled($membership, $current),
            ['session' => AcademicPresenter::sessionSummary($session)],
        );
    }

    public function show(Request $request, CurrentInstitute $context): JsonResponse
    {
        $context->authorize(PermissionKey::InstituteEnrollmentsView);

        return $this->detail(AcademicLocks::find(StudentEnrollment::class, $context->institute->id, $this->enrollmentId($request)), $context);
    }

    public function events(EnrollmentListRequest $request, CurrentInstitute $context): JsonResponse
    {
        $enrollment = AcademicLocks::find(StudentEnrollment::class, $context->institute->id, $this->enrollmentId($request));

        return AcademicPage::json($request->events($enrollment)->paginate($request->perPage()), fn (StudentEnrollmentEvent $event) => EnrollmentPresenter::event($event));
    }

    public function store(StoreEnrollmentRequest $request, CurrentInstitute $context, ManageEnrollments $action): JsonResponse
    {
        $enrollment = $action->enroll($this->user($request), $context->institute->id, $request->membershipId(), $request->sectionId(), $request->roll());

        return $this->detail($enrollment, $context, 201);
    }

    public function updateRoll(UpdateEnrollmentRollRequest $request, CurrentInstitute $context, ManageEnrollments $action): JsonResponse
    {
        return $this->detail($action->changeRoll($this->user($request), $context->institute->id, $this->enrollmentId($request), $request->roll(), $request->version()), $context);
    }

    public function move(MoveEnrollmentRequest $request, CurrentInstitute $context, ManageEnrollments $action): JsonResponse
    {
        $moved = $action->move($this->user($request), $context->institute->id, $this->enrollmentId($request), $request->sectionId(), $request->roll(), $request->version());

        return $this->detail($moved, $context, 201);
    }

    public function end(EndEnrollmentRequest $request, CurrentInstitute $context, ManageEnrollments $action): JsonResponse
    {
        return $this->detail($action->end($this->user($request), $context->institute->id, $this->enrollmentId($request), $request->status(), $request->reason(), $request->version()), $context);
    }

    public function cancel(CancelEnrollmentRequest $request, CurrentInstitute $context, ManageEnrollments $action): JsonResponse
    {
        return $this->detail($action->end($this->user($request), $context->institute->id, $this->enrollmentId($request), EnrollmentStatus::Cancelled, null, $request->version()), $context);
    }

    private function detail(StudentEnrollment $enrollment, CurrentInstitute $context, int $status = 200): JsonResponse
    {
        return response()->json(['data' => EnrollmentPresenter::detail($enrollment->refresh(), $context->can(PermissionKey::InstituteEnrollmentsManage))], $status);
    }

    private function canManage(CurrentInstitute $context, AcademicSession $session): bool
    {
        return $context->can(PermissionKey::InstituteEnrollmentsManage) && $session->status !== AcademicSessionStatus::Closed;
    }

    private function enrollmentId(Request $request): string
    {
        return (string) $request->route('enrollment');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
