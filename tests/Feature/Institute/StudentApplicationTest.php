<?php

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\AccountRoleAssignment;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\StudentApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

it('lets children who share a name apply, for the same or different guardians', function () {
    [$institute] = readyInstitute();
    $first = guardianUser('01955555555');
    $second = guardianUser('01966666666');

    applyForChild(actAs($this, $first), $institute)->assertCreated();
    applyForChild($this, $institute)->assertCreated();
    applyForChild(actAs($this, $second), $institute, ['student_display_name' => '  রাফি   আহমেদ '])->assertCreated();

    expect(StudentApplication::query()->where('student_name_key', StudentApplication::nameKey('রাফি আহমেদ'))->count())->toBe(3);
});

it('returns the same application for an accidental repeat submission', function () {
    [$institute] = readyInstitute();
    $key = (string) Str::uuid();

    $first = applyForChild(actAs($this, guardianUser()), $institute, ['submission_key' => $key])->assertCreated()->assertHeader('Idempotent-Replayed', 'false');
    applyForChild($this, $institute, ['submission_key' => $key])
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect(StudentApplication::query()->count())->toBe(1);
});

it('allows five open applications per guardian', function () {
    [$institute] = readyInstitute();
    actAs($this, guardianUser());

    foreach (range(1, 5) as $child) {
        applyForChild($this, $institute, ['student_display_name' => "শিশু {$child}"])->assertCreated();
    }

    applyForChild($this, $institute, ['student_display_name' => 'শিশু ৬'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'student_application.limit_reached')
        ->assertJsonPath('max_open_student_applications', 5);
});

it('refuses applications from a student account', function () {
    [$institute] = readyInstitute();
    $student = studentMemberOf($institute);

    applyForChild(actAs($this, $student), $institute)->assertStatus(422)->assertJsonPath('code', 'guardian.account_ineligible');

    expect(AccountRoleAssignment::query()->where('user_id', $student->id)->exists())->toBeFalse();
});

it('keeps other roles when an Institute Admin becomes a guardian by applying elsewhere', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $hash = $admin->password;

    applyForChild(actAs($this, $admin), $other)->assertCreated();

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.contexts.0.roles', [RoleKey::InstituteAdmin->value])
        ->assertJsonPath('data.contexts.1', ['type' => 'guardian', 'key' => 'guardian'])
        ->assertJsonPath('data.roles.1', ['key' => 'guardian', 'scope' => 'account']);

    expect($admin->refresh()->password)->toBe($hash);
    $this->getJson(institutePath($institute))->assertOk();
});

it('shows the guardian only visible messages, accepts corrections on resubmission and keeps other guardians out', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    $application = studentApplicationFor($guardian, $institute);
    $path = "/api/v1/student-applications/{$application->id}";

    actAs($this, $admin)->postJson(institutePath($institute, "/student-applications/{$application->id}/request-information"), [
        'version' => 1, 'message' => 'শিশুর পুরো নাম লিখুন।', 'internal_note' => 'Check with class teacher.',
    ])->assertOk()->assertJsonPath('data.status', 'more_information_required');

    actAs($this, guardianUser('01977777777'))->getJson($path)->assertNotFound();

    actAs($this, $guardian)->getJson($path)
        ->assertOk()
        ->assertJsonPath('data.feedback.note', 'শিশুর পুরো নাম লিখুন।')
        ->assertJsonPath('data.student', null)
        ->assertDontSee('Check with class teacher.');

    $this->postJson("{$path}/resubmit", ['version' => 2, 'response_note' => 'পুরো নাম দিয়েছি।', 'student_display_name' => 'রাফি আহমেদ চৌধুরী', 'declaration_accepted' => true])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_institute_approval')
        ->assertJsonPath('data.student_display_name', 'রাফি আহমেদ চৌধুরী');

    $this->postJson("{$path}/withdraw", ['version' => 3])->assertOk()->assertJsonPath('data.status', 'withdrawn');
    expect($application->refresh()->status)->toBe(StudentApplicationStatus::Withdrawn);
});

it('warns reviewers about same-name children without refusing', function () {
    [$institute, $admin] = readyInstitute();
    $application = studentApplicationFor(guardianUser('01955555555'), $institute);
    studentApplicationFor(guardianUser('01966666666'), $institute, ['student_display_name' => 'রাফি  আহমেদ']);
    studentMemberOf($institute, 'srafi001', ['display_name' => 'রাফি আহমেদ']);

    actAs($this, $admin)->getJson(institutePath($institute, "/student-applications/{$application->id}"))
        ->assertOk()
        ->assertJsonCount(1, 'data.possible_duplicates.same_name_applications')
        ->assertJsonPath('data.possible_duplicates.same_name_applications.0.same_guardian', false)
        ->assertJsonPath('data.possible_duplicates.same_name_students', 1)
        ->assertJsonPath('data.allowed_actions.approve', true);

    $this->getJson(institutePath($institute, '/student-applications'))
        ->assertOk()
        ->assertJsonPath('data.0.applicant.identities.0.value', '+880 19•• •••• 55')
        ->assertDontSee('+8801955555555');
});

it('refuses prohibited fields', function (string $field) {
    [$institute] = readyInstitute();

    applyForChild(actAs($this, guardianUser()), $institute, [$field => 'x'])->assertStatus(422)->assertJsonValidationErrors($field);
})->with(['status', 'institute_id', 'student_user_id', 'password', 'username', 'role']);
