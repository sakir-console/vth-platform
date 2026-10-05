<?php

require_once __DIR__.'/../../Helpers/Academic.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

/** An extra catalog level offering science only, to test level and subject mismatches. */
function classFourWithScience(): string
{
    $now = now();
    $scienceId = strtolower((string) Str::ulid());
    $levelId = strtolower((string) Str::ulid());
    DB::table('subjects')->insert(['id' => $scienceId, 'key' => 'science', 'name' => 'বিজ্ঞান', 'name_en' => 'Science', 'sort_order' => 4, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('academic_levels')->insert(['id' => $levelId, 'key' => 'nctb_class_4', 'board' => 'nctb', 'level_number' => 4, 'name' => 'চতুর্থ শ্রেণি', 'name_en' => 'Class 4', 'sort_order' => 4, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('academic_level_subjects')->insert(['id' => strtolower((string) Str::ulid()), 'academic_level_id' => $levelId, 'subject_id' => $scienceId, 'is_compulsory' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);

    return $levelId;
}

it('inserts NCTB Class 3 with Bangla, English and Mathematics as compulsory subjects', function () {
    $levels = DB::table('academic_levels')->get();
    $mapping = DB::table('academic_level_subjects as ls')
        ->join('subjects as s', 's.id', '=', 'ls.subject_id')
        ->orderBy('ls.sort_order')
        ->get(['s.key', 'ls.is_compulsory']);

    expect($levels->pluck('key')->all())->toBe(['nctb_class_3'])
        ->and($levels->first()->level_number)->toBe(3)
        ->and($mapping->pluck('key')->all())->toBe(['bangla', 'english', 'mathematics'])
        ->and($mapping->every(fn ($row) => (bool) $row->is_compulsory))->toBeTrue();
});

it('declares the parent keys the composite foreign keys rely on', function () {
    $unique = collect(DB::select(
        "select distinct index_name as name from information_schema.statistics where table_schema = database() and non_unique = 0 and index_name like '%scope_unique' and table_name in ('academic_sessions', 'session_classes', 'class_sections', 'class_subjects', 'institute_memberships')",
    ))->pluck('name')->sort()->values()->all();

    expect($unique)->toBe([
        'academic_sessions_scope_unique', 'class_sections_scope_unique', 'class_subjects_learning_scope_unique', 'class_subjects_scope_unique',
        'institute_memberships_scope_unique', 'session_classes_level_scope_unique', 'session_classes_scope_unique',
    ]);
});

it('adds the Phase 5 section and assessment scope keys to enrolments and assignments (M01, M02)', function () {
    $columns = fn (string $table, string $index) => collect(DB::select(
        'select column_name as c from information_schema.statistics where table_schema = database() and table_name = ? and index_name = ? and non_unique = 0 order by seq_in_index',
        [$table, $index],
    ))->pluck('c')->all();

    expect($columns('student_enrollments', 'student_enrollments_section_scope_unique'))->toBe(['id', 'student_user_id', 'institute_id', 'class_section_id'])
        ->and($columns('instructor_assignments', 'instructor_assignments_assessment_scope_unique'))->toBe(['id', 'class_section_id', 'class_subject_id', 'membership_id', 'instructor_user_id']);
});

it('rejects records whose parents belong to another institute', function () {
    [$a, $adminA] = readyInstitute();
    [$b, $adminB] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $sessionA = academicSessionFor($a, $adminA);
    $classB = sessionClassFor(academicSessionFor($b, $adminB), $adminB);

    expect(fn () => sessionClassFor($sessionA, $adminA, ['institute_id' => $b->id]))->toThrow(QueryException::class)
        ->and(fn () => sectionFor($classB, $adminB, 'ক', ['institute_id' => $a->id]))->toThrow(QueryException::class);

    $sectionA = sectionFor(sessionClassFor($sessionA, $adminA), $adminA);
    $studentB = studentMemberOf($b, 'stestkidb');

    expect(fn () => enrollmentFor($sectionA, membershipOf($studentB, $b), $adminA))->toThrow(QueryException::class);
});

it('rejects cross-class and cross-session mismatches inside one institute', function () {
    [$institute, $admin] = readyInstitute();
    $class2027 = sessionClassFor(academicSessionFor($institute, $admin), $admin);
    $class2028 = sessionClassFor(academicSessionFor($institute, $admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $admin);
    $section2027 = sectionFor($class2027, $admin);
    $bangla2028 = classSubjectFor($class2028, $admin);
    [, $teacherMembership] = instructorMember($institute);

    // A section claiming the class of another session.
    expect(fn () => sectionFor($class2027, $admin, 'খ', ['academic_session_id' => $class2028->academic_session_id]))->toThrow(QueryException::class);

    // An assignment whose section and class subject belong to different session classes.
    expect(fn () => assignmentFor($section2027, $bangla2028, $teacherMembership, $admin))->toThrow(QueryException::class);

    // A class subject whose level is not the class's level, or a subject the level does not offer.
    $classFour = classFourWithScience();
    expect(fn () => classSubjectFor($class2027, $admin, 'science', ['academic_level_id' => $classFour]))->toThrow(QueryException::class)
        ->and(fn () => classSubjectFor($class2027, $admin, 'science'))->toThrow(QueryException::class);
});

it('ties an enrollment membership to its student and an assignment membership to its instructor', function () {
    [$institute, $admin] = readyInstitute();
    $class = sessionClassFor(academicSessionFor($institute, $admin), $admin);
    $section = sectionFor($class, $admin);
    $subject = classSubjectFor($class, $admin);
    $rafi = studentMemberOf($institute, 'stestrafi');
    $nila = studentMemberOf($institute, 'stestnila');
    [$teacher, $teacherMembership] = instructorMember($institute);

    expect(fn () => enrollmentFor($section, membershipOf($rafi, $institute), $admin, ['student_user_id' => $nila->id]))->toThrow(QueryException::class)
        ->and(fn () => assignmentFor($section, $subject, $teacherMembership, $admin, ['instructor_user_id' => $rafi->id]))->toThrow(QueryException::class);

    expect(enrollmentFor($section, membershipOf($rafi, $institute), $admin)->student_user_id)->toBe($rafi->id)
        ->and(assignmentFor($section, $subject, $teacherMembership, $admin)->instructor_user_id)->toBe($teacher->id);
});

it('allows one current enrollment across VTH while a planned enrollment waits in another session', function () {
    [$a, $adminA] = readyInstitute();
    [$b, $adminB] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $rafi = studentMemberOf($a, 'stestrafi');
    memberOf($rafi, $b, RoleKey::Student);

    $current = sectionFor(sessionClassFor(academicSessionFor($a, $adminA, ['status' => AcademicSessionStatus::Active]), $adminA), $adminA);
    $next = sectionFor(sessionClassFor(academicSessionFor($a, $adminA, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $adminA), $adminA);
    $elsewhere = sectionFor(sessionClassFor(academicSessionFor($b, $adminB, ['status' => AcademicSessionStatus::Active]), $adminB), $adminB);

    enrollmentFor($current, membershipOf($rafi, $a), $adminA, ['status' => EnrollmentStatus::Active]);
    enrollmentFor($next, membershipOf($rafi, $a), $adminA);
    enrollmentFor($elsewhere, membershipOf($rafi, $b), $adminB);

    // A second current enrollment elsewhere, or a second live one in the same session, is refused.
    expect(fn () => enrollmentFor(sectionFor($elsewhere->sessionClass, $adminB, 'খ'), membershipOf($rafi, $b), $adminB, ['status' => EnrollmentStatus::Active]))
        ->toThrow(QueryException::class)
        ->and(fn () => enrollmentFor(sectionFor($next->sessionClass, $adminA, 'খ'), membershipOf($rafi, $a), $adminA))
        ->toThrow(QueryException::class);
});

it('reserves roll numbers among live enrollments of a section, keeps leading zeros and frees them when ended', function () {
    [$institute, $admin] = readyInstitute();
    $section = sectionFor(sessionClassFor(academicSessionFor($institute, $admin), $admin), $admin);
    $rafi = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);
    $nila = membershipOf(studentMemberOf($institute, 'stestnila'), $institute);
    $mitu = membershipOf(studentMemberOf($institute, 'stestmitu'), $institute);

    $planned = enrollmentFor($section, $rafi, $admin, ['roll_number' => '007']);
    enrollmentFor($section, $nila, $admin, ['roll_number' => '7']);

    expect(fn () => enrollmentFor($section, $mitu, $admin, ['roll_number' => '007']))->toThrow(QueryException::class);

    $planned->forceFill(['status' => EnrollmentStatus::Cancelled, 'ended_at' => now()])->save();

    expect(enrollmentFor($section, $mitu, $admin, ['roll_number' => '007'])->roll_number)->toBe('007');
});

it('checks statuses, endings, roll formats and one active session per institute', function () {
    [$institute, $admin] = readyInstitute();
    $section = sectionFor(sessionClassFor(academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]), $admin), $admin);
    $rafi = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);

    expect(fn () => enrollmentFor($section, $rafi, $admin, ['status' => EnrollmentStatus::Active, 'ended_at' => now()]))->toThrow(QueryException::class)
        ->and(fn () => enrollmentFor($section, $rafi, $admin, ['roll_number' => 'a1']))->toThrow(QueryException::class)
        ->and(fn () => enrollmentFor($section, $rafi, $admin, ['status' => EnrollmentStatus::Withdrawn, 'ended_at' => null]))->toThrow(QueryException::class)
        ->and(fn () => academicSessionFor($institute, $admin, ['name' => '২০২৮', 'status' => AcademicSessionStatus::Active]))->toThrow(QueryException::class)
        ->and(fn () => academicSessionFor($institute, $admin, ['name' => '২০২৯', 'starts_on' => '2029-12-31', 'ends_on' => '2029-01-01']))->toThrow(QueryException::class);
});

it('allows one live assignment per instructor, section and subject, keeping ended history', function () {
    [$institute, $admin] = readyInstitute();
    $class = sessionClassFor(academicSessionFor($institute, $admin), $admin);
    $section = sectionFor($class, $admin);
    $subject = classSubjectFor($class, $admin);
    [, $membership] = instructorMember($institute);

    $first = assignmentFor($section, $subject, $membership, $admin);
    expect(fn () => assignmentFor($section, $subject, $membership, $admin))->toThrow(QueryException::class);

    $first->forceFill(['status' => InstructorAssignmentStatus::Cancelled, 'ended_at' => now()])->save();
    assignmentFor($section, $subject, $membership, $admin);

    expect(DB::table('instructor_assignments')->count())->toBe(2);
});

it('accepts the academics feature setting and still refuses unknown features', function () {
    [$institute] = readyInstitute();
    $global = globalAdmin();

    expect(setFeature($institute, FeatureKey::Academics, false, $global)->enabled)->toBeFalse();
    expect(fn () => DB::table('institute_feature_states')->where('institute_id', $institute->id)->update(['feature_key' => 'reading']))
        ->toThrow(QueryException::class);
    expect(InstituteMembership::query()->count())->toBeGreaterThan(0);
});
