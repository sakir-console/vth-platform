<?php

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

/**
 * @param  array<string, mixed>  $overrides
 */
function applyToTeach(TestCase $test, Institute $institute, array $overrides = []): TestResponse
{
    return $test->postJson('/api/v1/instructor-applications', [
        'requested_institute_id' => $institute->id,
        'designation' => 'সহকারী শিক্ষক',
        'declaration_accepted' => true,
        ...$overrides,
    ]);
}

it('lets an existing account apply without changing its credentials or identifiers', function () {
    [$institute] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $hash = $teacher->password;
    $users = User::query()->count();

    applyToTeach(actAs($this, $teacher), $institute)
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_institute_approval')
        ->assertJsonPath('data.institute.name', 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়');

    expect($teacher->refresh()->password)->toBe($hash)
        ->and($teacher->identities()->count())->toBe(1)
        ->and(User::query()->count())->toBe($users);
});

it('allows three open applications and one open application per institute', function () {
    $teacher = applicantUser('01955555555');
    $institutes = collect([['01811111111', '1001'], ['01822222222', '1002'], ['01833333333', '1003'], ['01844444444', '1004']])
        ->map(fn (array $admin) => readyInstitute($admin[0], $admin[1])[0]);

    actAs($this, $teacher);
    applyToTeach($this, $institutes[0])->assertCreated();
    applyToTeach($this, $institutes[0])->assertStatus(422)->assertJsonPath('code', 'instructor_application.duplicate_open');
    applyToTeach($this, $institutes[1])->assertCreated();
    applyToTeach($this, $institutes[2])->assertCreated();
    applyToTeach($this, $institutes[3])
        ->assertStatus(422)
        ->assertJsonPath('code', 'instructor_application.limit_reached')
        ->assertJsonPath('max_open_applications', 3);

    $this->getJson('/api/v1/me')->assertJsonPath('data.instructor_applicant.can_apply', false);

    $first = InstructorApplication::query()->where('institute_id', $institutes[0]->id)->sole();
    $this->postJson("/api/v1/instructor-applications/{$first->id}/withdraw", ['version' => 1])->assertOk()->assertJsonPath('data.status', 'withdrawn');

    applyToTeach($this, $institutes[0])->assertCreated();
});

it('refuses a person who is already an instructor or whose membership is not active', function () {
    [$institute] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $teacher = applicantUser('01955555555');
    memberOf($teacher, $institute, RoleKey::Instructor);
    memberOf($teacher, $other, RoleKey::Instructor, MembershipStatus::Revoked);

    actAs($this, $teacher);
    applyToTeach($this, $institute)->assertStatus(422)->assertJsonPath('code', 'instructor_application.already_instructor');
    applyToTeach($this, $other)->assertStatus(422)->assertJsonPath('code', 'instructor_application.membership_unavailable');

    expect(InstructorApplication::query()->count())->toBe(0);
});

it('shows the applicant only the visible message and accepts a resubmission', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $application = instructorApplicationFor($teacher, $institute);
    $path = "/api/v1/instructor-applications/{$application->id}";

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'request-information', [
        'version' => 1,
        'message' => 'আপনার পদবির প্রমাণ দিন।',
        'internal_note' => 'Checked with the head teacher.',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'more_information_required')
        ->assertJsonPath('data.history.0.internal_note', 'Checked with the head teacher.');

    actAs($this, $teacher)->getJson($path)
        ->assertOk()
        ->assertJsonPath('data.feedback.note', 'আপনার পদবির প্রমাণ দিন।')
        ->assertJsonPath('data.allowed_actions', ['resubmit' => true, 'withdraw' => true])
        ->assertDontSee('Checked with the head teacher.');

    $answer = 'পদবির চিঠি প্রধান শিক্ষকের কাছে জমা আছে।';

    $this->postJson("{$path}/resubmit", ['version' => 2, 'response_note' => 'ছোট', 'declaration_accepted' => true])
        ->assertStatus(422)
        ->assertJsonValidationErrors('response_note');
    $this->postJson("{$path}/resubmit", ['version' => 1, 'response_note' => $answer, 'declaration_accepted' => true])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict')
        ->assertJsonPath('version', 2);
    $this->postJson("{$path}/resubmit", ['version' => 2, 'response_note' => $answer, 'designation' => 'সিনিয়র শিক্ষক', 'declaration_accepted' => true])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_institute_approval')
        ->assertJsonPath('data.designation', 'সিনিয়র শিক্ষক')
        ->assertJsonPath('data.submission_count', 2)
        ->assertJsonPath('data.history.1.note', $answer);
});

it('rejects without deactivating the account, ending access or touching other memberships', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $teacher = applicantUser('01955555555');
    $membership = memberOf($teacher, $other, RoleKey::Instructor);
    $application = instructorApplicationFor($teacher, $institute);
    $token = issueTokenFor($this, '01955555555', ['instructor-applications:read']);

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'reject', [
        'version' => 1,
        'reason' => 'এই শিক্ষাবর্ষে নতুন শিক্ষক নেওয়া হচ্ছে না।',
        'internal_note' => 'Budget freeze',
    ])->assertOk()->assertJsonPath('data.status', 'rejected');

    expect($teacher->refresh()->status)->toBe(AccountStatus::Active)
        ->and($teacher->tokens()->count())->toBe(1)
        ->and($membership->refresh()->status)->toBe(MembershipStatus::Active);

    // A rejected person may apply again.
    applyToTeach(actAs($this, $teacher), $institute)->assertCreated();

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson("/api/v1/instructor-applications/{$application->id}")
        ->assertOk()
        ->assertJsonPath('data.feedback.note', 'এই শিক্ষাবর্ষে নতুন শিক্ষক নেওয়া হচ্ছে না।')
        ->assertDontSee('Budget freeze');
    $this->withToken($token)->getJson(institutePath($other, '/instructor-workspace'))->assertForbidden();
});

it('keeps decided and withdrawn applications final', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $withdrawn = instructorApplicationFor($teacher, $institute, ['status' => InstructorApplicationStatus::Withdrawn, 'withdrawn_at' => now()]);

    actAs($this, $teacher)
        ->postJson("/api/v1/instructor-applications/{$withdrawn->id}/resubmit", ['version' => 1, 'response_note' => 'আবার বিবেচনা করুন।', 'declaration_accepted' => true])
        ->assertStatus(409)
        ->assertJsonPath('code', 'instructor_application.invalid_transition')
        ->assertJsonPath('status', 'withdrawn');

    decideInstructorApplication(actAs($this, $admin), $institute, $withdrawn, 'approve', ['version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'instructor_application.invalid_transition');
    decideInstructorApplication($this, $institute, $withdrawn, 'reject', ['version' => 1, 'reason' => 'এটি আর চলমান নেই।'])
        ->assertStatus(409);
});

it('answers 404 for another person’s application', function () {
    [$institute] = readyInstitute();
    $application = instructorApplicationFor(applicantUser('01955555555'), $institute);

    actAs($this, applicantUser('01966666666'));
    $this->getJson("/api/v1/instructor-applications/{$application->id}")->assertNotFound();
    $this->postJson("/api/v1/instructor-applications/{$application->id}/withdraw", ['version' => 1])->assertNotFound();
    $this->postJson("/api/v1/instructor-applications/{$application->id}/resubmit", ['version' => 1, 'response_note' => 'অন্যের আবেদন।', 'declaration_accepted' => true])->assertNotFound();

    expect($application->refresh()->status)->toBe(InstructorApplicationStatus::PendingInstituteApproval);
});

it('never lets an Institute Admin decide their own application; another admin adds the role to the existing membership', function () {
    [$institute, $admin] = readyInstitute();
    $secondAdmin = applicantUser('01822222222');
    memberOf($secondAdmin, $institute, RoleKey::InstituteAdmin);

    applyToTeach(actAs($this, $admin), $institute)->assertCreated();
    $application = InstructorApplication::query()->sole();

    decideInstructorApplication($this, $institute, $application, 'approve', ['version' => 1])
        ->assertForbidden()
        ->assertJsonPath('code', 'instructor_application.self_review_forbidden');
    $this->getJson(institutePath($institute, "/instructor-applications/{$application->id}"))
        ->assertOk()
        ->assertJsonPath('data.own_application', true)
        ->assertJsonPath('data.allowed_actions', ['request_information' => false, 'approve' => false, 'reject' => false]);

    decideInstructorApplication(actAs($this, $secondAdmin), $institute, $application, 'approve', ['version' => 1])->assertOk();

    $membership = InstituteMembership::query()->where('user_id', $admin->id)->with('roles')->sole();

    expect($membership->roles->pluck('key')->sort()->values()->all())->toBe(['institute_admin', 'instructor'])
        ->and($application->refresh()->membership_id)->toBe($membership->id);
});
