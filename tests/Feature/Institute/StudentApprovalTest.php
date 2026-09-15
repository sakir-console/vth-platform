<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Identity\StudentUsernames;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Actions\ApproveStudentApplication;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

it('creates a passwordless child account, Student membership and verified primary link in one step', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    $hash = $guardian->password;
    $application = studentApplicationFor($guardian, $institute);

    actAs($this, $admin)->postJson(institutePath($institute, "/student-applications/{$application->id}/approve"), ['version' => 1])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.student.credentials_state', 'not_set');

    $application->refresh();
    $student = User::query()->findOrFail($application->student_user_id);
    $username = UserIdentity::query()->where('user_id', $student->id)->sole();
    $membership = InstituteMembership::query()->where('user_id', $student->id)->with('roles')->sole();
    $link = GuardianStudentLink::query()->sole();

    expect($student->password)->toBeNull()
        ->and($student->display_name)->toBe('রাফি আহমেদ')
        ->and($username->type->value)->toBe('username')
        ->and($username->identifier)->toMatch('/^s[a-hjkmnp-z2-9]{7}$/')
        ->and($membership->roles->pluck('key')->all())->toBe(['student'])
        ->and($membership->source)->toBe('student_application')
        ->and($link->status)->toBe(GuardianLinkStatus::Verified)
        ->and($link->is_primary)->toBeTrue()
        ->and($link->verified_by_user_id)->toBe($admin->id)
        ->and($link->linked_by_user_id)->toBe($guardian->id)
        ->and($guardian->refresh()->password)->toBe($hash)
        ->and(UserIdentity::query()->whereNotNull('verified_at')->count())->toBe(0)
        ->and(AuditLog::query()->where('institute_id', $institute->id)->orderBy('id')->pluck('event')->slice(-5)->values()->all())->toBe([
            'student_application.approved', 'student_account.created', 'institute_membership.created', 'institute_membership.role_assigned', 'guardian_link.verified',
        ]);

    // No password yet: the child cannot sign in.
    app('auth')->forgetGuards();
    $this->withHeaders(browserHeaders())->postJson('/api/v1/auth/session', signInPayload($username->identifier, 'anything at all', 'username'))
        ->assertJsonPath('code', 'auth.invalid_credentials');

    actAs($this, $guardian)->getJson(childPath($student))
        ->assertOk()
        ->assertJsonPath('data.student.credentials_state', 'not_set')
        ->assertJsonPath('data.link.is_primary', true)
        ->assertJsonPath('data.is_last_verified_guardian', true);
});

it('refuses self-review, other institutes and instructors', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $application = studentApplicationFor($admin, $institute);
    $foreign = studentApplicationFor(guardianUser(), $other);
    $teacher = applicantUser('01977777777');
    memberOf($teacher, $institute, RoleKey::Instructor);

    actAs($this, $admin)->postJson(institutePath($institute, "/student-applications/{$application->id}/approve"), ['version' => 1])
        ->assertForbidden()->assertJsonPath('code', 'student_application.self_review_forbidden');
    $this->getJson(institutePath($institute, "/student-applications/{$foreign->id}"))->assertNotFound();
    $this->postJson(institutePath($institute, "/student-applications/{$foreign->id}/approve"), ['version' => 1])->assertNotFound();
    $this->postJson(institutePath($other, "/student-applications/{$foreign->id}/approve"), ['version' => 1])->assertNotFound();

    actAs($this, $teacher)->getJson(institutePath($institute, '/student-applications'))->assertForbidden();
    $this->postJson(institutePath($institute, "/student-applications/{$application->id}/approve"), ['version' => 1])->assertForbidden();

    expect(User::query()->whereHas('identities', fn ($identity) => $identity->where('type', 'username'))->count())->toBe(0);
});

it('re-checks the institute and the reviewer inside the transaction', function () {
    [$institute, $admin] = readyInstitute();
    $application = studentApplicationFor(guardianUser(), $institute);
    $context = instituteContextFor($admin, $institute);
    $institute->forceFill(['status' => InstituteStatus::Suspended])->save();

    try {
        app(ApproveStudentApplication::class)->handle($admin, $context, $application->id, 1, null, null);
        $code = null;
    } catch (RefusedRequest $refused) {
        $code = $refused->errorCode();
    }

    expect($code)->toBe(ApiErrorCode::InstructorApplicationInstituteUnavailable)
        ->and($application->refresh()->status)->toBe(StudentApplicationStatus::PendingInstituteApproval)
        ->and(GuardianStudentLink::query()->count())->toBe(0);
});

it('retries a generated username that collides, and gives up after a bounded number of attempts', function () {
    [$institute, $admin] = readyInstitute();
    studentMemberOf($institute, 'staken22');

    app()->instance(StudentUsernames::class, new class extends StudentUsernames
    {
        private int $calls = 0;

        protected function candidate(): string
        {
            return ++$this->calls === 1 ? 'staken22' : 'sfresh23';
        }
    });

    [$student] = approvedChildFor(guardianUser(), $institute, $admin);
    expect(UserIdentity::query()->where('user_id', $student->id)->value('identifier'))->toBe('sfresh23');

    app()->instance(StudentUsernames::class, new class extends StudentUsernames
    {
        protected function candidate(): string
        {
            return 'staken22';
        }
    });

    $application = studentApplicationFor(guardianUser('01966666666'), $institute);

    actAs($this, $admin)->postJson(institutePath($institute, "/student-applications/{$application->id}/approve"), ['version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    expect($application->refresh()->status)->toBe(StudentApplicationStatus::PendingInstituteApproval)
        ->and(User::query()->where('display_name', 'রাফি আহমেদ')->count())->toBe(1);
});
