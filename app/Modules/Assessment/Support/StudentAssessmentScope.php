<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Assessment\Models\Assessment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The class checks a child may reach (spec §4.3, D-208, D-212): in-app
 * assessments of the section of the child's **current** enrolment at the
 * path institute, of an active class subject of its session class, that are
 * published or closed. Drafts, cancelled and paper checks, and every check
 * of a section the child moved away from, answer 404. The child's own
 * attempt is found by (assessment_id, student_user_id).
 *
 * lockedAssessment() is the writers' read (S3–S5): a plain read in scope
 * (404 when missing, never a locking read that can miss), then the row
 * locked shared by primary key and the same conditions re-checked on the
 * latest committed row. It runs right after W0, before any replay, so a
 * child whose current enrolment moved gets 404 and nothing is written.
 */
final class StudentAssessmentScope
{
    /**
     * @return Builder<Assessment>
     */
    public function query(StudentEnrollment $current): Builder
    {
        return Assessment::query()
            ->where('institute_id', $current->institute_id)
            ->where('class_section_id', $current->class_section_id)
            ->where('delivery', 'in_app')
            ->whereIn('status', ['published', 'closed'])
            ->whereIn('class_subject_id', DB::table('class_subjects')
                ->select('id')
                ->where('session_class_id', $current->session_class_id)
                ->where('status', AcademicRecordStatus::Active->value));
    }

    public function find(?StudentEnrollment $current, string $assessmentId): Assessment
    {
        if ($current === null) {
            throw new NotFoundHttpException;
        }

        return $this->query($current)->whereKey(strtolower($assessmentId))->first() ?? throw new NotFoundHttpException;
    }

    public function lockedAssessment(StudentEnrollment $current, string $assessmentId): Assessment
    {
        $found = $this->find($current, $assessmentId);
        $locked = Assessment::query()->whereKey($found->id)->sharedLock()->first();

        if ($locked === null
            || $locked->institute_id !== $current->institute_id
            || $locked->class_section_id !== $current->class_section_id
            || $locked->delivery->value !== 'in_app'
            || ! in_array($locked->status->value, ['published', 'closed'], true)) {
            throw new NotFoundHttpException;
        }

        return $locked;
    }
}
