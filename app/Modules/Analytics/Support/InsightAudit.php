<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Support\Audit\AuditRecorder;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The audit rows of the teacher's class insights (spec §4.6, D-217):
 * identifiers and counts only, never names, states, titles or
 * misconception ids per child. They are written after the response data is
 * built and before it is sent, and nothing catches a failure (fail-closed:
 * the request answers 500 and no data leaves the server).
 */
final class InsightAudit
{
    public function __construct(private readonly AuditRecorder $recorder) {}

    /**
     * class_insights.viewed (T1): every roster child the response names, as
     * enrolment ids in roll order.
     *
     * @param  list<string>  $enrollmentIds
     */
    public function classViewed(?Authenticatable $actor, InstructorAssignment $assignment, array $enrollmentIds, int $misconceptionCount): void
    {
        $this->recorder->record('class_insights.viewed', $actor, 'instructor_assignment', $assignment->id, [
            'assignment_id' => $assignment->id,
            'class_section_id' => $assignment->class_section_id,
            'class_subject_id' => $assignment->class_subject_id,
            'student_count' => count($enrollmentIds),
            'misconception_count' => $misconceptionCount,
            'enrollment_ids' => $enrollmentIds,
        ], $assignment->institute_id);
    }

    /**
     * class_insights.student_viewed (T2): the subject is the child's account.
     */
    public function studentViewed(?Authenticatable $actor, InstructorAssignment $assignment, StudentEnrollment $enrollment): void
    {
        $this->recorder->record('class_insights.student_viewed', $actor, 'user', $enrollment->student_user_id, [
            'assignment_id' => $assignment->id,
            'class_subject_id' => $assignment->class_subject_id,
            'enrollment_id' => $enrollment->id,
            'student_user_id' => $enrollment->student_user_id,
        ], $assignment->institute_id);
    }
}
