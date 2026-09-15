<?php

/*
| Real lock contention against vth_platform_test. Data is committed
| (CommittedTestData) so a second connection, standing in for a concurrent
| request, can hold row locks or commit competing changes. The request under
| test waits at most one second per attempt; ConcurrentTransaction retries,
| then answers 409 resource.conflict without partial records.
*/

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

beforeEach(function () {
    Storage::fake('institute_documents');
    config(['database.connections.race' => config('database.connections.'.config('database.default'))]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
});

afterEach(function () {
    $race = DB::connection('race');

    while ($race->transactionLevel() > 0) {
        $race->rollBack();
    }

    DB::purge('race');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
});

function competitor(): ConnectionInterface
{
    $race = DB::connection('race');
    $race->beginTransaction();

    return $race;
}

it('serialises one person’s applications on their account row', function () {
    [$institute] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $race = competitor();
    $race->table('users')->where('id', $teacher->id)->lockForUpdate()->first();

    $body = ['requested_institute_id' => $institute->id, 'declaration_accepted' => true];

    actAs($this, $teacher)->postJson('/api/v1/instructor-applications', $body)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    expect(InstructorApplication::query()->count())->toBe(0);

    $race->rollBack();
    $this->postJson('/api/v1/instructor-applications', $body)->assertCreated();
});

it('lets the open-application index stop a duplicate that the checks cannot yet see', function () {
    [$institute] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $race = competitor();
    $race->table('instructor_applications')->insert([
        'id' => strtolower((string) Str::ulid()),
        'applicant_user_id' => $teacher->id,
        'institute_id' => $institute->id,
        'origin' => 'self_service',
        'status' => 'pending_institute_approval',
        'submission_count' => 1,
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // The competing insert is not committed: the duplicate check passes and the unique index blocks.
    actAs($this, $teacher)->postJson('/api/v1/instructor-applications', ['requested_institute_id' => $institute->id, 'declaration_accepted' => true])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    $this->postJson('/api/v1/instructor-applications', ['requested_institute_id' => $institute->id, 'declaration_accepted' => true])
        ->assertStatus(422)
        ->assertJsonPath('code', 'instructor_application.duplicate_open');
    expect(InstructorApplication::query()->count())->toBe(1)
        ->and(fn () => instructorApplicationFor($teacher, $institute))->toThrow(UniqueConstraintViolationException::class);
});

it('does not approve while a competing decision holds the application and refuses after it commits', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $application = instructorApplicationFor($teacher, $institute);
    $race = competitor();
    $race->table('instructor_applications')->where('id', $application->id)->lockForUpdate()->first();

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'approve', ['version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');
    expect(InstituteMembership::query()->where('user_id', $teacher->id)->exists())->toBeFalse();

    $race->table('instructor_applications')->where('id', $application->id)->update([
        'status' => 'rejected', 'version' => 2, 'decided_at' => now(), 'decided_by_user_id' => $admin->id, 'updated_at' => now(),
    ]);
    $race->commit();

    decideInstructorApplication($this, $institute, $application, 'approve', ['version' => 1])
        ->assertStatus(409)
        ->assertJsonPath('code', 'instructor_application.invalid_transition')
        ->assertJsonPath('status', 'rejected');
    expect(InstituteMembership::query()->where('user_id', $teacher->id)->exists())->toBeFalse();
});

it('grants the role once when a competing writer created the membership first', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $application = instructorApplicationFor($teacher, $institute);
    $race = competitor();
    $race->table('users')->where('id', $teacher->id)->lockForUpdate()->first();

    decideInstructorApplication(actAs($this, $admin), $institute, $application, 'approve', ['version' => 1])->assertStatus(409);

    $race->table('institute_memberships')->insert([
        'id' => strtolower((string) Str::ulid()),
        'institute_id' => $institute->id,
        'user_id' => $teacher->id,
        'status' => 'active',
        'source' => 'instructor_application',
        'activated_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $race->commit();

    decideInstructorApplication($this, $institute, $application, 'approve', ['version' => 1])->assertOk();

    $membership = InstituteMembership::query()->where('user_id', $teacher->id)->with('roles')->sole();
    expect($membership->roles->pluck('key')->all())->toBe(['instructor'])
        ->and($application->refresh()->status)->toBe(InstructorApplicationStatus::Approved);
});

it('does not reissue while the account is locked, nor after the person chose a password', function () {
    [$institute, $admin] = readyInstitute();
    $membership = InstituteMembership::query()->findOrFail(createInstructorAccount(actAs($this, $admin), $institute)->assertCreated()->json('data.membership.id'));
    $teacher = $membership->user;
    $temporaryHash = $teacher->password;
    $path = institutePath($institute, "/memberships/{$membership->id}/temporary-password");

    $race = competitor();
    $race->table('users')->where('id', $teacher->id)->lockForUpdate()->first();

    $this->postJson($path, ['current_password' => 'correct horse battery'])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    expect($teacher->refresh()->password)->toBe($temporaryHash);

    $race->table('users')->where('id', $teacher->id)->update([
        'password' => Hash::make('chosen by the teacher'),
        'must_change_password' => false,
        'password_changed_at' => now(),
        'temporary_password_expires_at' => null,
    ]);
    $race->commit();

    $this->postJson($path, ['current_password' => 'correct horse battery'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'instructor_account.temporary_password_unavailable');
    expect(Hash::check('chosen by the teacher', (string) $teacher->refresh()->password))->toBeTrue();
});

it('does not reissue while a new relationship is being written, nor after it commits', function () {
    [$institute, $admin] = readyInstitute();
    [$other] = readyInstitute('01822222222', '2002');
    $membership = InstituteMembership::query()->findOrFail(createInstructorAccount(actAs($this, $admin), $institute)->assertCreated()->json('data.membership.id'));
    $teacher = $membership->user;
    $temporaryHash = $teacher->password;
    $path = institutePath($institute, "/memberships/{$membership->id}/temporary-password");

    $race = competitor();
    $race->table('instructor_applications')->insert([
        'id' => strtolower((string) Str::ulid()),
        'applicant_user_id' => $teacher->id,
        'institute_id' => $other->id,
        'origin' => 'self_service',
        'status' => 'pending_institute_approval',
        'submission_count' => 1,
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->postJson($path, ['current_password' => 'correct horse battery'])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    $this->postJson($path, ['current_password' => 'correct horse battery'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'instructor_account.temporary_password_unavailable');
    expect($teacher->refresh()->password)->toBe($temporaryHash);
});

it('does not create an instructor account while the institute is locked, nor after it is suspended', function () {
    [$institute, $admin] = readyInstitute();
    $race = competitor();
    $race->table('institutes')->where('id', $institute->id)->lockForUpdate()->first();

    createInstructorAccount(actAs($this, $admin), $institute)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');
    expect(DB::table('user_identities')->where('identifier', '+8801922222222')->exists())->toBeFalse();

    $race->table('institutes')->where('id', $institute->id)->update(['status' => 'suspended', 'updated_at' => now()]);
    $race->commit();

    createInstructorAccount($this, $institute)->assertForbidden()->assertJsonPath('code', 'institute.membership_inactive');
    expect(DB::table('user_identities')->where('identifier', '+8801922222222')->exists())->toBeFalse();
});
