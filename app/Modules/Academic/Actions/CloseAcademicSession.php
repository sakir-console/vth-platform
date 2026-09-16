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
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\InstituteAuthority;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Closes a draft or active session in one transaction: active enrollments
 * are completed, planned ones cancelled; active assignments end, planned ones
 * are cancelled. The session and everything in it are then immutable.
 */
final class CloseAcademicSession
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AcademicLocks $locks,
        private readonly InstituteAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $admin, string $instituteId, string $sessionId, int $version): AcademicSession
    {
        return $this->transaction->run(function () use ($admin, $instituteId, $sessionId, $version): AcademicSession {
            $session = $this->locks->session($instituteId, $sessionId, sessionForUpdate: true, instituteForUpdate: true);

            if ($session->status === AcademicSessionStatus::Closed) {
                throw new RefusedRequest(ApiErrorCode::AcademicSessionInvalidTransition, 409, ['status' => $session->status->value]);
            }

            AcademicLocks::assertVersion($session, $version);
            $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteAcademicStructureManage);

            $now = now();
            $enrollments = StudentEnrollment::query()->where('academic_session_id', $session->id)->whereIn('status', EnrollmentStatus::liveValues())->orderBy('id')->lockForUpdate()->get(['id', 'status', 'roll_number']);
            InstructorAssignment::query()->where('academic_session_id', $session->id)->whereIn('status', InstructorAssignmentStatus::liveValues())->orderBy('id')->lockForUpdate()->get(['id']);

            $this->endEnrollments($enrollments->where('status', EnrollmentStatus::Active)->pluck('roll_number', 'id')->all(), EnrollmentStatus::Active, EnrollmentStatus::Completed, EnrollmentEventType::Completed, $admin, $now);
            $this->endEnrollments($enrollments->where('status', EnrollmentStatus::Planned)->pluck('roll_number', 'id')->all(), EnrollmentStatus::Planned, EnrollmentStatus::Cancelled, EnrollmentEventType::Cancelled, $admin, $now);

            foreach ([[InstructorAssignmentStatus::Active, InstructorAssignmentStatus::Ended], [InstructorAssignmentStatus::Planned, InstructorAssignmentStatus::Cancelled]] as [$from, $to]) {
                InstructorAssignment::query()->where('academic_session_id', $session->id)->where('status', $from)->update([
                    'status' => $to->value, 'ended_at' => $now, 'ended_by_user_id' => $admin->id, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
                ]);
            }

            $session->forceFill([
                'status' => AcademicSessionStatus::Closed,
                'closed_at' => $now,
                'closed_by_user_id' => $admin->id,
                'version' => $session->version + 1,
            ])->save();

            $this->audit->record('academic_session.closed', $admin, 'academic_session', $session->id, ['academic_session_id' => $session->id, 'version' => $session->version], $instituteId);

            return $session;
        });
    }

    /**
     * @param  array<string, string|null>  $rolls  enrollment id => roll number
     */
    private function endEnrollments(array $rolls, EnrollmentStatus $from, EnrollmentStatus $to, EnrollmentEventType $event, User $admin, Carbon $now): void
    {
        if ($rolls === []) {
            return;
        }

        StudentEnrollment::query()->whereIn('id', array_keys($rolls))->update([
            'status' => $to->value, 'ended_at' => $now, 'ended_by_user_id' => $admin->id, 'version' => DB::raw('version + 1'), 'updated_at' => $now,
        ]);

        EnrollmentHistory::recordMany(
            array_map(fn (string $id, ?string $roll) => ['id' => $id, 'roll_number' => $roll], array_keys($rolls), array_values($rolls)),
            $event, $admin, $from->value, $to->value, $now,
        );
    }
}
