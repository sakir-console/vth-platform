<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function studentGuardiansPath(Institute $institute, InstituteMembership $membership): string
{
    return institutePath($institute, "/memberships/{$membership->id}/guardians");
}

it('lists only the student’s verified guardians at this institute, primary first, with masked mobile numbers and no notes', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $student = studentMemberOf($institute, 'sview001');
    $classmate = studentMemberOf($institute, 'sview002');
    $membership = InstituteMembership::query()->where('user_id', $student->id)->sole();

    guardianLinkFor(guardianUser('01911111111', ['display_name' => 'দ্বিতীয় অভিভাবক']), $student, $institute, ['relationship' => 'father', 'internal_note' => 'Secret admin note', 'visible_reason' => 'Visible reason text']);
    guardianLinkFor(guardianUser('01922222222', ['display_name' => 'প্রধান অভিভাবক']), $student, $institute, ['relationship' => 'mother', 'is_primary' => true, 'verified_at' => now()->subDay()]);
    guardianLinkFor(guardianUser('01933333333', ['display_name' => 'অপেক্ষমাণ অভিভাবক']), $student, $institute, ['status' => GuardianLinkStatus::PendingGuardianAcceptance, 'verified_at' => null]);
    guardianLinkFor(guardianUser('01944444444', ['display_name' => 'বাতিল অভিভাবক']), $student, $institute, ['status' => GuardianLinkStatus::Revoked, 'revoked_at' => now()]);
    guardianLinkFor(guardianUser('01955555555', ['display_name' => 'অন্য প্রতিষ্ঠানের অভিভাবক']), $student, $other);
    guardianLinkFor(guardianUser('01966666666', ['display_name' => 'সহপাঠীর অভিভাবক']), $classmate, $institute, ['is_primary' => true]);

    $response = actAs($this, $admin)->getJson(studentGuardiansPath($institute, $membership))
        ->assertOk()
        ->assertJsonPath('data.student', ['id' => $student->id, 'display_name' => $student->display_name])
        ->assertJsonCount(2, 'data.guardians')
        ->assertJsonPath('data.guardians.0.display_name', 'প্রধান অভিভাবক')
        ->assertJsonPath('data.guardians.0.relationship', 'mother')
        ->assertJsonPath('data.guardians.0.is_primary', true)
        ->assertJsonPath('data.guardians.0.phone', '+880 19•• •••• 22')
        ->assertJsonPath('data.guardians.1.display_name', 'দ্বিতীয় অভিভাবক')
        ->assertJsonPath('data.guardians.1.is_primary', false);

    expect(array_keys($response->json('data.guardians.0')))->toBe(['link_id', 'display_name', 'relationship', 'is_primary', 'verified_at', 'phone']);

    foreach (['Secret admin note', 'Visible reason text', 'internal_note', '+8801911111111', 'অপেক্ষমাণ অভিভাবক', 'বাতিল অভিভাবক', 'অন্য প্রতিষ্ঠানের অভিভাবক', 'সহপাঠীর অভিভাবক'] as $hidden) {
        $response->assertDontSee($hidden, false);
    }
});

it('answers an empty list for a student without verified guardians', function () {
    [$institute, $admin] = readyInstitute();
    $student = studentMemberOf($institute, 'sview004');
    $membership = InstituteMembership::query()->where('user_id', $student->id)->sole();

    actAs($this, $admin)->getJson(studentGuardiansPath($institute, $membership))
        ->assertOk()
        ->assertJsonPath('data.guardians', []);
});

it('requires institute.guardian_links.view and keeps other institutes, non-students and narrower tokens out', function () {
    [$institute, $admin] = readyInstitute();
    [$other, $otherAdmin] = readyInstitute('01822222222', '2002');
    $student = studentMemberOf($institute, 'sview003');
    $membership = InstituteMembership::query()->where('user_id', $student->id)->sole();
    $adminMembership = InstituteMembership::query()->where('user_id', $admin->id)->where('institute_id', $institute->id)->sole();
    $teacher = applicantUser('01977777777');
    memberOf($teacher, $institute, RoleKey::Instructor);

    actAs($this, $admin)->getJson(studentGuardiansPath($institute, $adminMembership))->assertNotFound();
    actAs($this, $otherAdmin)->getJson(studentGuardiansPath($other, $membership))->assertNotFound();
    $this->getJson(studentGuardiansPath($institute, $membership))->assertNotFound();
    actAs($this, $teacher)->getJson(studentGuardiansPath($institute, $membership))->assertForbidden();
    actAs($this, $student)->getJson(studentGuardiansPath($institute, $membership))->assertForbidden();

    $token = issueTokenFor($this, '01811111111', ['guardian:read']);
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson(studentGuardiansPath($institute, $membership))->assertForbidden();

    actAs($this, $admin);
    revokeRolePermission(RoleKey::InstituteAdmin, 'institute.guardian_links.view');
    $this->withoutToken()->getJson(studentGuardiansPath($institute, $membership))->assertForbidden();
});
