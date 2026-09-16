<?php

require_once __DIR__.'/../../Helpers/Academic.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Enums\MembershipStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function enrollVia($test, $institute, $membership, $section, array $overrides = [])
{
    return $test->postJson(institutePath($institute, '/enrollments'), [
        'membership_id' => $membership->id, 'class_section_id' => $section->id, ...$overrides,
    ]);
}

/** @return array{0: mixed, 1: mixed, 2: mixed, 3: mixed} institute, admin, session, section */
function schoolWithSection(AcademicSessionStatus $status = AcademicSessionStatus::Draft): array
{
    [$institute, $admin] = readyInstitute();
    $session = academicSessionFor($institute, $admin, ['status' => $status]);
    $section = sectionFor(sessionClassFor($session, $admin), $admin);

    return [$institute, $admin, $session, $section];
}

it('plans an enrollment in a draft session and keeps roll numbers as normalised strings with leading zeros', function () {
    [$institute, $admin, $session, $section] = schoolWithSection();
    $rafi = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);
    $nila = membershipOf(studentMemberOf($institute, 'stestnila'), $institute);
    actAs($this, $admin);

    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/unenrolled-students"))->assertOk()->assertJsonPath('meta.total', 2);

    enrollVia($this, $institute, $rafi, $section, ['roll_number' => ' ০০৭ '])
        ->assertCreated()
        ->assertJsonPath('data.status', 'planned')
        ->assertJsonPath('data.roll_number', '007')
        ->assertJsonPath('data.student.username', 'stestrafi')
        ->assertJsonPath('data.allowed_actions', ['change_roll' => true, 'move' => true, 'end' => false, 'cancel' => true])
        ->assertJsonPath('data.events.0.event', 'created')
        ->assertJsonPath('data.events_total', 1);

    enrollVia($this, $institute, $nila, $section, ['roll_number' => '7'])->assertCreated()->assertJsonPath('data.roll_number', '7');
    enrollVia($this, $institute, $nila, $section)->assertUnprocessable()->assertJsonPath('code', 'enrollment.student_already_enrolled');
    enrollVia($this, $institute, membershipOf(studentMemberOf($institute, 'stestmitu'), $institute), $section, ['roll_number' => '007'])
        ->assertUnprocessable()->assertJsonPath('code', 'enrollment.roll_taken');
    enrollVia($this, $institute, membershipOf(studentMemberOf($institute, 'stestrina'), $institute), $section, ['roll_number' => 'a!'])
        ->assertUnprocessable()->assertJsonValidationErrors('roll_number');
    enrollVia($this, $institute, $rafi, $section, ['status' => 'active'])->assertUnprocessable()->assertJsonValidationErrors('status');

    $this->getJson(institutePath($institute, "/class-sections/{$section->id}/enrollments"))
        ->assertOk()
        ->assertJsonPath('data.0.roll_number', '7')
        ->assertJsonPath('data.1.roll_number', '007')
        ->assertJsonPath('meta.section.name', 'ক');
    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/unenrolled-students"))
        ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonMissing(['membership_id' => $rafi->id]);
});

it('enrolls actively only while the student has no current enrollment anywhere, without naming the other institute', function () {
    [$institute, $admin, $session, $section] = schoolWithSection(AcademicSessionStatus::Active);
    [$other, $otherAdmin] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $rafi = studentMemberOf($institute, 'stestrafi');
    memberOf($rafi, $other, RoleKey::Student);
    enrollmentFor(sectionFor(sessionClassFor(academicSessionFor($other, $otherAdmin, ['status' => AcademicSessionStatus::Active]), $otherAdmin), $otherAdmin), membershipOf($rafi, $other), $otherAdmin, ['status' => EnrollmentStatus::Active]);
    $nextSection = sectionFor(sessionClassFor(academicSessionFor($institute, $admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $admin), $admin);
    actAs($this, $admin);

    $this->getJson(institutePath($institute, "/academic-sessions/{$session->id}/unenrolled-students"))
        ->assertOk()->assertJsonPath('data.0.current_enrollment', 'elsewhere');
    $refused = enrollVia($this, $institute, membershipOf($rafi, $institute), $section)
        ->assertUnprocessable()->assertJsonPath('code', 'enrollment.current_elsewhere');
    expect($refused->getContent())->not->toContain('মিরপুর')->not->toContain($other->id);

    enrollVia($this, $institute, membershipOf($rafi, $institute), $nextSection)->assertCreated()->assertJsonPath('data.status', 'planned');

    $nila = membershipOf(studentMemberOf($institute, 'stestnila'), $institute);
    enrollVia($this, $institute, $nila, $section)->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.allowed_actions.end', true);
});

it('enrolls only active Student members of this institute', function () {
    [$institute, $admin, , $section] = schoolWithSection();
    [, $teacherMembership] = instructorMember($institute);
    $suspended = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);
    $suspended->forceFill(['status' => MembershipStatus::Suspended])->save();
    [$other] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    $foreign = membershipOf(studentMemberOf($other, 'stestnila'), $other);
    actAs($this, $admin);

    enrollVia($this, $institute, $teacherMembership, $section)->assertUnprocessable()->assertJsonPath('code', 'enrollment.student_ineligible');
    enrollVia($this, $institute, $suspended, $section)->assertUnprocessable()->assertJsonPath('code', 'enrollment.student_ineligible');
    enrollVia($this, $institute, $foreign, $section)->assertNotFound();

    expect(StudentEnrollment::query()->count())->toBe(0);
});

it('changes roll numbers with history, moves within the session and refuses cross-session moves', function () {
    [$institute, $admin, $session, $section] = schoolWithSection(AcademicSessionStatus::Active);
    $sectionB = sectionFor($section->sessionClass, $admin, 'খ');
    $otherSession = sectionFor(sessionClassFor(academicSessionFor($institute, $admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $admin), $admin);
    $enrollment = enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin, ['status' => EnrollmentStatus::Active, 'roll_number' => '007']);
    actAs($this, $admin);

    $this->patchJson(institutePath($institute, "/enrollments/{$enrollment->id}"), ['roll_number' => '12', 'version' => 9])
        ->assertStatus(409)->assertJsonPath('version', 1);
    $this->patchJson(institutePath($institute, "/enrollments/{$enrollment->id}"), ['roll_number' => '012', 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.roll_number', '012')
        ->assertJsonPath('data.events.0', fn (array $event) => $event['event'] === 'roll_changed' && $event['from_roll_number'] === '007' && $event['to_roll_number'] === '012');

    $this->postJson(institutePath($institute, "/enrollments/{$enrollment->id}/move"), ['class_section_id' => $otherSession->id, 'version' => 2])
        ->assertUnprocessable()->assertJsonPath('code', 'academic_structure.mismatch');

    $moved = $this->postJson(institutePath($institute, "/enrollments/{$enrollment->id}/move"), ['class_section_id' => $sectionB->id, 'roll_number' => '1', 'version' => 2])
        ->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.section.name', 'খ')
        ->assertJsonPath('data.previous_enrollment_id', $enrollment->id)
        ->json('data.id');

    expect($enrollment->refresh()->status)->toBe(EnrollmentStatus::Moved)
        ->and($enrollment->ended_at)->not->toBeNull();
    $this->getJson(institutePath($institute, "/enrollments/{$enrollment->id}"))
        ->assertOk()->assertJsonPath('data.next_enrollment_id', $moved)->assertJsonPath('data.allowed_actions.move', false);
    $this->patchJson(institutePath($institute, "/enrollments/{$enrollment->id}"), ['roll_number' => '5', 'version' => 3])
        ->assertStatus(409)->assertJsonPath('code', 'enrollment.invalid_transition');
    $this->getJson(institutePath($institute, "/enrollments/{$enrollment->id}/events?per_page=1"))
        ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
});

it('ends active enrollments with a reason, cancels planned ones and keeps closed sessions immutable', function () {
    [$institute, $admin, $session, $section] = schoolWithSection(AcademicSessionStatus::Active);
    $active = enrollmentFor($section, membershipOf(studentMemberOf($institute, 'stestrafi'), $institute), $admin, ['status' => EnrollmentStatus::Active]);
    $planned = enrollmentFor(sectionFor(sessionClassFor(academicSessionFor($institute, $admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $admin), $admin), membershipOf(studentMemberOf($institute, 'stestnila'), $institute), $admin);
    actAs($this, $admin);

    $this->postJson(institutePath($institute, "/enrollments/{$active->id}/end"), ['status' => 'withdrawn', 'reason' => 'short', 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson(institutePath($institute, "/enrollments/{$planned->id}/end"), ['status' => 'withdrawn', 'reason' => 'অভিভাবকের অনুরোধে', 'version' => 1])
        ->assertStatus(409)->assertJsonPath('code', 'enrollment.invalid_transition');
    $this->postJson(institutePath($institute, "/enrollments/{$active->id}/end"), ['status' => 'transferred_out', 'reason' => 'অন্য বিদ্যালয়ে চলে গেছে', 'version' => 1])
        ->assertOk()->assertJsonPath('data.status', 'transferred_out')->assertJsonPath('data.end_reason', 'অন্য বিদ্যালয়ে চলে গেছে');
    $this->postJson(institutePath($institute, "/enrollments/{$planned->id}/cancel"), ['version' => 1])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(DB::table('institute_memberships')->where('user_id', $active->student_user_id)->count())->toBe(1);

    $session->forceFill(['status' => AcademicSessionStatus::Closed, 'closed_at' => now()])->save();
    $late = membershipOf(studentMemberOf($institute, 'stestmitu'), $institute);
    enrollVia($this, $institute, $late, $section)->assertStatus(409)->assertJsonPath('code', 'academic_session.closed');
    $this->getJson(institutePath($institute, "/class-sections/{$section->id}/enrollments?status=ended"))
        ->assertOk()->assertJsonPath('data.0.allowed_actions', ['change_roll' => false, 'move' => false, 'end' => false, 'cancel' => false]);
});

it('keeps enrollments to Institute Admins of the institute with an enabled feature and a writing token', function () {
    [$institute, $admin, , $section] = schoolWithSection();
    $rafi = membershipOf(studentMemberOf($institute, 'stestrafi'), $institute);
    $enrollment = enrollmentFor($section, $rafi, $admin);
    [$teacher] = instructorMember($institute);
    [$other, $otherAdmin] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');

    foreach ([$teacher, User::query()->find($rafi->user_id)] as $user) {
        actAs($this, $user);
        $this->getJson(institutePath($institute, "/class-sections/{$section->id}/enrollments"))->assertForbidden();
        $this->getJson(institutePath($institute, "/enrollments/{$enrollment->id}"))->assertForbidden();
    }

    actAs($this, $otherAdmin);
    $this->getJson(institutePath($other, "/class-sections/{$section->id}/enrollments"))->assertNotFound();
    $this->getJson(institutePath($other, "/enrollments/{$enrollment->id}"))->assertNotFound();

    $features = globalAdmin('features@example.com');
    setFeature($institute, FeatureKey::Academics, false, $features);
    actAs($this, $admin);
    $this->getJson(institutePath($institute, "/enrollments/{$enrollment->id}"))->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
    setFeature($institute, FeatureKey::Academics, true, $features);

    $token = issueTokenFor($this, '01811111111', ['institute:read']);
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(institutePath($institute, "/enrollments/{$enrollment->id}"))->assertOk();
    $this->withToken($token)->postJson(institutePath($institute, "/enrollments/{$enrollment->id}/cancel"), ['version' => 1])->assertForbidden();

    expect($enrollment->refresh()->status)->toBe(EnrollmentStatus::Planned);
});
