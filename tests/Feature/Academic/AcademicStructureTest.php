<?php

require_once __DIR__.'/../../Helpers/Academic.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\AcademicSession;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function createSessionVia($test, $institute, array $overrides = [])
{
    return $test->postJson(institutePath($institute, '/academic-sessions'), [
        'name' => '২০২৭', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', ...$overrides,
    ]);
}

it('creates a draft session with free-text name and explicit dates, refusing duplicates and invalid dates', function () {
    [$institute, $admin] = readyInstitute();
    actAs($this, $admin);

    createSessionVia($this, $institute, ['name' => '  শিক্ষাবর্ষ   ২০২৭ '])
        ->assertCreated()
        ->assertJsonPath('data.name', 'শিক্ষাবর্ষ ২০২৭')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.allowed_actions', ['update' => true, 'activate' => true, 'close' => true, 'add_class' => true])
        ->assertJsonPath('data.classes', []);

    createSessionVia($this, $institute, ['name' => 'শিক্ষাবর্ষ ২০২৭'])->assertUnprocessable()->assertJsonPath('code', 'academic_structure.duplicate');
    createSessionVia($this, $institute, ['name' => '২০২৮', 'ends_on' => '2027-01-01'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    createSessionVia($this, $institute, ['name' => '২০২৮', 'ends_on' => '2030-01-02'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    createSessionVia($this, $institute, ['name' => '২০২৮', 'status' => 'active'])->assertUnprocessable()->assertJsonValidationErrors('status');

    expect(AuditLog::query()->where('event', 'academic_session.created')->count())->toBe(1);
});

it('adds Class 3 with its compulsory subjects, sections and subject changes, pinned to versions', function () {
    [$institute, $admin] = readyInstitute();
    actAs($this, $admin);
    $sessionId = createSessionVia($this, $institute)->json('data.id');
    $levelId = academicLevelId();

    $class = $this->postJson(institutePath($institute, "/academic-sessions/{$sessionId}/classes"), ['academic_level_id' => $levelId])
        ->assertCreated()
        ->assertJsonPath('data.level.key', 'nctb_class_3')
        ->assertJsonPath('data.available_subjects', [])
        ->json('data');

    expect(collect($class['subjects'])->pluck('subject.key')->all())->toBe(['bangla', 'english', 'mathematics']);
    $this->postJson(institutePath($institute, "/academic-sessions/{$sessionId}/classes"), ['academic_level_id' => $levelId])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_structure.duplicate');

    $section = $this->postJson(institutePath($institute, "/session-classes/{$class['id']}/sections"), ['name' => ' ক '])
        ->assertCreated()->assertJsonPath('data.name', 'ক')->json('data');
    $this->postJson(institutePath($institute, "/session-classes/{$class['id']}/sections"), ['name' => 'ক'])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_structure.duplicate');

    $this->patchJson(institutePath($institute, "/class-sections/{$section['id']}"), ['name' => 'খ', 'version' => 5])
        ->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', 1);
    $this->patchJson(institutePath($institute, "/class-sections/{$section['id']}"), ['name' => 'খ', 'version' => 1])
        ->assertOk()->assertJsonPath('data.name', 'খ')->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.class.level.key', 'nctb_class_3');

    $bangla = collect($class['subjects'])->firstWhere('subject.key', 'bangla');
    $this->postJson(institutePath($institute, "/class-subjects/{$bangla['id']}/archive"), ['version' => 1])
        ->assertOk()->assertJsonPath('data.available_subjects.0.key', 'bangla');
    $this->postJson(institutePath($institute, "/session-classes/{$class['id']}/subjects"), ['subject_id' => subjectId('bangla')])
        ->assertCreated()->assertJsonPath('data.available_subjects', []);
});

it('refuses subjects the level does not offer and archiving records that live enrollments or assignments use', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    $subject = classSubjectFor($class, $admin, 'english');
    [, $teacherMembership] = instructorMember($institute);
    $now = now();
    DB::table('subjects')->insert(['id' => $scienceId = strtolower((string) Str::ulid()), 'key' => 'science', 'name' => 'বিজ্ঞান', 'name_en' => 'Science', 'sort_order' => 4, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
    enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin);
    assignmentFor($section, $subject, $teacherMembership, $admin);
    actAs($this, $admin);

    $this->postJson(institutePath($institute, "/session-classes/{$class->id}/subjects"), ['subject_id' => $scienceId])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_structure.subject_not_offered');
    $this->postJson(institutePath($institute, "/class-sections/{$section->id}/archive"), ['version' => 1])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_structure.in_use');
    $this->postJson(institutePath($institute, "/class-subjects/{$subject->id}/archive"), ['version' => 1])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_structure.in_use');
    $this->postJson(institutePath($institute, "/session-classes/{$class->id}/archive"), ['version' => 1])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_structure.in_use');

    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}"))
        ->assertOk()
        ->assertJsonPath('data.enrollments', ['planned' => 1, 'active' => 0])
        ->assertJsonPath('data.classes.0.sections.0.enrollments', ['planned' => 1, 'active' => 0])
        ->assertJsonPath('data.classes.0.sections.0.assignments', ['planned' => 1, 'active' => 0]);
});

it('activates a draft session, turning planned enrollments and assignments active with history', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    [, $teacherMembership] = instructorMember($institute);
    $enrollment = enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin, ['roll_number' => '007']);
    $assignment = assignmentFor($section, classSubjectFor($class, $admin), $teacherMembership, $admin);
    actAs($this, $admin);

    $this->postJson(institutePath($institute, "/academic-sessions/{$session->id}/activate"), ['version' => 1])
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.allowed_actions.activate', false)
        ->assertJsonPath('data.enrollments', ['planned' => 0, 'active' => 1]);

    expect($enrollment->refresh()->status)->toBe(EnrollmentStatus::Active)
        ->and($enrollment->activated_at)->not->toBeNull()
        ->and($assignment->refresh()->status)->toBe(InstructorAssignmentStatus::Active)
        ->and(DB::table('student_enrollment_events')->where('student_enrollment_id', $enrollment->id)->value('event'))->toBe('activated');

    $next = createSessionVia($this, $institute, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31'])->json('data.id');
    $this->postJson(institutePath($institute, "/academic-sessions/{$next}/activate"), ['version' => 1])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_session.active_exists')->assertJsonPath('active_session_id', $session->id);
    $this->postJson(institutePath($institute, "/academic-sessions/{$session->id}/activate"), ['version' => 2])
        ->assertStatus(409)->assertJsonPath('code', 'academic_session.invalid_transition');
});

it('refuses activation atomically with actionable conflicts and never ends another institute’s enrollment', function () {
    [$a, $adminA] = readyInstitute();
    [$b, $adminB] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $rafi = studentMemberOf($a, 'stestrafi');
    $nila = studentMemberOf($a, 'stestnila');
    memberOf($rafi, $b, RoleKey::Student);
    $elsewhere = enrollmentFor(sectionFor(sessionClassFor(academicSessionFor($b, $adminB, ['status' => AcademicSessionStatus::Active]), $adminB), $adminB), membershipOf($rafi, $b), $adminB, ['status' => EnrollmentStatus::Active]);

    $session = academicSessionFor($a, $adminA);
    $section = sectionFor(sessionClassFor($session, $adminA), $adminA);
    $plannedRafi = enrollmentFor($section, membershipOf($rafi, $a), $adminA);
    $plannedNila = enrollmentFor($section, membershipOf($nila, $a), $adminA);
    membershipOf($nila, $a)->forceFill(['status' => MembershipStatus::Suspended])->save();
    actAs($this, $adminA);

    $response = $this->postJson(institutePath($a, "/academic-sessions/{$session->id}/activate"), ['version' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'academic_session.activation_conflicts')
        ->assertJsonPath('conflict_count', 2);

    expect(collect($response->json('conflicts'))->pluck('code', 'id')->all())->toBe([
        $plannedRafi->id => 'enrollment.current_elsewhere',
        $plannedNila->id => 'enrollment.student_ineligible',
    ])->and($response->getContent())->not->toContain('মিরপুর')
        ->and($session->refresh()->status)->toBe(AcademicSessionStatus::Draft)
        ->and($plannedRafi->refresh()->status)->toBe(EnrollmentStatus::Planned)
        ->and($elsewhere->refresh()->status)->toBe(EnrollmentStatus::Active);
});

it('closes a session, completing and cancelling live records, and keeps it immutable', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    [, $teacherMembership] = instructorMember($institute);
    $enrollment = enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin, ['status' => EnrollmentStatus::Active]);
    $assignment = assignmentFor($section, classSubjectFor($class, $admin), $teacherMembership, $admin, ['status' => InstructorAssignmentStatus::Active]);
    actAs($this, $admin);

    $this->postJson(institutePath($institute, "/academic-sessions/{$session->id}/close"), ['version' => 1])->assertUnprocessable()->assertJsonValidationErrors('confirm');
    $this->postJson(institutePath($institute, "/academic-sessions/{$session->id}/close"), ['version' => 1, 'confirm' => true])
        ->assertOk()->assertJsonPath('data.status', 'closed')->assertJsonPath('data.allowed_actions', ['update' => false, 'activate' => false, 'close' => false, 'add_class' => false]);

    expect($enrollment->refresh()->status)->toBe(EnrollmentStatus::Completed)
        ->and($assignment->refresh()->status)->toBe(InstructorAssignmentStatus::Ended);

    $this->patchJson(institutePath($institute, "/academic-sessions/{$session->id}"), ['name' => 'নতুন', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'version' => 2])
        ->assertStatus(409)->assertJsonPath('code', 'academic_session.closed');
    $this->postJson(institutePath($institute, "/session-classes/{$class->id}/sections"), ['name' => 'খ'])
        ->assertStatus(409)->assertJsonPath('code', 'academic_session.closed');
    $this->postJson(institutePath($institute, "/academic-sessions/{$session->id}/close"), ['version' => 2, 'confirm' => true])
        ->assertStatus(409)->assertJsonPath('code', 'academic_session.invalid_transition');
});

it('keeps academic structure to Institute Admins of the institute, tokens with the ability and an enabled feature', function () {
    [$a, $adminA] = readyInstitute();
    [$b, $adminB] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $sessionB = academicSessionFor($b, $adminB);
    $classB = sessionClassFor($sessionB, $adminB);
    [$teacher] = instructorMember($a);
    $student = studentMemberOf($a, 'stestrafi');

    actAs($this, $adminA);
    $this->getJson(institutePath($a, "/academic-sessions/{$sessionB->id}"))->assertNotFound();
    $this->getJson(institutePath($a, "/session-classes/{$classB->id}"))->assertNotFound();
    $this->postJson(institutePath($a, "/session-classes/{$classB->id}/sections"), ['name' => 'ক'])->assertNotFound();
    $this->getJson(institutePath($b, "/academic-sessions/{$sessionB->id}"))->assertNotFound();
    $this->getJson(institutePath($a, '/academic-catalog'))->assertOk()->assertJsonPath('data.levels.0.subjects.2.key', 'mathematics');
    $this->getJson('/api/v1/admin/academic-catalog')->assertForbidden();

    foreach ([$teacher, $student] as $user) {
        actAs($this, $user);
        $this->getJson(institutePath($a, '/academic-sessions'))->assertForbidden();
        createSessionVia($this, $a)->assertForbidden();
    }

    actAs($this, globalAdmin());
    $this->getJson('/api/v1/admin/academic-catalog')->assertOk()->assertJsonPath('data.levels.0.key', 'nctb_class_3');
    $this->getJson(institutePath($a, '/academic-sessions'))->assertNotFound();

    $featureAdmin = globalAdmin('features@example.com');
    setFeature($a, FeatureKey::Academics, false, $featureAdmin);
    actAs($this, $adminA);
    $this->getJson(institutePath($a, '/academic-sessions'))->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled')->assertJsonPath('feature', 'academics');
    createSessionVia($this, $a)->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
    setFeature($a, FeatureKey::Academics, true, $featureAdmin);

    $token = issueTokenFor($this, '01811111111', ['institute:read']);
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(institutePath($a, '/academic-sessions'))->assertOk();
    $this->withToken($token)->postJson(institutePath($a, '/academic-sessions'), ['name' => '২০২৭', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'])->assertForbidden();

    expect(AcademicSession::query()->where('institute_id', $a->id)->count())->toBe(0)
        ->and(StudentEnrollment::query()->count())->toBe(0);
});
