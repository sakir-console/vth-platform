<?php

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\InstructorApplicationOrigin;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

it('creates an account with a one-time temporary password, an approved record, a membership and the Instructor role', function () {
    [$institute, $admin] = readyInstitute();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.json_encode($event->context);
    });

    $response = createInstructorAccount(actAs($this, $admin), $institute)
        ->assertCreated()
        ->assertJsonPath('data.membership.roles', ['instructor'])
        ->assertJsonPath('data.application.origin', 'institute_admin')
        ->assertJsonPath('data.application.status', 'approved')
        ->assertJsonPath('data.application.declaration_accepted_at', null);
    $password = (string) $response->json('data.credentials.temporary_password');

    expect($password)->toHaveLength(16)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(abs(Carbon::parse($response->json('data.credentials.expires_at'))->diffInMinutes(now()->addHours(72))))->toBeLessThan(2);

    $user = UserIdentity::query()->where('identifier', '+8801922222222')->sole()->user;
    $application = InstructorApplication::query()->sole();
    $membership = InstituteMembership::query()->where('user_id', $user->id)->with('roles')->sole();

    expect($user->status)->toBe(AccountStatus::Active)
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->password_changed_at)->toBeNull()
        ->and(Hash::check($password, (string) $user->password))->toBeTrue()
        ->and($user->identities()->whereNotNull('verified_at')->count())->toBe(0)
        ->and($application->origin)->toBe(InstructorApplicationOrigin::InstituteAdmin)
        ->and($application->status)->toBe(InstructorApplicationStatus::Approved)
        ->and($application->declaration_accepted_at)->toBeNull()
        ->and($application->applicant_message)->toBeNull()
        ->and($application->submission_count)->toBe(0)
        ->and($application->first_submitted_at)->toBeNull()
        ->and($application->created_by_user_id)->toBe($admin->id)
        ->and($application->membership_id)->toBe($membership->id)
        ->and($membership->source)->toBe('institute_admin')
        ->and($membership->roles->pluck('key')->all())->toBe(['instructor']);

    expect(AuditLog::query()->where('institute_id', $institute->id)->orderBy('id')->pluck('event')->slice(-4)->values()->all())->toBe([
        'account.created_by_institute_admin',
        'instructor_application.created_by_institute_admin',
        'institute_membership.created',
        'institute_membership.role_assigned',
    ]);

    // The plain password is never stored or logged.
    $stored = json_encode([
        AuditLog::query()->get()->toArray(),
        DB::table('instructor_application_status_histories')->get(),
        DB::table('users')->get(),
        DB::table('sessions')->get(),
        DB::table('login_histories')->get(),
    ]);
    $logFile = storage_path('logs/laravel.log');

    expect($stored)->not->toContain($password)
        ->and(implode("\n", $logged))->not->toContain($password)
        ->and(is_file($logFile) ? (string) file_get_contents($logFile) : '')->not->toContain($password);
});

it('requires the new instructor to replace the temporary password before using the panel', function () {
    [$institute, $admin] = readyInstitute();
    $password = (string) createInstructorAccount(actAs($this, $admin), $institute)->json('data.credentials.temporary_password');

    app('auth')->forgetGuards();
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload('01922222222', $password))->assertSuccessful();

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.account.must_change_password', true);
    $this->getJson(institutePath($institute, '/instructor-workspace'))
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.password_change_required');

    $this->putJson('/api/v1/me/password', ['current_password' => $password, 'password' => $password, 'password_confirmation' => $password])
        ->assertStatus(422)
        ->assertJsonValidationErrors('password');
    $this->putJson('/api/v1/me/password', ['current_password' => $password, 'password' => 'my own teaching pass phrase', 'password_confirmation' => 'my own teaching pass phrase'])
        ->assertOk();

    $this->getJson(institutePath($institute, '/instructor-workspace'))
        ->assertOk()
        ->assertJsonPath('data.approval.origin', 'institute_admin')
        ->assertJsonPath('data.professional.designation', 'সহকারী শিক্ষক');
});

it('refuses an expired temporary password at sign-in', function () {
    [$institute, $admin] = readyInstitute();
    $password = (string) createInstructorAccount(actAs($this, $admin), $institute)->json('data.credentials.temporary_password');

    $this->travel(73)->hours();
    app('auth')->forgetGuards();

    $this->withHeaders(browserHeaders())
        ->postJson('/api/v1/auth/session', signInPayload('01922222222', $password))
        ->assertJsonPath('code', 'auth.temporary_password_expired');
});

it('never elevates, attaches or resets an existing account whose identifier the admin supplies', function (Closure $existing) {
    [$institute, $admin] = readyInstitute();
    [$target, $identifiers] = $existing();
    $target->createToken('Phone');

    $snapshot = fn (): array => [
        User::query()->whereKey($target->id)->first(['password', 'status', 'must_change_password', 'password_changed_at', 'temporary_password_expires_at'])->toArray(),
        UserIdentity::query()->where('user_id', $target->id)->orderBy('id')->get(['type', 'identifier', 'verified_at'])->toArray(),
        $target->tokens()->count(),
        InstituteMembership::query()->where('user_id', $target->id)->with('roles')->get()->map(fn (InstituteMembership $membership) => [$membership->institute_id, $membership->status->value, $membership->roles->pluck('key')->all()])->all(),
        PlatformRoleAssignment::query()->where('user_id', $target->id)->count(),
    ];
    $before = $snapshot();
    $users = User::query()->count();
    $memberships = InstituteMembership::query()->count();

    createInstructorAccount(actAs($this, $admin), $institute, ['phone' => null, ...$identifiers])
        ->assertStatus(422)
        ->assertJsonValidationErrors('identifier');

    expect($snapshot())->toEqual($before)
        ->and(User::query()->count())->toBe($users)
        ->and(InstituteMembership::query()->count())->toBe($memberships)
        ->and(InstructorApplication::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', 'instructor_account.creation_refused')->sole()->properties)->toBe(['identity_types' => array_keys(array_filter($identifiers))]);
})->with([
    'the Global Admin’s email' => [fn () => [globalAdmin('platform@example.com'), ['email' => 'platform@example.com']]],
    'another institute’s admin phone' => [fn () => [readyInstitute('01833333333', '3003')[1], ['phone' => '01833333333']]],
    'a self-registered person’s phone' => [fn () => [applicantUser('01922222222'), ['phone' => '01922222222']]],
    'a new phone with an existing email' => [fn () => [UserFactory::new()->withIdentity(IdentityType::Email, 'teacher@example.com')->create(), ['phone' => '01977777777', 'email' => 'teacher@example.com']]],
]);

it('requires the admin’s own password and limits wrong attempts', function () {
    [$institute, $admin] = readyInstitute();
    $users = User::query()->count();
    actAs($this, $admin);

    foreach (range(1, 5) as $attempt) {
        createInstructorAccount($this, $institute, ['current_password' => 'not my password'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'auth.current_password_incorrect');
    }

    createInstructorAccount($this, $institute)->assertStatus(429);

    expect(User::query()->count())->toBe($users);
});

it('refuses supplied passwords, roles and access fields', function (string $field) {
    [$institute, $admin] = readyInstitute();

    createInstructorAccount(actAs($this, $admin), $institute, [$field => 'institute_admin'])
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);

    expect(InstructorApplication::query()->count())->toBe(0);
})->with(['password', 'password_confirmation', 'temporary_password', 'role', 'roles', 'institute_id', 'membership_id', 'must_change_password', 'status']);

it('lets only Institute Admins of the institute in the path create instructors', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $teacher = applicantUser('01955555555');
    memberOf($teacher, $institute, RoleKey::Instructor);

    createInstructorAccount(actAs($this, $admin), $other)->assertNotFound();
    createInstructorAccount(actAs($this, $teacher), $institute)->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    createInstructorAccount(actAs($this, globalAdmin('platform@example.com')), $institute)->assertNotFound();

    expect(UserIdentity::query()->where('identifier', '+8801922222222')->exists())->toBeFalse();
});

it('treats token abilities as a ceiling, never as permission', function () {
    [$institute] = readyInstitute();
    $teacher = applicantUser('01955555555');
    memberOf($teacher, $institute, RoleKey::Instructor);

    $readOnly = issueTokenFor($this, '01811111111', ['institute:read']);
    $write = issueTokenFor($this, '01811111111', ['institute:read', 'institute:write']);
    $teacherToken = issueTokenFor($this, '01955555555', ['institute:read', 'institute:write']);

    app('auth')->forgetGuards();
    $this->withToken($readOnly)->postJson(institutePath($institute, '/instructors'), instructorAccountPayload())->assertForbidden();

    app('auth')->forgetGuards();
    $this->withToken($teacherToken)->postJson(institutePath($institute, '/instructors'), instructorAccountPayload())->assertForbidden();
    $this->withToken($teacherToken)->getJson(institutePath($institute, '/instructor-workspace'))->assertOk();

    app('auth')->forgetGuards();
    $this->withToken($write)->postJson(institutePath($institute, '/instructors'), instructorAccountPayload())->assertCreated();
});
