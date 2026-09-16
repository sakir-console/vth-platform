<?php

namespace App\Modules\Academic\Http\Resources;

use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Institute\Models\InstituteMembership;

/**
 * Instructor assignments for Institute Admins, and an instructor's own
 * classes. A roster row carries the student's name, roll number and
 * enrollment status only — no contact details, guardians or usernames.
 */
final class InstructorAssignmentPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function adminRow(InstructorAssignment $assignment, bool $manage): array
    {
        return [
            'id' => $assignment->id,
            'status' => $assignment->status->value,
            'version' => $assignment->version,
            'activated_at' => $assignment->activated_at?->toIso8601String(),
            'ended_at' => $assignment->ended_at?->toIso8601String(),
            'end_reason' => $assignment->end_reason,
            'instructor' => [
                'membership_id' => $assignment->membership_id,
                'id' => $assignment->instructor->id,
                'display_name' => $assignment->instructor->display_name,
            ],
            'section' => ['id' => $assignment->section->id, 'name' => $assignment->section->name],
            'subject' => ['id' => $assignment->classSubject->id, ...AcademicPresenter::subject($assignment->classSubject->subject)],
            'allowed_actions' => [
                'end' => $manage && $assignment->status === InstructorAssignmentStatus::Active,
                'cancel' => $manage && $assignment->status === InstructorAssignmentStatus::Planned,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function assignable(InstituteMembership $membership, int $liveAssignments): array
    {
        return [
            'membership_id' => $membership->id,
            'instructor' => ['id' => $membership->user->id, 'display_name' => $membership->user->display_name],
            'live_assignments' => $liveAssignments,
        ];
    }

    /**
     * One class the signed-in instructor currently teaches.
     *
     * @return array<string, mixed>
     */
    public static function myClass(InstructorAssignment $assignment, int $students): array
    {
        return [
            'assignment_id' => $assignment->id,
            'section' => ['id' => $assignment->section->id, 'name' => $assignment->section->name],
            'class' => ['level' => AcademicPresenter::level($assignment->sessionClass->level)],
            'subject' => AcademicPresenter::subject($assignment->classSubject->subject),
            'students' => $students,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function rosterRow(StudentEnrollment $enrollment): array
    {
        return [
            'enrollment_id' => $enrollment->id,
            'display_name' => $enrollment->student->display_name,
            'roll_number' => $enrollment->roll_number,
            'status' => $enrollment->status->value,
        ];
    }
}
