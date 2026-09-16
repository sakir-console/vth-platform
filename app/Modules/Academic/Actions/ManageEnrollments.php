<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentEventType;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSection;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Enrollments of existing Student members; accounts are never created or
 * recreated here.
 *
 * - In a draft session a new enrollment is planned (it does not take the
 *   student's current slot); in an active session it is active and needs the
 *   slot free across VTH.
 * - Moves end the row as `moved` and create a linked row with the same live
 *   status, in the same session only.
 * - Active enrollments end as withdrawn or transferred_out with a reason;
 *   planned ones are cancelled. Ended records and closed sessions are
 *   immutable; roll changes are recorded as events.
 *
 * Lock order: institutes → institute_feature_states → academic_sessions
 * (shared) → session_classes → class_sections (shared, ascending) →
 * institute_memberships (ascending) → student_enrollments.
 */
final class ManageEnrollments
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AcademicLocks $locks,
        private readonly InstituteAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    public function enroll(User $admin, string $instituteId, string $membershipId, string $sectionId, ?string $roll): StudentEnrollment
    {
        $found = AcademicLocks::find(ClassSection::class, $instituteId, $sectionId);

        return $this->unique(fn (): StudentEnrollment => $this->transaction->run(function () use ($admin, $instituteId, $membershipId, $found, $roll): StudentEnrollment {
            [$session, $section] = $this->lockSection($instituteId, $found);
            $membership = $this->lockMemberships($admin, $instituteId, $membershipId)->get($membershipId) ?? throw new NotFoundHttpException;
            $this->assertStudent($membership);

            $status = $session->status === AcademicSessionStatus::Draft ? EnrollmentStatus::Planned : EnrollmentStatus::Active;
            $this->assertAvailable($section, $membership->user_id, $roll, $status);

            $enrollment = new StudentEnrollment;
            $enrollment->forceFill([
                'institute_id' => $instituteId,
                'academic_session_id' => $section->academic_session_id,
                'session_class_id' => $section->session_class_id,
                'class_section_id' => $section->id,
                'membership_id' => $membership->id,
                'student_user_id' => $membership->user_id,
                'roll_number' => $roll,
                'status' => $status,
                'enrolled_on' => now()->toDateString(),
                'activated_at' => $status === EnrollmentStatus::Active ? now() : null,
                'created_by_user_id' => $admin->id,
            ])->save();

            EnrollmentHistory::record($enrollment, EnrollmentEventType::Created, $admin, toStatus: $status->value, toRoll: $roll);
            $this->audit->record('enrollment.created', $admin, 'student_enrollment', $enrollment->id, [
                'enrollment_id' => $enrollment->id, 'class_section_id' => $section->id, 'student_user_id' => $membership->user_id, 'to_status' => $status->value,
            ], $instituteId);

            return $enrollment;
        }));
    }

    public function changeRoll(User $admin, string $instituteId, string $enrollmentId, ?string $roll, int $version): StudentEnrollment
    {
        $found = AcademicLocks::find(StudentEnrollment::class, $instituteId, $enrollmentId);

        return $this->unique(fn (): StudentEnrollment => $this->transaction->run(function () use ($admin, $instituteId, $found, $roll, $version): StudentEnrollment {
            [, $section] = $this->lockSection($instituteId, $found->section()->firstOrFail());
            $this->lockMemberships($admin, $instituteId);
            $enrollment = $this->lockLive($found->id, $version);

            if ($enrollment->roll_number !== $roll) {
                $this->assertRollFree($section, $roll, $enrollment->id);
                $from = $enrollment->roll_number;
                $enrollment->forceFill(['roll_number' => $roll, 'version' => $enrollment->version + 1])->save();
                EnrollmentHistory::record($enrollment, EnrollmentEventType::RollChanged, $admin, $enrollment->status->value, $enrollment->status->value, $from, $roll);
                $this->audit->record('enrollment.roll_changed', $admin, 'student_enrollment', $enrollment->id, ['enrollment_id' => $enrollment->id, 'version' => $enrollment->version], $instituteId);
            }

            return $enrollment;
        }));
    }

    public function move(User $admin, string $instituteId, string $enrollmentId, string $targetSectionId, ?string $roll, int $version): StudentEnrollment
    {
        $found = AcademicLocks::find(StudentEnrollment::class, $instituteId, $enrollmentId);
        $target = AcademicLocks::find(ClassSection::class, $instituteId, $targetSectionId);

        if ($target->academic_session_id !== $found->academic_session_id) {
            throw new RefusedRequest(ApiErrorCode::AcademicStructureMismatch, 422);
        }

        return $this->unique(fn (): StudentEnrollment => $this->transaction->run(function () use ($admin, $instituteId, $found, $target, $roll, $version): StudentEnrollment {
            $session = $this->locks->writableSession($instituteId, $found->academic_session_id);

            foreach (collect([$found->session_class_id, $target->session_class_id])->unique()->sort() as $classId) {
                $class = $this->locks->sessionClass($session, $classId);

                if ($classId === $target->session_class_id) {
                    AcademicLocks::assertActive($class);
                }
            }

            foreach (collect([$found->class_section_id, $target->id])->unique()->sort() as $sectionId) {
                $locked = $this->locks->section($session, $sectionId);

                if ($sectionId === $target->id) {
                    AcademicLocks::assertActive($locked);
                    $targetSection = $locked;
                }
            }

            $membership = $this->lockMemberships($admin, $instituteId, $found->membership_id)->get($found->membership_id) ?? throw new NotFoundHttpException;
            $this->assertStudent($membership);
            $current = $this->lockLive($found->id, $version);

            if ($current->class_section_id === $target->id) {
                throw new RefusedRequest(ApiErrorCode::EnrollmentInvalidTransition, 409, ['status' => $current->status->value]);
            }

            $now = now();
            $current->forceFill(['status' => EnrollmentStatus::Moved, 'ended_at' => $now, 'ended_by_user_id' => $admin->id, 'version' => $current->version + 1])->save();
            $this->assertRollFree($targetSection, $roll, $current->id);

            $moved = new StudentEnrollment;
            $moved->forceFill([
                'institute_id' => $instituteId,
                'academic_session_id' => $targetSection->academic_session_id,
                'session_class_id' => $targetSection->session_class_id,
                'class_section_id' => $targetSection->id,
                'membership_id' => $current->membership_id,
                'student_user_id' => $current->student_user_id,
                'roll_number' => $roll,
                'status' => $this->liveStatusOf($found),
                'enrolled_on' => $now->toDateString(),
                'activated_at' => $this->liveStatusOf($found) === EnrollmentStatus::Active ? $now : null,
                'previous_enrollment_id' => $current->id,
                'created_by_user_id' => $admin->id,
            ])->save();

            EnrollmentHistory::record($current, EnrollmentEventType::Moved, $admin, $moved->status->value, EnrollmentStatus::Moved->value, $current->roll_number, $current->roll_number, $moved->id);
            EnrollmentHistory::record($moved, EnrollmentEventType::Created, $admin, toStatus: $moved->status->value, toRoll: $roll, relatedEnrollmentId: $current->id);
            $this->audit->record('enrollment.moved', $admin, 'student_enrollment', $moved->id, [
                'enrollment_id' => $moved->id, 'previous_enrollment_id' => $current->id, 'class_section_id' => $targetSection->id,
            ], $instituteId);

            return $moved;
        }));
    }

    /**
     * Ends an active enrollment (withdrawn or transferred_out) or cancels a
     * planned one. Another institute's enrollment is never touched, and a
     * transfer creates no membership elsewhere.
     */
    public function end(User $admin, string $instituteId, string $enrollmentId, EnrollmentStatus $status, ?string $reason, int $version): StudentEnrollment
    {
        $found = AcademicLocks::find(StudentEnrollment::class, $instituteId, $enrollmentId);

        return $this->transaction->run(function () use ($admin, $instituteId, $found, $status, $reason, $version): StudentEnrollment {
            $this->lockSection($instituteId, $found->section()->firstOrFail(), requireActive: false);
            $this->lockMemberships($admin, $instituteId);
            $enrollment = $this->lockLive($found->id, $version);

            $expected = $status === EnrollmentStatus::Cancelled ? EnrollmentStatus::Planned : EnrollmentStatus::Active;

            if ($enrollment->status !== $expected) {
                throw new RefusedRequest(ApiErrorCode::EnrollmentInvalidTransition, 409, ['status' => $enrollment->status->value]);
            }

            $from = $enrollment->status->value;
            $enrollment->forceFill([
                'status' => $status,
                'ended_at' => now(),
                'ended_by_user_id' => $admin->id,
                'end_reason' => $reason,
                'version' => $enrollment->version + 1,
            ])->save();

            $event = $status === EnrollmentStatus::Cancelled ? EnrollmentEventType::Cancelled : EnrollmentEventType::Ended;
            EnrollmentHistory::record($enrollment, $event, $admin, $from, $status->value, $enrollment->roll_number, $enrollment->roll_number);
            $this->audit->record('enrollment.'.$event->value, $admin, 'student_enrollment', $enrollment->id, ['enrollment_id' => $enrollment->id, 'from_status' => $from, 'to_status' => $status->value], $instituteId);

            return $enrollment;
        });
    }

    /**
     * @return array{AcademicSession, ClassSection}
     */
    private function lockSection(string $instituteId, ClassSection $found, bool $requireActive = true): array
    {
        $session = $this->locks->writableSession($instituteId, $found->academic_session_id);
        $class = $this->locks->sessionClass($session, $found->session_class_id);
        $section = $this->locks->section($session, $found->id);

        if ($requireActive) {
            AcademicLocks::assertActive($class);
            AcademicLocks::assertActive($section);
        }

        return [$session, $section];
    }

    /**
     * Locks the acting admin's membership and any target memberships in
     * ascending order, then re-checks the admin's permission.
     *
     * @return Collection<string, InstituteMembership>
     */
    private function lockMemberships(User $admin, string $instituteId, string ...$targets)
    {
        $memberships = $this->locks->memberships($instituteId, [AcademicLocks::actorMembershipId($instituteId, $admin->id), ...$targets]);
        $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteEnrollmentsManage);

        return $memberships;
    }

    private function lockLive(string $enrollmentId, int $version): StudentEnrollment
    {
        $enrollment = StudentEnrollment::query()->whereKey($enrollmentId)->lockForUpdate()->firstOrFail();

        if (! $enrollment->status->isLive()) {
            throw new RefusedRequest(ApiErrorCode::EnrollmentInvalidTransition, 409, ['status' => $enrollment->status->value]);
        }

        AcademicLocks::assertVersion($enrollment, $version);

        return $enrollment;
    }

    private function assertStudent(InstituteMembership $membership): void
    {
        if ($membership->status !== MembershipStatus::Active || ! $membership->roles->contains('key', RoleKey::Student->value)) {
            throw new RefusedRequest(ApiErrorCode::EnrollmentStudentIneligible, 422);
        }
    }

    private function assertAvailable(ClassSection $section, string $studentUserId, ?string $roll, EnrollmentStatus $status): void
    {
        $live = StudentEnrollment::query()
            ->where('academic_session_id', $section->academic_session_id)
            ->where('student_user_id', $studentUserId)
            ->whereIn('status', EnrollmentStatus::liveValues())
            ->exists();

        if ($live) {
            throw new RefusedRequest(ApiErrorCode::EnrollmentStudentAlreadyEnrolled, 422);
        }

        if ($status === EnrollmentStatus::Active && StudentEnrollment::query()->where('student_user_id', $studentUserId)->where('status', EnrollmentStatus::Active)->exists()) {
            throw new RefusedRequest(ApiErrorCode::EnrollmentCurrentElsewhere, 422);
        }

        $this->assertRollFree($section, $roll);
    }

    private function assertRollFree(ClassSection $section, ?string $roll, ?string $exceptId = null): void
    {
        if ($roll === null) {
            return;
        }

        $taken = StudentEnrollment::query()
            ->where('class_section_id', $section->id)
            ->where('roll_number', $roll)
            ->whereIn('status', EnrollmentStatus::liveValues())
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw new RefusedRequest(ApiErrorCode::EnrollmentRollTaken, 422, ['field' => 'roll_number']);
        }
    }

    private function liveStatusOf(StudentEnrollment $enrollment): EnrollmentStatus
    {
        return $enrollment->status === EnrollmentStatus::Active ? EnrollmentStatus::Active : EnrollmentStatus::Planned;
    }

    /**
     * Maps the enrollment unique indexes to their refusals when a concurrent
     * write wins between the checks and the insert.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $write
     * @return TResult
     */
    private function unique(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $exception) {
            $message = $exception->getMessage();

            throw match (true) {
                str_contains($message, 'student_enrollments_roll_unique') => new RefusedRequest(ApiErrorCode::EnrollmentRollTaken, 422, ['field' => 'roll_number']),
                str_contains($message, 'student_enrollments_current_unique') => new RefusedRequest(ApiErrorCode::EnrollmentCurrentElsewhere, 422),
                str_contains($message, 'student_enrollments_session_student_unique') => new RefusedRequest(ApiErrorCode::EnrollmentStudentAlreadyEnrolled, 422),
                default => new RefusedRequest(ApiErrorCode::Conflict, 409),
            };
        }
    }
}
