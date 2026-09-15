<?php

require_once __DIR__.'/../../Helpers/Institute.php';

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function registrationPayload(array $overrides = []): array
{
    return [
        'display_name' => 'রহিমা খাতুন',
        'phone' => '০১৭১১-২২৩৩৪৪',
        'email' => null,
        'password' => 'a long pass phrase',
        'password_confirmation' => 'a long pass phrase',
        ...completeInstituteFields(),
        ...$overrides,
    ];
}

it('creates an active account and a draft for a new visitor and signs the browser in', function () {
    $response = $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/institute-applications/registrations', registrationPayload(['contact_phone' => '02-9123456']))
        ->assertCreated()
        ->assertJsonPath('data.session_started', true)
        ->assertJsonPath('data.application.status', 'draft')
        ->assertJsonPath('data.application.fields.eiin', '012345')
        ->assertJsonPath('data.application.fields.eiin_verification', 'not_verified')
        ->assertJsonPath('data.application.fields.contact_phone', '+88029123456');

    $identity = UserIdentity::query()->where('type', IdentityType::Phone)->where('identifier', '+8801711223344')->sole();
    $user = User::query()->findOrFail($identity->user_id);

    expect($user->status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeFalse()
        ->and($identity->verified_at)->toBeNull()
        ->and(Hash::check('a long pass phrase', (string) $user->password))->toBeTrue()
        ->and(InstituteApplication::query()->sole()->applicant_user_id)->toBe($user->id)
        ->and($response->getContent())->not->toContain('storage_path');

    $this->assertAuthenticatedAs($user, 'web');

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.memberships', [])
        ->assertJsonPath('data.contexts', [])
        ->assertJsonPath('data.default_context', null)
        ->assertJsonPath('data.applicant.open_applications', 1)
        ->assertJsonPath('data.applicant.can_create_application', true);

    expect(AuditLog::query()->pluck('event')->all())->toBe(['account.self_registered', 'institute_application.created']);
});

it('does not start a session for token clients, which sign in afterwards', function () {
    $this->postJson('/api/v1/institute-applications/registrations', registrationPayload(['phone' => null, 'email' => 'Head@School.example']))
        ->assertCreated()
        ->assertJsonPath('data.session_started', false);

    $this->postJson('/api/v1/auth/tokens', ['identifier' => 'head@school.example', 'password' => 'a long pass phrase', 'device_name' => 'Phone', 'abilities' => ['institute-applications:read']])
        ->assertCreated()
        ->assertJsonPath('data.abilities', ['account:read', 'account:update', 'account:password', 'tokens:manage', 'institute-applications:read']);
});

it('never attaches an application to an existing account with the same phone or email', function () {
    $existing = UserFactory::new()->withIdentity(IdentityType::Phone, '01711223344')->create();
    $hash = $existing->password;

    $this->postJson('/api/v1/institute-applications/registrations', registrationPayload())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors('identifier');

    expect(User::query()->count())->toBe(1)
        ->and(InstituteApplication::query()->count())->toBe(0)
        ->and($existing->refresh()->password)->toBe($hash);
});

it('refuses registration for a signed-in account', function () {
    $this->actingAs(applicantUser())
        ->postJson('/api/v1/institute-applications/registrations', registrationPayload())
        ->assertStatus(409)
        ->assertJsonPath('code', 'auth.already_authenticated');
});

it('validates the new account details', function (array $overrides, string $field) {
    $this->postJson('/api/v1/institute-applications/registrations', registrationPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(User::query()->count())->toBe(0);
})->with([
    'no phone or email' => [['phone' => null, 'email' => null], 'phone'],
    'invalid phone' => [['phone' => '12345'], 'phone'],
    'invalid email' => [['phone' => null, 'email' => 'no-at-sign'], 'email'],
    'password repeats the phone' => [['password' => '01711223344', 'password_confirmation' => '01711223344'], 'password'],
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'unconfirmed password' => [['password_confirmation' => 'something else'], 'password'],
    'missing name' => [['display_name' => ''], 'display_name'],
]);

it('validates institute field formats, but not completeness, for drafts', function (array $overrides, string $field) {
    $this->postJson('/api/v1/institute-applications/registrations', registrationPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'letters in the EIIN' => [['eiin' => '12AB'], 'eiin'],
    'unknown institute type' => [['institute_type' => 'university'], 'institute_type'],
    'phone without a prefix' => [['contact_phone' => '9123456'], 'contact_phone'],
    'district outside the division' => [['division' => 'sylhet', 'district' => 'dhaka'], 'district'],
    'invalid contact email' => [['contact_email' => 'school@'], 'contact_email'],
]);

it('saves a partial draft and keeps an optional EIIN empty when the institute has none', function () {
    $this->postJson('/api/v1/institute-applications/registrations', [
        ...registrationPayload(),
        'institute_type' => null,
        'head_name' => null,
        'has_eiin' => false,
        'eiin' => '৯৮৭৬',
    ])->assertCreated()
        ->assertJsonPath('data.application.fields.has_eiin', false)
        ->assertJsonPath('data.application.fields.eiin', null)
        ->assertJsonPath('data.application.fields.head_name', null);
});

it('keeps the account and the draft in one transaction', function () {
    config(['vth.institutes.max_open_applications' => 0]);

    $this->postJson('/api/v1/institute-applications/registrations', registrationPayload())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'institute_application.limit_reached');

    expect(User::query()->count())->toBe(0)
        ->and(UserIdentity::query()->count())->toBe(0)
        ->and(InstituteApplication::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('rate limits registrations per IP address', function () {
    config(['vth.institutes.registrations_per_hour' => 1]);

    $this->postJson('/api/v1/institute-applications/registrations', registrationPayload())->assertCreated();

    $this->postJson('/api/v1/institute-applications/registrations', registrationPayload(['phone' => '01811223344']))
        ->assertStatus(429)
        ->assertJsonPath('code', 'http.rate_limited');

    expect(InstituteApplication::query()->where('status', ApplicationStatus::Draft)->count())->toBe(1);
});
