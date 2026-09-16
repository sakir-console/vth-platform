<?php

namespace App\Modules\Academic\Actions;

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Support\AcademicLocks;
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
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An Institute Admin puts an active Instructor member in charge of one
 * subject of one section. In a draft session the assignment is planned and
 * grants nothing until the session is activated; in an active session it is
 * active at once. Ending or cancelling takes effect on the instructor's very
 * next request, because roster access is resolved per request.
 *
 * Lock order: institutes → institute_feature_states → academic_sessions
 * (shared) → session_classes → class_sections → class_subjects →
 * institute_memberships (ascending) → instructor_assignments.
 */
final class ManageInstructorAssignments
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AcademicLocks $locks,
        private readonly InstituteAuthority $authority,
        private readonly AuditRecorder $audit,
    ) {}

    public function assign(User $admin, string $instituteId, string $membershipId, string $sectionId, string $classSubjectId): InstructorAssignment
    {
        $section = AcademicLocks::find(ClassSection::class, $instituteId, $sectionId);
        $subject = AcademicLocks::find(ClassSubject::class, $instituteId, $classSubjectId);

        if ($section->session_class_id !== $subject->session_class_id) {
            throw new RefusedRequest(ApiErrorCode::AcademicStructureMismatch, 422);
        }

        try {
            return $this->transaction->run(function () use ($admin, $instituteId, $membershipId, $section, $subject): InstructorAssignment {
                $session = $this->locks->writableSession($instituteId, $section->academic_session_id);
                AcademicLocks::assertActive($this->locks->sessionClass($session, $section->session_class_id));
                AcademicLocks::assertActive($this->locks->section($session, $section->id));
                AcademicLocks::assertActive($this->locks->classSubject($session, $subject->id));

                $memberships = $this->locks->memberships($instituteId, [AcademicLocks::actorMembershipId($instituteId, $admin->id), $membershipId]);
                $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteInstructorAssignmentsManage);

                $membership = $memberships->get($membershipId) ?? throw new NotFoundHttpException;
                $this->assertInstructor($membership);

                $status = $session->status === AcademicSessionStatus::Draft
                    ? InstructorAssignmentStatus::Planned
                    : InstructorAssignmentStatus::Active;

                $assignment = new InstructorAssignment;
                $assignment->forceFill([
                    'institute_id' => $instituteId,
                    'academic_session_id' => $section->academic_session_id,
                    'session_class_id' => $section->session_class_id,
                    'class_section_id' => $section->id,
                    'class_subject_id' => $subject->id,
                    'membership_id' => $membership->id,
                    'instructor_user_id' => $membership->user_id,
                    'status' => $status,
                    'assigned_by_user_id' => $admin->id,
                    'activated_at' => $status === InstructorAssignmentStatus::Active ? now() : null,
                ])->save();

                $this->audit->record('instructor_assignment.created', $admin, 'instructor_assignment', $assignment->id, [
                    'assignment_id' => $assignment->id, 'class_section_id' => $section->id, 'class_subject_id' => $subject->id,
                    'membership_id' => $membership->id, 'to_status' => $status->value,
                ], $instituteId);

                return $assignment;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::InstructorAssignmentDuplicate, 422);
        }
    }

    /**
     * Ends an active assignment or cancels a planned one; the instructor
     * loses the roster on the next request.
     */
    public function end(User $admin, string $instituteId, string $assignmentId, InstructorAssignmentStatus $status, ?string $reason, int $version): InstructorAssignment
    {
        $found = AcademicLocks::find(InstructorAssignment::class, $instituteId, $assignmentId);

        return $this->transaction->run(function () use ($admin, $instituteId, $found, $status, $reason, $version): InstructorAssignment {
            $this->locks->writableSession($instituteId, $found->academic_session_id);
            $this->locks->memberships($instituteId, [AcademicLocks::actorMembershipId($instituteId, $admin->id)]);
            $this->authority->recheck($admin, $instituteId, PermissionKey::InstituteInstructorAssignmentsManage);

            $assignment = InstructorAssignment::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $expected = $status === InstructorAssignmentStatus::Cancelled
                ? InstructorAssignmentStatus::Planned
                : InstructorAssignmentStatus::Active;

            if ($assignment->status !== $expected) {
                throw new RefusedRequest(ApiErrorCode::InstructorAssignmentInvalidTransition, 409, ['status' => $assignment->status->value]);
            }

            AcademicLocks::assertVersion($assignment, $version);

            $from = $assignment->status->value;
            $assignment->forceFill([
                'status' => $status,
                'ended_at' => now(),
                'ended_by_user_id' => $admin->id,
                'end_reason' => $reason,
                'version' => $assignment->version + 1,
            ])->save();

            $this->audit->record('instructor_assignment.'.$status->value, $admin, 'instructor_assignment', $assignment->id, [
                'assignment_id' => $assignment->id, 'from_status' => $from, 'to_status' => $status->value,
            ], $instituteId);

            return $assignment;
        });
    }

    private function assertInstructor(InstituteMembership $membership): void
    {
        if ($membership->status !== MembershipStatus::Active || ! $membership->roles->contains('key', RoleKey::Instructor->value)) {
            throw new RefusedRequest(ApiErrorCode::InstructorAssignmentInstructorIneligible, 422);
        }
    }
}
