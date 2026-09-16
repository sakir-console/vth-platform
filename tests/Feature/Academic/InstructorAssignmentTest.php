<?php

require_once __DIR__.'/../../Helpers/Academic.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Enums\InstructorAssignmentStatus;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Enums\MembershipStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function assignVia($test, $institute, $membership, $section, $subject)
{
    return $test->postJson(institutePath($institute, '/instructor-assignments'), [
        'membership_id' => $membership->id, 'class_section_id' => $section->id, 'class_subject_id' => $subject->id,
    ]);
}

it('assigns an active instructor to one subject of one section, refusing duplicates and mismatches', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    $bangla = classSubjectFor($class, $admin);
    $otherClass = sessionClassFor(academicSessionFor($institute, $admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $admin);
    [, $teacher] = instructorMember($institute);
    actAs($this, $admin);

    assignVia($this, $institute, $teacher, $section, $bangla)
        ->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.subject.key', 'bangla')
        ->assertJsonPath('data.section.name', 'ক')
        ->assertJsonPath('data.allowed_actions', ['end' => true, 'cancel' => false]);

    assignVia($this, $institute, $teacher, $section, $bangla)->assertUnprocessable()->assertJsonPath('code', 'instructor_assignment.duplicate');
    assignVia($this, $institute, $teacher, $section, classSubjectFor($otherClass, $admin))->assertUnprocessable()->assertJsonPath('code', 'academic_structure.mismatch');

    $suspended = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);
    assignVia($this, $institute, $suspended, $section, $bangla)->assertUnprocessable()->assertJsonPath('code', 'instructor_assignment.instructor_ineligible');
    $teacher->forceFill(['status' => MembershipStatus::Suspended])->save();
    assignVia($this, $institute, $teacher, $section, classSubjectFor($class, $admin, 'english'))
        ->assertUnprocessable()->assertJsonPath('code', 'instructor_assignment.instructor_ineligible');
});

it('grants no roster before activation and opens it once the session is active', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    $subject = classSubjectFor($class, $admin);
    [$teacher, $membership] = instructorMember($institute);
    $assignment = assignmentFor($section, $subject, $membership, $admin);
    $enrollment = enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin, ['roll_number' => '007']);

    actAs($this, $teacher);
    $this->getJson(institutePath($institute, '/my-classes'))->assertOk()->assertJsonPath('data.classes', [])->assertJsonPath('data.session', null);
    $this->getJson(institutePath($institute, "/my-classes/{$assignment->id}/students"))->assertNotFound();

    actAs($this, $admin);
    $this->postJson(institutePath($institute, "/academic-sessions/{$session->id}/activate"), ['version' => 1])->assertOk();

    actAs($this, $teacher);
    $this->getJson(institutePath($institute, '/my-classes'))
        ->assertOk()
        ->assertJsonPath('data.session.status', 'active')
        ->assertJsonPath('data.classes.0.subject.key', 'bangla')
        ->assertJsonPath('data.classes.0.section.name', 'ক')
        ->assertJsonPath('data.classes.0.students', 1);

    $roster = $this->getJson(institutePath($institute, "/my-classes/{$assignment->id}/students"))
        ->assertOk()
        ->assertJsonPath('data.0.roll_number', '007')
        ->assertJsonPath('data.0.status', 'active')
        ->assertJsonPath('meta.subject.key', 'bangla');

    // Name, roll and status only: no username, contact details or guardians.
    expect(array_keys($roster->json('data.0')))->toBe(['enrollment_id', 'display_name', 'roll_number', 'status'])
        ->and($enrollment->refresh()->status)->toBe(EnrollmentStatus::Active);
});

it('revokes the roster on the next request after the assignment ends, for sessions and tokens', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    $assignment = assignmentFor($section, classSubjectFor($class, $admin), instructorMember($institute)[1], $admin, ['status' => InstructorAssignmentStatus::Active]);
    enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin, ['status' => EnrollmentStatus::Active]);

    $token = issueTokenFor($this, '01977777777', ['institute:read']);
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(institutePath($institute, "/my-classes/{$assignment->id}/students"))->assertOk();

    actAs($this, $admin);
    $this->postJson(institutePath($institute, "/instructor-assignments/{$assignment->id}/end"), ['version' => 1, 'reason' => 'অন্য শিক্ষক দায়িত্ব নিচ্ছেন'])
        ->assertOk()->assertJsonPath('data.status', 'ended');

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(institutePath($institute, "/my-classes/{$assignment->id}/students"))->assertNotFound();
    $this->withToken($token)->getJson(institutePath($institute, '/my-classes'))->assertOk()->assertJsonPath('data.classes', []);

    actAs($this, $admin);
    $this->postJson(institutePath($institute, "/instructor-assignments/{$assignment->id}/end"), ['version' => 2, 'reason' => 'আবার শেষ করার চেষ্টা'])
        ->assertStatus(409)->assertJsonPath('code', 'instructor_assignment.invalid_transition');
});

it('cancels a planned assignment and lists assignments and assignable instructors for the admin', function () {
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    [, $membership] = instructorMember($institute);
    $assignment = assignmentFor($section, classSubjectFor($class, $admin), $membership, $admin);
    actAs($this, $admin);

    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/instructor-assignments"))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.status', 'planned')
        ->assertJsonPath('data.0.allowed_actions', ['end' => false, 'cancel' => true]);
    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/assignable-instructors"))
        ->assertOk()->assertJsonPath('data.0.live_assignments', 1)->assertJsonPath('data.0.membership_id', $membership->id);

    $this->postJson(institutePath($institute, "/instructor-assignments/{$assignment->id}/cancel"), ['version' => 1])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/instructor-assignments?status=ended"))
        ->assertOk()->assertJsonPath('data.0.status', 'cancelled');
    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/assignable-instructors"))
        ->assertOk()->assertJsonPath('data.0.live_assignments', 0);
});

it('never opens another instructor’s roster, another institute’s records or a paused feature', function () {
    [$institute, $admin] = readyInstitute();
    [$other, $otherAdmin] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $sectionA = sectionFor($class, $admin);
    $sectionB = sectionFor($class, $admin, 'খ');
    $subject = classSubjectFor($class, $admin);
    [$first, $firstMembership] = instructorMember($institute);
    [$second, $secondMembership] = instructorMember($institute, '01966666666');
    $mine = assignmentFor($sectionA, $subject, $firstMembership, $admin, ['status' => InstructorAssignmentStatus::Active]);
    $theirs = assignmentFor($sectionB, $subject, $secondMembership, $admin, ['status' => InstructorAssignmentStatus::Active]);
    enrollmentFor($sectionB, membershipOf(studentMemberOf($institute, 'stestnila'), $institute), $admin, ['status' => EnrollmentStatus::Active]);

    actAs($this, $first);
    $this->getJson(institutePath($institute, "/my-classes/{$theirs->id}/students"))->assertNotFound();
    $this->getJson(institutePath($institute, "/class-sections/{$sectionB->id}/enrollments"))->assertForbidden();
    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/instructor-assignments"))->assertForbidden();

    actAs($this, $second);
    $this->getJson(institutePath($institute, "/my-classes/{$theirs->id}/students"))->assertOk()->assertJsonPath('meta.total', 1);

    actAs($this, $otherAdmin);
    $this->getJson(institutePath($other, "/academic-sessions/{$session->id}/instructor-assignments"))->assertNotFound();
    $this->postJson(institutePath($other, '/instructor-assignments'), [
        'membership_id' => $firstMembership->id, 'class_section_id' => $sectionA->id, 'class_subject_id' => $subject->id,
    ])->assertNotFound();

    $features = globalAdmin('features@example.com');
    setFeature($institute, FeatureKey::Academics, false, $features);
    actAs($this, $first);
    $this->getJson(institutePath($institute, '/my-classes'))->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
    $this->getJson(institutePath($institute, "/my-classes/{$mine->id}/students"))->assertForbidden();
    actAs($this, $admin);
    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/instructor-assignments"))->assertForbidden();
    setFeature($institute, FeatureKey::Academics, true, $features);

    actAs($this, $first);
    $this->getJson(institutePath($institute, "/my-classes/{$mine->id}/students"))->assertOk();
});
