<?php

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function instructorRegistration(string $instituteId, array $overrides = []): array
{
    return [
        'display_name' => 'নাসরিন আক্তার',
        'phone' => '01955555555',
        'email' => null,
        'password' => 'a long pass phrase for teaching',
        'password_confirmation' => 'a long pass phrase for teaching',
        'requested_institute_id' => $instituteId,
        'designation' => 'সহকারী শিক্ষক',
        'applicant_message' => 'আমি গণিত পড়াই।',
        'declaration_accepted' => true,
        ...$overrides,
    ];
}

it('creates an active account and a pending application and signs the person in', function () {
    [$institute] = readyInstitute();

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/instructor-applications/registrations', instructorRegistration($institute->id))
        ->assertCreated()
        ->assertJsonPath('data.session_started', true)
        ->assertJsonPath('data.application.status', 'pending_institute_approval')
        ->assertJsonPath('data.application.origin', 'self_service')
        ->assertJsonPath('data.application.institute.id', $institute->id)
        ->assertJsonPath('data.application.allowed_actions', ['resubmit' => false, 'withdraw' => true]);

    $user = UserIdentity::query()->where('identifier', '+8801955555555')->sole()->user;
    $application = InstructorApplication::query()->sole();

    expect($user->status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->identities()->whereNotNull('verified_at')->count())->toBe(0)
        ->and($application->applicant_user_id)->toBe($user->id)
        ->and($application->declaration_accepted_at)->not->toBeNull()
        ->and(InstituteMembership::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('actor_user_id', $user->id)->orderBy('id')->pluck('event')->all())
        ->toBe(['account.self_registered', 'instructor_application.submitted']);

    $this->assertAuthenticatedAs($user, 'web');
});

it('gives the applicant no institute access before approval', function () {
    [$institute] = readyInstitute();

    $this->withHeaders(browserHeaders())->postJson('/api/v1/instructor-applications/registrations', instructorRegistration($institute->id))->assertCreated();

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.contexts', [])
        ->assertJsonPath('data.roles', [])
        ->assertJsonPath('data.permissions', [])
        ->assertJsonPath('data.instructor_applicant', ['applications' => 1, 'open_applications' => 1, 'max_open_applications' => 3, 'can_apply' => true]);

    $this->getJson('/api/v1/instructor-applications')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson(institutePath($institute))->assertNotFound();
    $this->getJson(institutePath($institute, '/instructor-workspace'))->assertNotFound();
    $this->getJson(institutePath($institute, '/instructor-applications'))->assertNotFound();
});

it('refuses an identifier that belongs to an account without touching that account', function (array $identifiers) {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $emailOwner = UserFactory::new()->withIdentity(IdentityType::Email, 'teacher@example.com')->create();
    $before = User::query()->orderBy('id')->get(['id', 'password', 'status', 'must_change_password'])->toArray();
    $identities = UserIdentity::query()->count();

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/instructor-applications/registrations', instructorRegistration($institute->id, $identifiers))
        ->assertStatus(422)
        ->assertJsonValidationErrors('identifier');

    expect(User::query()->orderBy('id')->get(['id', 'password', 'status', 'must_change_password'])->toArray())->toBe($before)
        ->and(UserIdentity::query()->count())->toBe($identities)
        ->and(InstructorApplication::query()->count())->toBe(0)
        ->and(InstituteMembership::query()->whereIn('user_id', [$teacher->id, $emailOwner->id])->exists())->toBeFalse()
        ->and(InstituteMembership::query()->where('user_id', $admin->id)->count())->toBe(1);

    $this->assertGuest('web');
})->with([
    'an existing phone' => [['phone' => '01955555555']],
    'a new phone with an existing email' => [['phone' => '01966666666', 'email' => 'teacher@example.com']],
    'the Institute Admin’s phone' => [['phone' => '01811111111']],
]);

it('refuses registration while signed in', function () {
    [$institute] = readyInstitute();

    actAs($this, applicantUser('01955555555'))
        ->postJson('/api/v1/instructor-applications/registrations', instructorRegistration($institute->id, ['phone' => '01966666666']))
        ->assertStatus(409)
        ->assertJsonPath('code', 'auth.already_authenticated');
});

it('refuses an institute that does not accept instructors and creates no account', function (Closure $target) {
    $instituteId = $target();
    $users = User::query()->count();

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/instructor-applications/registrations', instructorRegistration($instituteId))
        ->assertStatus(422)
        ->assertJsonValidationErrors('requested_institute_id');

    expect(User::query()->count())->toBe($users)
        ->and(InstructorApplication::query()->count())->toBe(0);
})->with([
    'an unknown institute' => [fn () => strtolower((string) Str::ulid())],
    'setup not confirmed' => [function () {
        [$institute] = readyInstitute();
        $institute->forceFill(['setup_completed_at' => null])->save();

        return $institute->id;
    }],
    'a suspended institute' => [function () {
        [$institute] = readyInstitute();
        $institute->forceFill(['status' => InstituteStatus::Suspended])->save();

        return $institute->id;
    }],
    'a deleted institute' => [function () {
        [$institute] = readyInstitute();
        $institute->delete();

        return $institute->id;
    }],
]);

it('refuses access, ownership and status fields', function (string $field) {
    [$institute] = readyInstitute();

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/instructor-applications/registrations', instructorRegistration($institute->id, [$field => 'instructor']))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);

    expect(InstructorApplication::query()->count())->toBe(0);
})->with(['role', 'roles', 'permissions', 'institute_id', 'membership_id', 'status', 'origin', 'must_change_password']);

it('requires the declaration', function () {
    [$institute] = readyInstitute();

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/instructor-applications/registrations', instructorRegistration($institute->id, ['declaration_accepted' => false]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('declaration_accepted');
});
