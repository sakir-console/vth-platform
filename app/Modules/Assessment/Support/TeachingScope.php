<?php

namespace App\Modules\Assessment\Support;

use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Academic\Support\InstructorClassScope;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Learning\Support\VersionConcepts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What the signed-in instructor may reach in Phase 5 (spec §4.3, D-212,
 * D-213, D-234), re-resolved on every request and used by Assessment and
 * Analytics alike:
 *
 * - assignment(): the path assignment among the caller's active assignments
 *   (InstructorClassScope: active membership, assignment, session, section
 *   and class subject), else 404; also 404 for an assignment an Institute
 *   Admin made for themselves (D-234);
 * - roster(): the section's active enrolments now, in the Phase 2 roster
 *   order; a child who moved out disappears at once;
 * - child(): the path enrolment must be an active enrolment of the
 *   assignment's section, else 404;
 * - assessment(): an assessment of the assignment's institute, section and
 *   class subject (team teachers share them), else 404.
 *
 * Staff responses name a child by the enrolment id only (D-213). Reads
 * take no locks.
 */
final class TeachingScope
{
    /** @var array<string, VersionConcepts> */
    private array $versions = [];

    public function assignment(CurrentInstitute $context, string $id): InstructorAssignment
    {
        $assignment = InstructorClassScope::activeAssignments($context)
            ->whereKey(strtolower($id))
            ->with(['section', 'sessionClass.level', 'classSubject.subject', 'session'])
            ->first();

        if ($assignment === null || self::selfAssigned($assignment, $context->membership)) {
            throw new NotFoundHttpException;
        }

        return $assignment;
    }

    /**
     * D-234: an assignment whose assigner is its instructor, while that user
     * holds the Institute Admin role at the institute, gives no Phase 5
     * access.
     */
    public static function selfAssigned(InstructorAssignment $assignment, InstituteMembership $membership): bool
    {
        if ($assignment->assigned_by_user_id !== $assignment->instructor_user_id) {
            return false;
        }

        $membership->loadMissing('roles');

        return $membership->roles->contains(fn ($role): bool => $role->key === RoleKey::InstituteAdmin->value);
    }

    /**
     * The section's active enrolments with their students, in roll order.
     *
     * @return Collection<int, StudentEnrollment>
     */
    public function roster(InstructorAssignment $assignment): Collection
    {
        return self::rosterQuery($assignment->class_section_id)->with('student')->get();
    }

    /**
     * @return Builder<StudentEnrollment>
     */
    public static function rosterQuery(string $sectionId): Builder
    {
        return StudentEnrollment::query()
            ->where('class_section_id', $sectionId)
            ->where('status', EnrollmentStatus::Active)
            ->orderByRaw('roll_number is null')
            ->orderByRaw('char_length(roll_number)')
            ->orderBy('roll_number')
            ->orderBy('id');
    }

    /**
     * The display names of the section's active children (the title guard's
     * input, D-224; a plain read).
     *
     * @return list<string>
     */
    public static function rosterNames(string $sectionId): array
    {
        return StudentEnrollment::query()
            ->join('users', 'users.id', '=', 'student_enrollments.student_user_id')
            ->where('student_enrollments.class_section_id', $sectionId)
            ->where('student_enrollments.status', EnrollmentStatus::Active)
            ->pluck('users.display_name')
            ->map(fn (mixed $name): string => (string) $name)
            ->all();
    }

    public function child(InstructorAssignment $assignment, string $enrollmentId): StudentEnrollment
    {
        return StudentEnrollment::query()
            ->whereKey(strtolower($enrollmentId))
            ->where('class_section_id', $assignment->class_section_id)
            ->where('status', EnrollmentStatus::Active)
            ->with('student')
            ->first() ?? throw new NotFoundHttpException;
    }

    public function assessment(InstructorAssignment $assignment, string $assessmentId): Assessment
    {
        return Assessment::query()
            ->whereKey(strtolower($assessmentId))
            ->where('institute_id', $assignment->institute_id)
            ->where('class_section_id', $assignment->class_section_id)
            ->where('class_subject_id', $assignment->class_subject_id)
            ->first() ?? throw new NotFoundHttpException;
    }

    /**
     * The class subject's curriculum, its current published version and
     * that version's concepts and catalogue (nulls when there is none).
     *
     * @return array{curriculum: Curriculum|null, version: CurriculumVersion|null, concepts: VersionConcepts|null}
     */
    public function curriculum(InstructorAssignment $assignment): array
    {
        $classSubject = $assignment->classSubject;
        $curriculum = Curriculum::query()
            ->where('academic_level_id', $classSubject->academic_level_id)
            ->where('subject_id', $classSubject->subject_id)
            ->first();
        $version = $curriculum === null ? null : AnchorMapper::current($curriculum->id);

        return ['curriculum' => $curriculum, 'version' => $version, 'concepts' => $version === null ? null : $this->concepts($version->id)];
    }

    /**
     * A curriculum version's concepts, loaded once per request.
     */
    public function concepts(string $versionId): VersionConcepts
    {
        return $this->versions[$versionId] ??= VersionConcepts::load($versionId);
    }

    /**
     * The StudentRef of an enrolment (§8.1): never a user id.
     *
     * @return array{enrollment_id: string, display_name: string, roll_number: string|null}
     */
    public static function studentRef(StudentEnrollment $enrollment): array
    {
        return [
            'enrollment_id' => $enrollment->id,
            'display_name' => (string) $enrollment->student?->display_name,
            'roll_number' => $enrollment->roll_number,
        ];
    }

    /**
     * The AssignmentRef of an assignment (§8.1).
     *
     * @return array<string, mixed>
     */
    public static function assignmentRef(InstructorAssignment $assignment): array
    {
        $assignment->loadMissing(['section', 'sessionClass.level', 'classSubject.subject']);

        return [
            'id' => $assignment->id,
            'class_subject_id' => $assignment->class_subject_id,
            'section' => ['id' => $assignment->section->id, 'name' => $assignment->section->name],
            'level' => AcademicPresenter::level($assignment->sessionClass->level),
            'subject' => AcademicPresenter::subject($assignment->classSubject->subject),
        ];
    }
}
