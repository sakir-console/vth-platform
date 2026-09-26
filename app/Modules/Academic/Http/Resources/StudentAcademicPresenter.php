<?php

namespace App\Modules\Academic\Http\Resources;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;

/**
 * One student's own academic details at one institute: the current
 * enrollment with its class, section and subjects, planned enrollments in a
 * session that has not started yet, and a bounded history of earlier
 * enrollments at the same institute. A planned enrollment is upcoming, never
 * history: it has not happened yet. Guardians see exactly this for
 * a child they have a verified link to, at that link's institute only —
 * never another institute's records, other students or teacher names.
 */
final class StudentAcademicPresenter
{
    public const MAX_HISTORY = 10;

    /**
     * @return array<string, mixed>
     */
    public static function forStudent(string $instituteId, string $studentUserId): array
    {
        $enrollments = StudentEnrollment::query()
            ->where('institute_id', $instituteId)
            ->where('student_user_id', $studentUserId)
            ->with(['session', 'sessionClass.level', 'section'])
            ->orderByDesc('enrolled_on')
            ->orderByDesc('id')
            ->get();

        $current = $enrollments->firstWhere('status', EnrollmentStatus::Active);
        $upcoming = $enrollments
            ->filter(fn (StudentEnrollment $enrollment) => $enrollment->status === EnrollmentStatus::Planned)
            ->sortBy(fn (StudentEnrollment $enrollment) => $enrollment->session->starts_on)
            ->values();
        $history = $enrollments
            ->reject(fn (StudentEnrollment $enrollment) => $enrollment->is($current) || $enrollment->status === EnrollmentStatus::Planned)
            ->values();

        return [
            'current' => $current === null ? null : [
                ...self::summary($current),
                'subjects' => ClassSubject::query()
                    ->where('session_class_id', $current->session_class_id)
                    ->where('status', AcademicRecordStatus::Active)
                    ->with('subject')
                    ->get()
                    ->sortBy(fn (ClassSubject $classSubject) => $classSubject->subject->sort_order)
                    ->map(fn (ClassSubject $classSubject) => AcademicPresenter::subject($classSubject->subject))
                    ->values()
                    ->all(),
            ],
            'upcoming' => $upcoming->take(self::MAX_HISTORY)->map(fn (StudentEnrollment $enrollment) => self::summary($enrollment))->all(),
            'history' => $history->take(self::MAX_HISTORY)->map(fn (StudentEnrollment $enrollment) => self::summary($enrollment))->all(),
            'history_total' => $history->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(StudentEnrollment $enrollment): array
    {
        return [
            'enrollment_id' => $enrollment->id,
            'status' => $enrollment->status->value,
            'roll_number' => $enrollment->roll_number,
            'enrolled_on' => $enrollment->enrolled_on->toDateString(),
            'ended_at' => $enrollment->ended_at?->toIso8601String(),
            'session' => AcademicPresenter::sessionSummary($enrollment->session),
            'class' => ['level' => AcademicPresenter::level($enrollment->sessionClass->level)],
            'section' => ['id' => $enrollment->section->id, 'name' => $enrollment->section->name],
        ];
    }
}
