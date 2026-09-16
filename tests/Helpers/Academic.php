<?php

require_once __DIR__.'/Instructor.php';
require_once __DIR__.'/Guardian.php';
require_once __DIR__.'/Features.php';

use App\Modules\Academic\Enums\AcademicRecordStatus;
use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\ClassSection;
use App\Modules\Academic\Models\ClassSubject;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Academic\Models\SessionClass;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Support\Facades\DB;

if (! function_exists('academicLevelId')) {
    function academicLevelId(string $key = 'nctb_class_3'): string
    {
        return (string) DB::table('academic_levels')->where('key', $key)->value('id');
    }

    function subjectId(string $key): string
    {
        return (string) DB::table('subjects')->where('key', $key)->value('id');
    }

    function membershipOf(User $user, Institute $institute): InstituteMembership
    {
        return InstituteMembership::query()->where('user_id', $user->id)->where('institute_id', $institute->id)->firstOrFail();
    }

    function academicSessionFor(Institute $institute, User $by, array $state = []): AcademicSession
    {
        $status = $state['status'] ?? AcademicSessionStatus::Draft;
        $session = new AcademicSession;
        $session->forceFill([
            'institute_id' => $institute->id,
            'name' => '২০২৭',
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-12-31',
            'status' => $status,
            'activated_at' => $status === AcademicSessionStatus::Draft ? null : now(),
            'closed_at' => $status === AcademicSessionStatus::Closed ? now() : null,
            'created_by_user_id' => $by->id,
            ...$state,
        ])->save();

        return $session;
    }

    function sessionClassFor(AcademicSession $session, User $by, array $state = []): SessionClass
    {
        $class = new SessionClass;
        $class->forceFill([
            'institute_id' => $session->institute_id,
            'academic_session_id' => $session->id,
            'academic_level_id' => academicLevelId(),
            'status' => AcademicRecordStatus::Active,
            'created_by_user_id' => $by->id,
            ...$state,
        ])->save();

        return $class;
    }

    function sectionFor(SessionClass $class, User $by, string $name = 'ক', array $state = []): ClassSection
    {
        $section = new ClassSection;
        $section->forceFill([
            'institute_id' => $class->institute_id,
            'academic_session_id' => $class->academic_session_id,
            'session_class_id' => $class->id,
            'name' => $name,
            'status' => AcademicRecordStatus::Active,
            'created_by_user_id' => $by->id,
            ...$state,
        ])->save();

        return $section;
    }

    function classSubjectFor(SessionClass $class, User $by, string $subject = 'bangla', array $state = []): ClassSubject
    {
        $classSubject = new ClassSubject;
        $classSubject->forceFill([
            'institute_id' => $class->institute_id,
            'academic_session_id' => $class->academic_session_id,
            'session_class_id' => $class->id,
            'academic_level_id' => $class->academic_level_id,
            'subject_id' => subjectId($subject),
            'status' => AcademicRecordStatus::Active,
            'created_by_user_id' => $by->id,
            ...$state,
        ])->save();

        return $classSubject;
    }

    function enrollmentFor(ClassSection $section, InstituteMembership $membership, User $by, array $state = []): StudentEnrollment
    {
        $status = $state['status'] ?? EnrollmentStatus::Planned;
        $enrollment = new StudentEnrollment;
        $enrollment->forceFill([
            'institute_id' => $section->institute_id,
            'academic_session_id' => $section->academic_session_id,
            'session_class_id' => $section->session_class_id,
            'class_section_id' => $section->id,
            'membership_id' => $membership->id,
            'student_user_id' => $membership->user_id,
            'status' => $status,
            'enrolled_on' => now()->toDateString(),
            'activated_at' => $status === EnrollmentStatus::Active ? now() : null,
            'ended_at' => $status->isLive() ? null : now(),
            'created_by_user_id' => $by->id,
            ...$state,
        ])->save();

        return $enrollment;
    }

    function assignmentFor(ClassSection $section, ClassSubject $subject, InstituteMembership $membership, User $by, array $state = []): InstructorAssignment
    {
        $status = $state['status'] ?? InstructorAssignmentStatus::Planned;
        $assignment = new InstructorAssignment;
        $assignment->forceFill([
            'institute_id' => $section->institute_id,
            'academic_session_id' => $section->academic_session_id,
            'session_class_id' => $section->session_class_id,
            'class_section_id' => $section->id,
            'class_subject_id' => $subject->id,
            'membership_id' => $membership->id,
            'instructor_user_id' => $membership->user_id,
            'status' => $status,
            'assigned_by_user_id' => $by->id,
            'activated_at' => $status === InstructorAssignmentStatus::Active ? now() : null,
            'ended_at' => $status->isLive() ? null : now(),
            ...$state,
        ])->save();

        return $assignment;
    }
}
