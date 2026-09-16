<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentEventType;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Academic\Support\AcademicLocks;
use App\Modules\Academic\Support\EnrollmentHistory;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Activates a draft session: every planned enrollment and assignment becomes
 * active in the same transaction, or nothing changes and the conflicts are
 * listed (at most 50, with the total):
 *
 * - enrollment.student_ineligible — not an active Student member any more;
 * - enrollment.current_elsewhere — the student is currently enrolled in
 *   another institute (never ended automatically, never named);
 * - instructor_assignment.instructor_ineligible — not an active Instructor.
 *
 * The institute and session rows are locked exclusively, so structure,
 * enrollment and assignment writes (which hold them shared) wait. A
 * concurrent activation elsewhere that takes a student's current slot first
 * fails the unique index and answers 409; retrying lists the conflict.
 */
final class ActivateAcademicSession
{
    public const MAX_CONFLICTS = 50;

    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AcademicLocks $locks,
        private readonly InstituteAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $admin, string $instituteId, string $sessionId, int $version): AcademicSession
    {
        try {
            return $this->transaction->run(function () use ($admin, $instituteId, $sessionId, $version): AcademicSession {
                $session = $this->locks->session($instituteId, $sessionId, sessionForUpdate: true, instituteForUpdate: true);

                if ($session->status !== AcademicSessionStatus::Draft) {
                    throw new RefusedRequest(ApiErrorCode::AcademicSessionInvalidTransition, 409, ['status' => $session->status->value]);
                }

                AcademicLocks::assertVersion($session, $version);

                $active = AcademicSession::query()->where('institute_id', $instituteId)->where('status', AcademicSessionStatus::Active)->lockForUpdate()->value('id');

                if ($active !== null) {
                    throw new RefusedRequest(ApiErrorCode::AcademicSessionActiveExists, 422, ['active_session_id' => $active]);
                }

                $enrollments = StudentEnrollment::query()->where('academic_session_id', $session->id)->where('status', EnrollmentStatus::Planned)->orderBy('id')->get(['id', 'membership_id', 'student_user_id', 'roll_number']);
                $assignments = InstructorAssignment::query()->where('academic_session_id', $session->id)->where('status', InstructorAssignmentStatus::Planned)->orderBy('id')->get(['id', 'membership_id']);

                $memberships = $this->locks->memberships($instituteId, [
                    AcademicLocks::actorMembershipId($instituteId, $admin->id),
                    ...$enrollments->pluck('membership_id')->all(),
                    ...$assignments->pluck('membership_id')->all(),
                ]);
                $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteAcademicStructureManage);

                // Lock the rows that change, enrollments before assignments.
                StudentEnrollment::query()->whereIn('id', $enrollments->pluck('id'))->orderBy('id')->lockForUpdate()->get(['id']);
                InstructorAssignment::query()->whereIn('id', $assignments->pluck('id'))->orderBy('id')->lockForUpdate()->get(['id']);

                $currentElsewhere = StudentEnrollment::query()
                    ->whereIn('student_user_id', $enrollments->pluck('student_user_id'))
                    ->where('status', EnrollmentStatus::Active)
                    ->pluck('student_user_id')
                    ->flip();

                $conflicts = [];

                foreach ($enrollments as $enrollment) {
                    if (! $this->eligible($memberships->get($enrollment->membership_id), RoleKey::Student)) {
                        $conflicts[] = ['type' => 'enrollment', 'id' => $enrollment->id, 'code' => ApiErrorCode::EnrollmentStudentIneligible->value];
                    } elseif ($currentElsewhere->has($enrollment->student_user_id)) {
                        $conflicts[] = ['type' => 'enrollment', 'id' => $enrollment->id, 'code' => ApiErrorCode::EnrollmentCurrentElsewhere->value];
                    }
                }

                foreach ($assignments as $assignment) {
                    if (! $this->eligible($memberships->get($assignment->membership_id), RoleKey::Instructor)) {
                        $conflicts[] = ['type' => 'assignment', 'id' => $assignment->id, 'code' => ApiErrorCode::InstructorAssignmentInstructorIneligible->value];
                    }
                }

                if ($conflicts !== []) {
                    throw new RefusedRequest(ApiErrorCode::AcademicSessionActivationConflicts, 422, [
                        'conflicts' => array_slice($conflicts, 0, self::MAX_CONFLICTS),
                        'conflict_count' => count($conflicts),
                    ]);
                }

                $now = now();

                StudentEnrollment::query()->whereIn('id', $enrollments->pluck('id'))->update([
                    'status' => EnrollmentStatus::Active->value, 'activated_at' => $now, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
                ]);
                EnrollmentHistory::recordMany(
                    $enrollments->map(fn (StudentEnrollment $enrollment) => ['id' => $enrollment->id, 'roll_number' => $enrollment->roll_number])->all(),
                    EnrollmentEventType::Activated, $admin, EnrollmentStatus::Planned->value, EnrollmentStatus::Active->value, $now,
                );
                InstructorAssignment::query()->whereIn('id', $assignments->pluck('id'))->update([
                    'status' => InstructorAssignmentStatus::Active->value, 'activated_at' => $now, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
                ]);

                $session->forceFill([
                    'status' => AcademicSessionStatus::Active,
                    'activated_at' => $now,
                    'activated_by_user_id' => $admin->id,
                    'version' => $session->version + 1,
                ])->save();

                $this->audit->record('academic_session.activated', $admin, 'academic_session', $session->id, ['academic_session_id' => $session->id, 'version' => $session->version], $instituteId);

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }

    private function eligible(?InstituteMembership $membership, RoleKey $role): bool
    {
        return $membership !== null
            && $membership->status === MembershipStatus::Active
            && $membership->roles->contains('key', $role->value);
    }
}
