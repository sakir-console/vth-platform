<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\LibraryScope;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Learning\Models\LearningRemediation;
use App\Modules\Learning\Models\LearningRun;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What the signed-in student may reach (D-158, spec §4.3), re-resolved on
 * every request and never from client input:
 *
 * - the student's own current (active) enrolment at the path institute,
 *   whose session and session class are active;
 * - the active class subjects of that enrolment's session class, by
 *   subject order;
 * - the lessons placed under the current published version of the class
 *   subject's curriculum (LibraryScope::lesson);
 * - their own runs and walks at the path institute in the current session
 *   class.
 *
 * Anything else answers 404. Reads take no locks.
 */
final class LearnerScope
{
    public function __construct(private readonly LibraryScope $library) {}

    /**
     * The student's current enrolment at the institute, or null.
     */
    public function currentEnrollment(string $studentId, string $instituteId): ?StudentEnrollment
    {
        $enrollment = StudentEnrollment::query()
            ->where('current_student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->with(['session', 'sessionClass.level', 'section'])
            ->first();

        return $enrollment !== null && self::isUsable($enrollment) ? $enrollment : null;
    }

    /**
     * An enrolment counts only while its session and session class are active.
     */
    public static function isUsable(StudentEnrollment $enrollment): bool
    {
        $enrollment->loadMissing(['session', 'sessionClass']);

        return $enrollment->session?->status === AcademicSessionStatus::Active
            && $enrollment->sessionClass?->status === AcademicRecordStatus::Active;
    }

    /**
     * The active class subjects of the enrolment's session class, by subject
     * order.
     *
     * @return Collection<int, ClassSubject>
     */
    public function classSubjects(StudentEnrollment $enrollment): Collection
    {
        return ClassSubject::query()
            ->where('session_class_id', $enrollment->session_class_id)
            ->where('status', AcademicRecordStatus::Active)
            ->with(['subject', 'sessionClass.level', 'sessionClass.session'])
            ->get()
            ->sortBy(fn (ClassSubject $classSubject): array => [$classSubject->subject->sort_order, $classSubject->id])
            ->values();
    }

    public function classSubject(?StudentEnrollment $enrollment, string $classSubjectId): ClassSubject
    {
        if ($enrollment === null) {
            throw new NotFoundHttpException;
        }

        return ClassSubject::query()
            ->whereKey(strtolower($classSubjectId))
            ->where('session_class_id', $enrollment->session_class_id)
            ->where('status', AcademicRecordStatus::Active)
            ->with(['subject', 'sessionClass.level', 'sessionClass.session'])
            ->first() ?? throw new NotFoundHttpException;
    }

    /**
     * The placed published version of a lesson of the class subject (404
     * otherwise).
     *
     * @return array{current: CurriculumVersion, version: ContentVersion, topic: object{topic_id: string, exercise_id: string|null}|null}
     */
    public function placedLesson(ClassSubject $classSubject, string $contentId): array
    {
        return $this->library->lesson($classSubject, $contentId);
    }

    public function curriculum(ClassSubject $classSubject): ?Curriculum
    {
        return $this->library->curriculum($classSubject);
    }

    public function currentVersion(?Curriculum $curriculum): ?CurriculumVersion
    {
        return $this->library->currentVersion($curriculum);
    }

    /**
     * One of the student's runs at the institute in the current session class.
     */
    public function run(string $studentId, string $instituteId, ?StudentEnrollment $enrollment, string $runId): LearningRun
    {
        if ($enrollment === null) {
            throw new NotFoundHttpException;
        }

        return LearningRun::query()
            ->whereKey(strtolower($runId))
            ->where('student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->where('session_class_id', $enrollment->session_class_id)
            ->first() ?? throw new NotFoundHttpException;
    }

    /**
     * One of the student's walks at the institute in the current session class.
     */
    public function remediation(string $studentId, string $instituteId, ?StudentEnrollment $enrollment, string $remediationId): LearningRemediation
    {
        if ($enrollment === null) {
            throw new NotFoundHttpException;
        }

        return LearningRemediation::query()
            ->whereKey(strtolower($remediationId))
            ->where('student_user_id', $studentId)
            ->where('institute_id', $instituteId)
            ->where('session_class_id', $enrollment->session_class_id)
            ->first() ?? throw new NotFoundHttpException;
    }
}
