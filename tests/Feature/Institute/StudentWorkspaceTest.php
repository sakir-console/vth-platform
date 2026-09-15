<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

it('shows a student only their own workspace with verified guardians', function () {
    [$institute] = readyInstitute();
    $student = studentMemberOf($institute, 'sowner01');
    $classmate = studentMemberOf($institute, 'sother01');
    guardianLinkFor(guardianUser('01955555555', ['display_name' => 'সালমা বেগম']), $student, $institute, ['is_primary' => true, 'relationship' => 'mother']);
    guardianLinkFor(guardianUser('01966666666', ['display_name' => 'অপেক্ষমাণ অভিভাবক']), $student, $institute, ['status' => GuardianLinkStatus::PendingGuardianAcceptance, 'verified_at' => null]);

    actAs($this, $student)->getJson(institutePath($institute, '/student-workspace'))
        ->assertOk()
        ->assertJsonPath('data.profile.username', 'sowner01')
        ->assertJsonPath('data.membership.roles', ['student'])
        ->assertJsonPath('data.membership.permissions', ['institute.student_workspace.view'])
        ->assertJsonPath('data.guardians', [['display_name' => 'সালমা বেগম', 'relationship' => 'mother', 'is_primary' => true]])
        ->assertDontSee('sother01')
        ->assertDontSee('অপেক্ষমাণ অভিভাবক');

    $this->getJson(childPath($classmate))->assertNotFound();
    $this->getJson(institutePath($institute, '/memberships'))->assertForbidden();
    $this->getJson(institutePath($institute, '/student-applications'))->assertForbidden();
    $this->getJson(institutePath($institute, '/guardian-links'))->assertForbidden();
    $this->getJson('/api/v1/guardian/overview')->assertOk()->assertJsonPath('data.is_guardian', false)->assertJsonPath('data.children', []);

    [$other] = readyInstitute('01822222222', '2002');
    $this->getJson(institutePath($other, '/student-workspace'))->assertNotFound();
});

it('keeps instructors and guardians out of the student workspace', function () {
    [$institute] = readyInstitute();
    $teacher = applicantUser('01977777777');
    memberOf($teacher, $institute, RoleKey::Instructor);

    actAs($this, $teacher)->getJson(institutePath($institute, '/student-workspace'))->assertForbidden();
    actAs($this, guardianUser())->getJson(institutePath($institute, '/student-workspace'))->assertNotFound();
});
