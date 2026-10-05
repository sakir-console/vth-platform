<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What an Institute Admin's aggregates read (spec §4.3, D-212, D-214): the
 * institute's **active** session only (none → no classes), its active
 * session classes and active class subjects, and the active enrolments that
 * make up each group. Counts only: the overview and the oversight never
 * name or identify a child. Each reader is one plain query, whatever the
 * number of classes.
 */
final class InstituteScope
{
    public function session(string $instituteId): ?AcademicSession
    {
        return AcademicSession::query()
            ->where('institute_id', $instituteId)
            ->where('status', AcademicSessionStatus::Active)
            ->first();
    }

    /**
     * The session's active classes with their levels, in level order.
     *
     * @return Collection<int, SessionClass>
     */
    public function classes(AcademicSession $session): Collection
    {
        return SessionClass::query()
            ->where('academic_session_id', $session->id)
            ->where('status', AcademicRecordStatus::Active)
            ->with('level')
            ->get()
            ->sortBy(fn (SessionClass $class): array => [(int) $class->level->level_number, $class->id])
            ->values();
    }

    /**
     * The session's active class subjects with their subjects.
     *
     * @return Collection<int, ClassSubject>
     */
    public function classSubjects(AcademicSession $session): Collection
    {
        return ClassSubject::query()
            ->where('academic_session_id', $session->id)
            ->where('status', AcademicRecordStatus::Active)
            ->with('subject')
            ->orderBy('id')
            ->get();
    }

    /**
     * The children of each active enrolment group: by session class (O1) or
     * by section (O2).
     *
     * @return array<string, list<string>> group id => student user ids
     */
    public function enrolled(string $sessionId, string $groupBy = 'session_class_id'): array
    {
        $groups = [];

        foreach (DB::table('student_enrollments')
            ->where('academic_session_id', $sessionId)
            ->where('status', EnrollmentStatus::Active->value)
            ->get([$groupBy, 'student_user_id']) as $row) {
            $groups[(string) $row->{$groupBy}][] = (string) $row->student_user_id;
        }

        return $groups;
    }

    /**
     * The current published curriculum version of each class subject, or
     * null (two queries).
     *
     * @param  iterable<ClassSubject>  $classSubjects
     * @return array<string, CurriculumVersion|null> class subject id => version
     */
    public function currentVersions(iterable $classSubjects): array
    {
        $classSubjects = collect($classSubjects);

        if ($classSubjects->isEmpty()) {
            return [];
        }

        $curricula = Curriculum::query()
            ->whereIn('academic_level_id', $classSubjects->pluck('academic_level_id')->unique()->values()->all())
            ->whereIn('subject_id', $classSubjects->pluck('subject_id')->unique()->values()->all())
            ->get(['id', 'academic_level_id', 'subject_id']);
        $versions = $curricula->isEmpty() ? collect() : CurriculumVersion::query()
            ->whereIn('curriculum_id', $curricula->pluck('id')->all())
            ->where('status', CurriculumVersionStatus::Published)
            ->get()
            ->keyBy('curriculum_id');
        $current = [];

        foreach ($classSubjects as $classSubject) {
            $curriculum = $curricula->first(fn (Curriculum $candidate): bool => $candidate->academic_level_id === $classSubject->academic_level_id
                && $candidate->subject_id === $classSubject->subject_id);
            $current[$classSubject->id] = $curriculum === null ? null : $versions->get($curriculum->id);
        }

        return $current;
    }
}
