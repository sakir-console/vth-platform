<?php

require_once __DIR__.'/../../Helpers/Features.php';

use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\Institute;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function featurePath(Institute $institute, string $feature = ''): string
{
    return "/api/v1/admin/institutes/{$institute->id}/features".($feature === '' ? '' : "/{$feature}");
}

it('lists every feature with its default for Global Admins only', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher] = instructorMember($institute);

    actAs($this, globalAdmin())->getJson(featurePath($institute))
        ->assertOk()
        ->assertJsonCount(8, 'data')
        ->assertJsonPath('data.5', [
            'key' => 'learning',
            'enabled' => false,
            'default_enabled' => false,
            'version' => 0,
            'reason' => null,
            'changed_at' => null,
            'changed_by' => null,
            'permissions' => ['institute.learning.use'],
        ])
        // Phase 5 (D-211): both features off by default until the owner records Q1 and Q2.
        ->assertJsonPath('data.6', [
            'key' => 'class_insights',
            'enabled' => false,
            'default_enabled' => false,
            'version' => 0,
            'reason' => null,
            'changed_at' => null,
            'changed_by' => null,
            'permissions' => ['institute.class_insights.view', 'institute.learning_overview.view'],
        ])
        ->assertJsonPath('data.7', [
            'key' => 'assessments',
            'enabled' => false,
            'default_enabled' => false,
            'version' => 0,
            'reason' => null,
            'changed_at' => null,
            'changed_by' => null,
            'permissions' => ['institute.assessments.manage', 'institute.assessments.oversee', 'institute.assessments.take'],
        ])
        ->assertJsonPath('data.0', [
            'key' => 'instructor_onboarding',
            'enabled' => true,
            'default_enabled' => true,
            'version' => 0,
            'reason' => null,
            'changed_at' => null,
            'changed_by' => null,
            'permissions' => [
                'institute.instructor_applications.view',
                'institute.instructor_applications.request_information',
                'institute.instructor_applications.decide',
                'institute.instructor_accounts.create',
                'institute.instructor_credentials.reissue',
            ],
        ]);

    foreach ([$admin, $teacher] as $person) {
        actAs($this, $person)->getJson(featurePath($institute))->assertForbidden();
        $this->putJson(featurePath($institute, 'guardian_links'), ['enabled' => false, 'version' => 0, 'reason' => 'Not allowed for staff.'])->assertForbidden();
    }
});

it('disables with a reason, pins writes to the version, audits without the reason and ignores repeated states', function () {
    [$institute] = readyInstitute();
    $global = globalAdmin();
    actAs($this, $global);

    $this->putJson(featurePath($institute, 'guardian_links'), ['enabled' => false, 'version' => 0])->assertStatus(422)->assertJsonValidationErrors('reason');

    $this->putJson(featurePath($institute, 'guardian_links'), ['enabled' => false, 'version' => 0, 'reason' => 'Paused while the institute reviews links.'])
        ->assertOk()
        ->assertJsonPath('data.2.enabled', false)
        ->assertJsonPath('data.2.version', 1)
        ->assertJsonPath('data.2.reason', 'Paused while the institute reviews links.')
        ->assertJsonPath('data.2.changed_by.id', $global->id);

    $this->putJson(featurePath($institute, 'guardian_links'), ['enabled' => true, 'version' => 0])->assertStatus(409)->assertJsonPath('code', 'resource.conflict')->assertJsonPath('version', 1);
    $this->putJson(featurePath($institute, 'guardian_links'), ['enabled' => false, 'version' => 1, 'reason' => 'Still paused for the same reason.'])->assertOk()->assertJsonPath('data.2.version', 1);
    $this->putJson(featurePath($institute, 'instructor_onboarding'), ['enabled' => true, 'version' => 0])->assertOk()->assertJsonPath('data.0.version', 0);

    $this->putJson(featurePath($institute, 'guardian_links'), ['enabled' => true, 'version' => 1])
        ->assertOk()
        ->assertJsonPath('data.2.enabled', true)
        ->assertJsonPath('data.2.version', 2)
        ->assertJsonPath('data.2.reason', null);

    $audits = AuditLog::query()->where('event', 'like', 'institute_feature.%')->orderBy('id')->get();
    expect($audits->pluck('event')->all())->toBe(['institute_feature.disabled', 'institute_feature.enabled'])
        ->and($audits->first()->properties)->toBe(['feature' => 'guardian_links', 'version' => 1])
        ->and(json_encode($audits->toArray()))->not->toContain('Paused while');

    $this->putJson(featurePath($institute, 'academic_content'), ['enabled' => true, 'version' => 0])->assertNotFound();
    $this->putJson('/api/v1/admin/institutes/01jabcdefghjkmnpqrstvwxyz9/features/guardian_links', ['enabled' => true, 'version' => 0])->assertNotFound();
});

it('refuses new instructor applications and registrations while instructor onboarding is disabled, keeping status and withdrawal', function () {
    [$institute] = readyInstitute();
    $applicant = applicantUser('01955555555');
    $open = instructorApplicationFor($applicant, $institute, ['status' => InstructorApplicationStatus::MoreInformationRequired, 'version' => 2]);
    setFeature($institute, FeatureKey::InstructorOnboarding, false, globalAdmin());

    $this->withHeaders(browserHeaders())->postJson('/api/v1/instructor-applications/registrations', [
        'display_name' => 'নতুন শিক্ষক', 'phone' => '01966666666', 'password' => 'a long teacher pass phrase', 'password_confirmation' => 'a long teacher pass phrase',
        'requested_institute_id' => $institute->id, 'declaration_accepted' => true,
    ])->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');
    expect(User::query()->whereHas('identities', fn ($query) => $query->where('identifier', '+8801966666666'))->exists())->toBeFalse();

    app('auth')->forgetGuards();
    actAs($this, applicantUser('01977777777'))->postJson('/api/v1/instructor-applications', ['requested_institute_id' => $institute->id, 'declaration_accepted' => true])
        ->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');

    actAs($this, $applicant)->getJson("/api/v1/instructor-applications/{$open->id}")
        ->assertOk()
        ->assertJsonPath('data.paused', true)
        ->assertJsonPath('data.allowed_actions.resubmit', false)
        ->assertJsonPath('data.allowed_actions.withdraw', true);
    $this->postJson("/api/v1/instructor-applications/{$open->id}/resubmit", ['version' => 2, 'response_note' => 'আমি তৃতীয় শ্রেণিতে পড়াই।', 'declaration_accepted' => true])
        ->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');
    $this->postJson("/api/v1/instructor-applications/{$open->id}/withdraw", ['version' => 2])->assertOk()->assertJsonPath('data.status', 'withdrawn');
});

it('keeps pending applications pending and pauses the staff queue while a feature is disabled', function () {
    [$institute, $admin] = readyInstitute();
    $pending = instructorApplicationFor(applicantUser('01955555555'), $institute);
    setFeature($institute, FeatureKey::InstructorOnboarding, false, globalAdmin());

    actAs($this, $admin)->getJson(institutePath($institute, '/instructor-applications'))->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
    $this->postJson(institutePath($institute, "/instructor-applications/{$pending->id}/approve"), ['version' => 1])->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');

    expect($pending->refresh()->status)->toBe(InstructorApplicationStatus::PendingInstituteApproval);
});

it('refuses new enrolments and resubmissions while student onboarding is disabled, keeping withdrawal, first passwords and student panels', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    [$child, , $approved] = approvedChildFor($guardian, $institute, $admin);
    $open = studentApplicationFor($guardian, $institute, ['student_display_name' => 'দ্বিতীয় শিশু', 'status' => StudentApplicationStatus::MoreInformationRequired, 'version' => 2]);
    setFeature($institute, FeatureKey::StudentOnboarding, false, globalAdmin());

    actAs($this, $guardian);
    applyForChild($this, $institute, ['student_display_name' => 'তৃতীয় শিশু'])->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');
    $this->getJson("/api/v1/student-applications/{$open->id}")->assertOk()->assertJsonPath('data.paused', true)->assertJsonPath('data.allowed_actions.resubmit', false);
    $this->postJson("/api/v1/student-applications/{$open->id}/resubmit", ['version' => 2, 'response_note' => 'পুরো নাম দিয়েছি।', 'declaration_accepted' => true])
        ->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');
    $this->postJson("/api/v1/student-applications/{$approved->id}/student-password", ['current_password' => 'correct horse battery', 'password' => 'rafi learns every day', 'password_confirmation' => 'rafi learns every day'])->assertOk();
    $this->getJson(childPath($child))->assertOk();
    $this->postJson("/api/v1/student-applications/{$open->id}/withdraw", ['version' => 2])->assertOk();

    app('auth')->forgetGuards();
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload(UserIdentity::query()->where('user_id', $child->id)->value('identifier'), 'rafi learns every day', 'username'))->assertNoContent();
    $this->getJson(institutePath($institute, '/student-workspace'))->assertOk();
});

it('refuses link requests and invitation acceptance while guardian links are disabled, keeping verified access, decline and own revocation', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    $verifiedChild = studentMemberOf($institute, 'sverified');
    $invitedChild = studentMemberOf($institute, 'sinvited1');
    $otherChild = studentMemberOf($institute, 'sdeclined');
    $verified = guardianLinkFor($guardian, $verifiedChild, $institute, ['is_primary' => true]);
    $invitation = guardianLinkFor($guardian, $invitedChild, $institute, ['status' => GuardianLinkStatus::PendingGuardianAcceptance, 'verified_at' => null, 'linked_by_user_id' => $admin->id]);
    $declinable = guardianLinkFor($guardian, $otherChild, $institute, ['status' => GuardianLinkStatus::PendingGuardianAcceptance, 'verified_at' => null, 'linked_by_user_id' => $admin->id]);
    setFeature($institute, FeatureKey::GuardianLinks, false, globalAdmin());

    actAs($this, $guardian);
    $this->postJson('/api/v1/guardian-links', ['requested_institute_id' => $institute->id, 'student_username' => 'snewkid01', 'relationship' => 'father', 'declaration_accepted' => true])
        ->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');
    $this->getJson('/api/v1/guardian/overview')->assertOk()->assertJsonPath('data.invitations.0.paused', true)->assertJsonPath('data.invitations.0.allowed_actions.accept', false);
    $this->postJson("/api/v1/guardian-links/{$invitation->id}/accept", ['version' => 1])->assertStatus(422)->assertJsonPath('code', 'institute.feature_disabled');
    $this->postJson("/api/v1/guardian-links/{$declinable->id}/decline", ['version' => 1])->assertOk();
    $this->getJson(childPath($verifiedChild))->assertOk();
    $this->postJson("/api/v1/guardian-links/{$verified->id}/revoke", ['version' => 1])->assertOk()->assertJsonPath('data.status', 'revoked');

    expect(GuardianStudentLink::query()->find($invitation->id)->status)->toBe(GuardianLinkStatus::PendingGuardianAcceptance);
    actAs($this, $admin)->getJson(institutePath($institute, '/guardian-links'))->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
});

it('lists an institute in the directory only for purposes whose feature is enabled', function () {
    [$institute] = readyInstitute();
    setFeature($institute, FeatureKey::InstructorOnboarding, false, globalAdmin());
    $search = fn (string $purpose) => collect($this->getJson('/api/v1/institute-directory?'.http_build_query(['q' => 'রূপনগর', 'purpose' => $purpose]))->assertOk()->json('data'))->pluck('id')->all();

    expect($search('instructor'))->toBe([])
        ->and($search('student'))->toBe([$institute->id])
        ->and($search('guardian_link'))->toBe([$institute->id]);

    $this->getJson('/api/v1/institute-directory?q=রূপনগর')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/institute-directory?q=রূপনগর&purpose=everything')->assertStatus(422)->assertJsonValidationErrors('purpose');
    expect((string) Str::of('ok'))->toBe('ok');
});
