<?php

namespace App\Modules\Academic\Support;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Institute\Access\CurrentInstitute;
use Illuminate\Database\Eloquent\Builder;

/**
 * The classes the signed-in instructor currently teaches: the active
 * assignments of the caller's own membership, in an active session, with an
 * active section and class subject. The roster (My classes) and the lesson
 * library for an assignment both resolve assignments here, so the two can
 * never drift apart (D-118). Anything outside this scope answers 404.
 */
final class InstructorClassScope
{
    /**
     * Active assignments of this membership in the institute's active session.
     *
     * @return Builder<InstructorAssignment>
     */
    public static function activeAssignments(CurrentInstitute $context): Builder
    {
        return InstructorAssignment::query()
            ->where('institute_id', $context->institute->id)
            ->where('membership_id', $context->membership->id)
            ->where('status', InstructorAssignmentStatus::Active)
            ->whereHas('session', fn (Builder $session) => $session->where('status', AcademicSessionStatus::Active))
            ->whereHas('section', fn (Builder $section) => $section->where('status', AcademicRecordStatus::Active))
            ->whereHas('classSubject', fn (Builder $subject) => $subject->where('status', AcademicRecordStatus::Active));
    }
}
