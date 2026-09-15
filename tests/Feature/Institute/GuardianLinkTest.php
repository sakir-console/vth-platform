<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function requestLink(TestCase $test, Institute $institute, string $username, string $relationship = 'father'): TestResponse
{
    return $test->postJson('/api/v1/guardian-links', ['requested_institute_id' => $institute->id, 'student_username' => $username, 'relationship' => $relationship, 'declaration_accepted' => true]);
}

it('answers a link request identically whether or not the student exists', function () {
    [$institute] = readyInstitute();
    studentMemberOf($institute, 'sreal001');
    actAs($this, guardianUser());

    $known = requestLink($this, $institute, 'sreal001')->assertStatus(202)->json('data');
    $unknown = requestLink($this, $institute, 'snobody1')->assertStatus(202)->json('data');

    expect(array_keys($known))->toBe(array_keys($unknown))
        ->and($known['student'])->toBeNull()
        ->and($unknown['student'])->toBeNull()
        ->and($known['status'])->toBe($unknown['status']);
});

it('prevents repeated unresolved requests for the same institute and username', function () {
    [$institute] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    actAs($this, guardianUser());

    $first = requestLink($this, $institute, 'SReal001')->assertStatus(202);
    requestLink($this, $institute, 'sreal001')->assertStatus(422)->assertJsonPath('code', 'guardian_link.duplicate_request');
    requestLink($this, $other, 'sreal001')->assertStatus(202);

    $this->postJson("/api/v1/guardian-links/{$first->json('data.id')}/withdraw", ['version' => 1])->assertOk()->assertJsonPath('data.status', 'withdrawn');
    requestLink($this, $institute, 'sreal001')->assertStatus(202);

    expect(GuardianStudentLink::query()->where('status', GuardianLinkStatus::Withdrawn)->count())->toBe(1);
});

it('verifies a request only for an active student of the institute, keeping rejected history', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $guardian = guardianUser();
    $student = studentMemberOf($institute, 'sreal001');
    studentMemberOf($other, 'selse001');

    actAs($this, $guardian);
    $valid = GuardianStudentLink::query()->findOrFail(requestLink($this, $institute, 'sreal001')->json('data.id'));
    $unknown = GuardianStudentLink::query()->findOrFail(requestLink($this, $institute, 'snobody1')->json('data.id'));
    $elsewhere = GuardianStudentLink::query()->findOrFail(requestLink($this, $institute, 'selse001')->json('data.id'));

    actAs($this, $admin);
    $this->getJson(institutePath($institute, '/guardian-links'))->assertOk()->assertJsonCount(3, 'data');
    linkDecision($this, $institute, $unknown, 'verify')->assertStatus(422)->assertJsonPath('code', 'guardian_link.student_unavailable');
    linkDecision($this, $institute, $elsewhere, 'verify')->assertStatus(422)->assertJsonPath('code', 'guardian_link.student_unavailable');
    linkDecision($this, $institute, $unknown, 'reject', ['reason' => 'এই নামে কোনো শিক্ষার্থী নেই।', 'internal_note' => 'Checked register'])->assertOk()->assertJsonPath('data.status', 'rejected');
    linkDecision($this, $institute, $valid, 'verify')->assertOk()->assertJsonPath('data.status', 'verified')->assertJsonPath('data.is_primary', true);

    expect($valid->refresh()->student_user_id)->toBe($student->id)
        ->and($valid->verified_by_user_id)->toBe($admin->id)
        ->and(GuardianStudentLink::query()->where('status', GuardianLinkStatus::Rejected)->sole()->visible_reason)->toBe('এই নামে কোনো শিক্ষার্থী নেই।');

    actAs($this, $guardian)->getJson(childPath($student))->assertOk();
    $this->getJson('/api/v1/guardian-links')->assertOk()->assertDontSee('Checked register');
});

it('keeps one verified primary guardian, moves it on request and promotes the next guardian on revocation', function () {
    [$institute, $admin] = readyInstitute();
    $student = studentMemberOf($institute);
    $mother = guardianUser('01955555555');
    $father = guardianUser('01966666666');
    $motherLink = guardianLinkFor($mother, $student, $institute, ['is_primary' => true, 'verified_at' => now()->subDay()]);
    $fatherLink = guardianLinkFor($father, $student, $institute, ['is_primary' => false]);

    expect(fn () => $fatherLink->forceFill(['is_primary' => true])->save())->toThrow(UniqueConstraintViolationException::class);

    actAs($this, $admin);
    linkDecision($this, $institute, $fatherLink->refresh(), 'make-primary')->assertOk()->assertJsonPath('data.is_primary', true);
    expect($motherLink->refresh()->is_primary)->toBeFalse();

    linkDecision($this, $institute, $fatherLink, 'revoke', ['reason' => 'অভিভাবক বদল হয়েছে।'])->assertOk()->assertJsonPath('data.status', 'revoked');

    expect($motherLink->refresh()->is_primary)->toBeTrue()
        ->and(GuardianStudentLink::query()->where('student_user_id', $student->id)->where('status', GuardianLinkStatus::Verified)->where('is_primary', true)->count())->toBe(1);
});

it('lets a guardian revoke their own link with a last-guardian warning and never touches the child', function () {
    [$institute] = readyInstitute();
    $student = studentMemberOf($institute);
    $guardian = guardianUser();
    $link = guardianLinkFor($guardian, $student, $institute, ['is_primary' => true]);

    actAs($this, $guardian)->getJson(childPath($student))->assertOk()->assertJsonPath('data.is_last_verified_guardian', true);
    $this->postJson("/api/v1/guardian-links/{$link->id}/revoke", ['version' => 1])
        ->assertOk()
        ->assertJsonPath('data.status', 'revoked')
        ->assertJsonPath('data.remaining_verified_guardians', 0);

    expect($student->refresh()->status)->toBe(AccountStatus::Active)
        ->and(InstituteMembership::query()->where('user_id', $student->id)->sole()->status)->toBe(MembershipStatus::Active);

    $this->getJson(childPath($student))->assertNotFound();
});

it('limits a child to four verified guardians', function () {
    [$institute, $admin] = readyInstitute();
    $student = studentMemberOf($institute, 'sfour001');

    foreach (['01911111111', '01922222222', '01933333333', '01944444444'] as $index => $phone) {
        guardianLinkFor(guardianUser($phone), $student, $institute, ['is_primary' => $index === 0]);
    }

    $fifth = guardianUser('01955555555');
    $request = GuardianStudentLink::query()->findOrFail(requestLink(actAs($this, $fifth), $institute, 'sfour001')->json('data.id'));

    linkDecision(actAs($this, $admin), $institute, $request, 'verify')
        ->assertStatus(422)
        ->assertJsonPath('code', 'guardian_link.guardian_limit_reached')
        ->assertJsonPath('max_verified_guardians', 4);
});

it('refuses an admin deciding their own link and keeps links inside the institute', function () {
    [$institute, $admin] = readyInstitute();
    [$other, $otherAdmin] = readyInstitute('01822222222', '2002');
    studentMemberOf($institute, 'sown0001');

    $own = GuardianStudentLink::query()->findOrFail(requestLink(actAs($this, $admin), $institute, 'sown0001')->json('data.id'));
    linkDecision($this, $institute, $own, 'verify')->assertForbidden()->assertJsonPath('code', 'guardian_link.self_review_forbidden');

    linkDecision(actAs($this, $otherAdmin), $other, $own, 'verify')->assertNotFound();
    $this->getJson(institutePath($institute, '/guardian-links'))->assertNotFound();

    expect($own->refresh()->status)->toBe(GuardianLinkStatus::PendingVerification);
});
