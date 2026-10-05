<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Audit\AuditRecorder;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The audit rows of the Assessment module (spec §4.6, D-217): identifiers
 * and counts only, never names, titles, answers, letters, numbers, scores,
 * states or misconception ids per child. Writers insert their row inside
 * their transaction (a failed insert rolls the write back); the audited
 * reads (T12–T14) insert theirs after the response data is built and before
 * it is sent, and nothing catches a failure (fail-closed: 500, no data).
 */
final class AssessmentAudit
{
    public function __construct(private readonly AuditRecorder $recorder) {}

    /**
     * assessment.created | updated | published | closed | cancelled.
     *
     * @param  array<string, mixed>  $properties  the event's own properties (§4.6)
     */
    public function lifecycle(string $event, User $actor, Assessment $assessment, string $assignmentId, array $properties): void
    {
        $this->recorder->record('assessment.'.$event, $actor, 'assessment', $assessment->id, [
            'assessment_id' => $assessment->id,
            'assignment_id' => $assignmentId,
            'delivery' => $assessment->delivery->value,
            ...$properties,
        ], $assessment->institute_id);
    }

    /**
     * A read that lists roster children (T12, T13): every child the response
     * names, as enrolment ids in roll order.
     *
     * @param  list<string>  $enrollmentIds
     */
    public function rosterView(string $event, ?Authenticatable $actor, Assessment $assessment, string $assignmentId, array $enrollmentIds): void
    {
        $this->recorder->record($event, $actor, 'assessment', $assessment->id, [
            'assessment_id' => $assessment->id,
            'assignment_id' => $assignmentId,
            'student_count' => count($enrollmentIds),
            'enrollment_ids' => $enrollmentIds,
        ], $assessment->institute_id);
    }

    /**
     * A read of one child's sheet (T14).
     */
    public function childView(string $event, ?Authenticatable $actor, Assessment $assessment, string $assignmentId, StudentEnrollment $enrollment): void
    {
        $this->recorder->record($event, $actor, 'assessment', $assessment->id, [
            'assessment_id' => $assessment->id,
            'assignment_id' => $assignmentId,
            'enrollment_id' => $enrollment->id,
            'student_user_id' => $enrollment->student_user_id,
        ], $assessment->institute_id);
    }

    /**
     * assessment_paper_sheet.saved (T15), inside the writer's transaction.
     */
    public function sheetSaved(User $actor, Assessment $assessment, string $assignmentId, StudentEnrollment $enrollment, string $status, int $markCount, int $fromVersion, int $toVersion): void
    {
        $this->recorder->record('assessment_paper_sheet.saved', $actor, 'assessment', $assessment->id, [
            'assessment_id' => $assessment->id,
            'assignment_id' => $assignmentId,
            'enrollment_id' => $enrollment->id,
            'student_user_id' => $enrollment->student_user_id,
            'sheet_status' => $status,
            'mark_count' => $markCount,
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
        ], $assessment->institute_id);
    }
}
