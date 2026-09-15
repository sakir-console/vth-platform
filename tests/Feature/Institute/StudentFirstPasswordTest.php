<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\StudentApplication;
use App\Support\Audit\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function setChildPassword(TestCase $test, StudentApplication $application, string $password = 'rafi learns every day', ?string $current = null): TestResponse
{
    return $test->postJson("/api/v1/student-applications/{$application->id}/student-password", [
        'current_password' => $current ?? UserFactory::PASSWORD,
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

it('lets the verified applying guardian set the child’s first password once', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    [$student, , $application] = approvedChildFor($guardian, $institute, $admin);
    $username = UserIdentity::query()->where('user_id', $student->id)->value('identifier');

    setChildPassword(actAs($this, $guardian), $application)
        ->assertOk()
        ->assertJsonPath('data.student.credentials_state', 'set')
        ->assertJsonPath('data.allowed_actions.set_student_password', false);

    $hash = $student->refresh()->password;
    expect(Hash::check('rafi learns every day', (string) $hash))->toBeTrue()
        ->and($student->must_change_password)->toBeFalse()
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain('rafi learns every day');

    setChildPassword($this, $application, 'another pass phrase here')
        ->assertStatus(409)
        ->assertJsonPath('code', 'student_account.password_unavailable');
    expect($student->refresh()->password)->toBe($hash);

    app('auth')->forgetGuards();
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload($username, 'rafi learns every day', 'username'))->assertNoContent();
});

it('refuses wrong confirmation, other accounts, unverified links and weak passwords', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    [$student, $link, $application] = approvedChildFor($guardian, $institute, $admin);
    $username = UserIdentity::query()->where('user_id', $student->id)->value('identifier');

    setChildPassword(actAs($this, $guardian), $application, current: 'not my password')->assertStatus(422)->assertJsonPath('code', 'auth.current_password_incorrect');
    setChildPassword($this, $application, $username)->assertStatus(422)->assertJsonValidationErrors('password');

    setChildPassword(actAs($this, guardianUser('01966666666')), $application)->assertNotFound();
    setChildPassword(actAs($this, $admin), $application)->assertNotFound();

    $link->forceFill(['status' => GuardianLinkStatus::Revoked, 'revoked_at' => now()])->save();
    setChildPassword(actAs($this, $guardian), $application)->assertForbidden()->assertJsonPath('code', 'guardian_link.inactive');

    expect($student->refresh()->password)->toBeNull();
});

it('refuses an application that is not approved', function () {
    [$institute] = readyInstitute();
    $guardian = guardianUser();
    $application = studentApplicationFor($guardian, $institute);

    setChildPassword(actAs($this, $guardian), $application)->assertStatus(409)->assertJsonPath('code', 'student_application.invalid_transition');
});
