<?php

namespace App\Modules\Academic\Support;

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Live (planned or active) enrollments and assignments that keep a class,
 * section or class subject from being archived, and grouped counts for pages.
 */
final class AcademicUsage
{
    public static function isInUse(string $column, string $id): bool
    {
        $enrollments = in_array($column, ['session_class_id', 'class_section_id'], true)
            && StudentEnrollment::query()->where($column, $id)->whereIn('status', EnrollmentStatus::liveValues())->exists();

        return $enrollments
            || InstructorAssignment::query()->where($column, $id)->whereIn('status', InstructorAssignmentStatus::liveValues())->exists();
    }

    /**
     * Live enrollments per section of a session: [section id => [status => total]].
     *
     * @return array<string, array<string, int>>
     */
    public static function enrollmentCounts(string $sessionId): array
    {
        return self::grouped(
            StudentEnrollment::query()->where('academic_session_id', $sessionId)->whereIn('status', EnrollmentStatus::liveValues()),
            'class_section_id',
        );
    }

    /**
     * Live assignments per section or class subject of a session.
     *
     * @return array<string, array<string, int>>
     */
    public static function assignmentCounts(string $sessionId, string $column): array
    {
        return self::grouped(
            InstructorAssignment::query()->where('academic_session_id', $sessionId)->whereIn('status', InstructorAssignmentStatus::liveValues()),
            $column,
        );
    }

    /**
     * @param  array<string, array<string, int>>  $counts
     * @return array{planned: int, active: int}
     */
    public static function countFor(array $counts, string $id): array
    {
        return ['planned' => $counts[$id]['planned'] ?? 0, 'active' => $counts[$id]['active'] ?? 0];
    }

    /**
     * @param  Builder<Model>  $query
     * @return array<string, array<string, int>>
     */
    private static function grouped($query, string $column): array
    {
        $counts = [];

        foreach ($query->selectRaw("{$column} as grouping_id, status, count(*) as total")->groupBy($column, 'status')->toBase()->get() as $row) {
            $counts[(string) $row->grouping_id][(string) $row->status] = (int) $row->total;
        }

        return $counts;
    }
}
