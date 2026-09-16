<?php

/*
| Real lock contention for academic records against vth_platform_test, with
| committed data (CommittedTestData) so a second connection can hold row
| locks or commit competing changes first.
*/

require_once __DIR__.'/../../Helpers/Academic.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Access\RoleKey;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    config(['database.connections.race' => config('database.connections.'.config('database.default'))]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
});

afterEach(function () {
    $race = DB::connection('race');

    while ($race->transactionLevel() > 0) {
        $race->rollBack();
    }

    DB::purge('race');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
});

function academicRace(): ConnectionInterface
{
    $race = DB::connection('race');
    $race->beginTransaction();

    return $race;
}

/** An enrollment written by the competing connection. */
function raceEnrollment(ConnectionInterface $race, $section, $membership, $admin, string $status, ?string $roll = null): string
{
    $id = strtolower((string) Str::ulid());
    $race->table('student_enrollments')->insert([
        'id' => $id,
        'institute_id' => $section->institute_id,
        'academic_session_id' => $section->academic_session_id,
        'session_class_id' => $section->session_class_id,
        'class_section_id' => $section->id,
        'membership_id' => $membership->id,
        'student_user_id' => $membership->user_id,
        'roll_number' => $roll,
        'status' => $status,
        'enrolled_on' => now()->toDateString(),
        'activated_at' => $status === 'active' ? now() : null,
        'created_by_user_id' => $admin->id,
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('lets a planned enrollment wait beside a current enrollment at another institute', function () {
    [$a, $adminA] = readyInstitute();
    [$b, $adminB] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $rafi = studentMemberOf($a, 'stestrafi');
    memberOf($rafi, $b, RoleKey::Student);
    $draftSection = sectionFor(sessionClassFor(academicSessionFor($a, $adminA), $adminA), $adminA);
    $elsewhere = sectionFor(sessionClassFor(academicSessionFor($b, $adminB, ['status' => AcademicSessionStatus::Active]), $adminB), $adminB);

    $race = academicRace();
    raceEnrollment($race, $elsewhere, membershipOf($rafi, $b), $adminB, 'active');
    $race->commit();

    actAs($this, $adminA);
    $this->postJson(institutePath($a, '/enrollments'), ['membership_id' => membershipOf($rafi, $a)->id, 'class_section_id' => $draftSection->id])
        ->assertCreated()
        ->assertJsonPath('data.status', 'planned');

    expect(StudentEnrollment::query()->where('status', EnrollmentStatus::Active)->count())->toBe(1);
});

it('gives one roll number to one student when two writers compete for it', function () {
    [$institute, $admin] = readyInstitute();
    $section = sectionFor(sessionClassFor(academicSessionFor($institute, $admin), $admin), $admin);
    $rafi = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);
    $nila = membershipOf(studentMemberOf($institute, 'stestnila'), $institute);

    $race = academicRace();
    raceEnrollment($race, $section, $rafi, $admin, 'planned', '007');

    actAs($this, $admin);
    $this->postJson(institutePath($institute, '/enrollments'), ['membership_id' => $nila->id, 'class_section_id' => $section->id, 'roll_number' => '007'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    $race->rollBack();

    $this->postJson(institutePath($institute, '/enrollments'), ['membership_id' => $nila->id, 'class_section_id' => $section->id, 'roll_number' => '007'])
        ->assertCreated()
        ->assertJsonPath('data.roll_number', '007');
});

it('holds enrollment writes while a session is locked for activation', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin);
    $section = sectionFor(sessionClassFor($session, $admin), $admin);
    $rafi = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);

    $race = academicRace();
    $race->table('academic_sessions')->where('id', $session->id)->lockForUpdate()->first();

    actAs($this, $admin);
    $this->postJson(institutePath($institute, '/enrollments'), ['membership_id' => $rafi->id, 'class_section_id' => $section->id])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    $race->rollBack();
    expect(StudentEnrollment::query()->count())->toBe(0);
});

it('refuses a late enrollment and a second activation once another writer closed or activated a session', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin);
    $section = sectionFor(sessionClassFor($session, $admin), $admin);
    $rafi = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);
    $next = academicSessionFor($institute, $admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);

    $race = academicRace();
    $race->table('academic_sessions')->where('id', $session->id)->update(['status' => 'active', 'activated_at' => now(), 'version' => 2]);
    $race->commit();

    actAs($this, $admin);
    $this->postJson(institutePath($institute, "/academic-sessions/{$next->id}/activate"), ['version' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'academic_session.active_exists')
        ->assertJsonPath('active_session_id', $session->id);

    $closing = academicRace();
    $closing->table('academic_sessions')->where('id', $session->id)->update(['status' => 'closed', 'closed_at' => now(), 'version' => 3]);
    $closing->commit();

    $this->postJson(institutePath($institute, '/enrollments'), ['membership_id' => $rafi->id, 'class_section_id' => $section->id])
        ->assertStatus(409)
        ->assertJsonPath('code', 'academic_session.closed');
});

it('closes the roster for an instructor as soon as another writer ends the assignment', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    [$teacher, $membership] = instructorMember($institute);
    $assignment = assignmentFor($section, classSubjectFor($class, $admin), $membership, $admin, ['status' => InstructorAssignmentStatus::Active]);
    enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin, ['status' => EnrollmentStatus::Active]);

    actAs($this, $teacher);
    $this->getJson(institutePath($institute, "/my-classes/{$assignment->id}/students"))->assertOk()->assertJsonPath('meta.total', 1);

    $race = academicRace();
    $race->table('instructor_assignments')->where('id', $assignment->id)->update(['status' => 'ended', 'ended_at' => now(), 'version' => 2]);
    $race->commit();

    $this->getJson(institutePath($institute, "/my-classes/{$assignment->id}/students"))->assertNotFound();
    $this->getJson(institutePath($institute, '/my-classes'))->assertOk()->assertJsonPath('data.classes', []);
});
