<?php

require_once __DIR__.'/../../Helpers/Academic.php';

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

/** An institute with an active session, one section and one enrolled student. */
function enrolledStudent(string $adminPhone = '01811111111', string $eiin = '012345', string $name = 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়', string $username = 'stestrafi'): array
{
    [$institute, $admin] = readyInstitute($adminPhone, $eiin, $name);
    $session = academicSessionFor($institute, $admin, ['status' => AcademicSessionStatus::Active]);
    $class = sessionClassFor($session, $admin);
    $section = sectionFor($class, $admin);
    classSubjectFor($class, $admin);
    classSubjectFor($class, $admin, 'mathematics');
    $student = studentMemberOf($institute, $username);
    $enrollment = enrollmentFor($section, membershipOf($student, $institute), $admin, ['status' => EnrollmentStatus::Active, 'roll_number' => '007']);

    return [$institute, $admin, $student, $enrollment, $section];
}

it('shows a student their own current enrollment with its subjects and bounded history', function () {
    [$institute, $admin, $student, , $section] = enrolledStudent();
    $earlier = enrollmentFor($section, membershipOf($student, $institute), $admin, ['status' => EnrollmentStatus::Completed, 'enrolled_on' => '2026-01-01']);
    actAs($this, $student);

    $this->getJson(institutePath($institute, '/my-enrollment'))
        ->assertOk()
        ->assertJsonPath('data.current.roll_number', '007')
        ->assertJsonPath('data.current.status', 'active')
        ->assertJsonPath('data.current.section.name', 'ক')
        ->assertJsonPath('data.current.class.level.key', 'nctb_class_3')
        ->assertJsonPath('data.current.subjects.0.key', 'bangla')
        ->assertJsonPath('data.current.subjects.1.key', 'mathematics')
        ->assertJsonPath('data.history.0.enrollment_id', $earlier->id)
        ->assertJsonPath('data.history_total', 1);
});

it('lists a planned enrollment as upcoming, never as history', function () {
    [$institute, $admin, $student] = enrolledStudent();
    $next = academicSessionFor($institute, $admin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
    $nextSection = sectionFor(sessionClassFor($next, $admin), $admin);
    $planned = enrollmentFor($nextSection, membershipOf($student, $institute), $admin, ['status' => EnrollmentStatus::Planned, 'roll_number' => '001']);
    actAs($this, $student);

    $this->getJson(institutePath($institute, '/my-enrollment'))
        ->assertOk()
        ->assertJsonPath('data.current.status', 'active')
        ->assertJsonPath('data.current.roll_number', '007')
        ->assertJsonCount(1, 'data.upcoming')
        ->assertJsonPath('data.upcoming.0.enrollment_id', $planned->id)
        ->assertJsonPath('data.upcoming.0.status', 'planned')
        ->assertJsonPath('data.upcoming.0.session.name', '২০২৮')
        ->assertJsonPath('data.history', [])
        ->assertJsonPath('data.history_total', 0);
});

it('keeps a student’s own enrollment readable while the academics feature is paused for staff', function () {
    [$institute, $admin, $student] = enrolledStudent();
    setFeature($institute, FeatureKey::Academics, false, globalAdmin('features@example.com'));

    actAs($this, $student);
    $this->getJson(institutePath($institute, '/my-enrollment'))->assertOk()->assertJsonPath('data.current.status', 'active');

    actAs($this, $admin);
    $this->getJson(institutePath($institute, '/my-enrollment'))->assertForbidden();
});

it('never shows another institute’s or another student’s records', function () {
    [$institute, , $student] = enrolledStudent();
    [$other] = enrolledStudent('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়', 'stestnila');

    actAs($this, $student);
    $this->getJson(institutePath($other, '/my-enrollment'))->assertNotFound();

    $newcomer = studentMemberOf($institute, 'stestmitu');
    actAs($this, $newcomer);
    $this->getJson(institutePath($institute, '/my-enrollment'))
        ->assertOk()->assertJsonPath('data.current', null)->assertJsonPath('data.history', []);
});

it('shows a guardian the child’s enrollment at the linked institute only', function () {
    [$institute, $admin, $student, $enrollment] = enrolledStudent();
    [$second, $secondAdmin] = readyInstitute('01822222222', '054321', 'মিরপুর আদর্শ বিদ্যালয়');
    memberOf($student, $second, RoleKey::Student);
    $elsewhere = enrollmentFor(
        sectionFor(sessionClassFor(academicSessionFor($second, $secondAdmin, ['name' => '২০২৮', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']), $secondAdmin), $secondAdmin, 'গ'),
        membershipOf($student, $second),
        $secondAdmin,
    );

    $guardian = guardianUser();
    $link = guardianLinkFor($guardian, $student, $institute, ['status' => GuardianLinkStatus::Verified, 'verified_at' => now()]);
    actAs($this, $guardian);

    $response = $this->getJson(childPath($student).'/academic')
        ->assertOk()
        ->assertJsonPath('data.current.enrollment_id', $enrollment->id)
        ->assertJsonPath('data.current.roll_number', '007')
        ->assertJsonPath('data.history', []);

    expect($response->getContent())->not->toContain($elsewhere->id)->not->toContain('মিরপুর');

    $link->forceFill(['status' => GuardianLinkStatus::Revoked, 'revoked_at' => now()])->save();
    $this->getJson(childPath($student).'/academic')->assertNotFound();

    actAs($this, guardianUser('01944444444'));
    $this->getJson(childPath($student).'/academic')->assertNotFound();
});
