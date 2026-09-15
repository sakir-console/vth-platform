<?php

/*
| Real lock contention for guardian and student workflows against
| vth_platform_test, with data committed (CommittedTestData) so a second
| connection can hold row locks or commit competing changes first.
*/

require_once __DIR__.'/../../Helpers/Guardian.php';

use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use Illuminate\Database\ConnectionInterface;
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

function guardianRace(): ConnectionInterface
{
    $race = DB::connection('race');
    $race->beginTransaction();

    return $race;
}

it('serialises invitation acceptance on the child and enforces the guardian limit after a competitor commits', function () {
    [$institute, $admin] = readyInstitute();
    $student = studentMemberOf($institute);

    foreach (['01911111111', '01922222222', '01933333333'] as $index => $phone) {
        guardianLinkFor(guardianUser($phone), $student, $institute, ['is_primary' => $index === 0]);
    }

    $invited = applicantUser('01955555555');
    $competing = guardianUser('01966666666');
    $invitation = guardianLinkFor($invited, $student, $institute, ['status' => GuardianLinkStatus::PendingGuardianAcceptance, 'verified_at' => null, 'linked_by_user_id' => $admin->id]);
    $other = guardianLinkFor($competing, $student, $institute, ['status' => GuardianLinkStatus::PendingGuardianAcceptance, 'verified_at' => null, 'linked_by_user_id' => $admin->id]);

    $race = guardianRace();
    $race->table('users')->where('id', $student->id)->lockForUpdate()->first();

    actAs($this, $invited)->postJson("/api/v1/guardian-links/{$invitation->id}/accept", ['version' => 1])->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->table('guardian_student_links')->where('id', $other->id)->update(['status' => 'verified', 'verified_at' => now(), 'version' => 2, 'updated_at' => now()]);
    $race->commit();

    $this->postJson("/api/v1/guardian-links/{$invitation->id}/accept", ['version' => 1])->assertStatus(422)->assertJsonPath('code', 'guardian_link.guardian_limit_reached');

    expect(GuardianStudentLink::query()->where('student_user_id', $student->id)->where('status', GuardianLinkStatus::Verified)->count())->toBe(4);
});

it('never replaces a first password that a concurrent request set', function () {
    [$institute, $admin] = readyInstitute();
    $guardian = guardianUser();
    [$student, , $application] = approvedChildFor($guardian, $institute, $admin);
    $body = ['current_password' => 'correct horse battery', 'password' => 'rafi learns every day', 'password_confirmation' => 'rafi learns every day'];

    $race = guardianRace();
    $race->table('users')->where('id', $student->id)->lockForUpdate()->first();

    actAs($this, $guardian)->postJson("/api/v1/student-applications/{$application->id}/student-password", $body)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->table('users')->where('id', $student->id)->update(['password' => Hash::make('set by the other request'), 'password_changed_at' => now()]);
    $race->commit();

    $this->postJson("/api/v1/student-applications/{$application->id}/student-password", $body)->assertStatus(409)->assertJsonPath('code', 'student_account.password_unavailable');
    expect(Hash::check('set by the other request', (string) $student->refresh()->password))->toBeTrue();
});

it('keeps one primary guardian when a competing verification is in flight', function () {
    [$institute, $admin] = readyInstitute();
    $student = studentMemberOf($institute, 'sprimary1');
    $first = guardianUser('01955555555');
    $second = guardianUser('01966666666');
    $competing = guardianLinkFor($first, $student, $institute, ['status' => GuardianLinkStatus::PendingVerification, 'verified_at' => null, 'verified_by_user_id' => null]);
    $request = guardianLinkFor($second, $student, $institute, ['status' => GuardianLinkStatus::PendingVerification, 'origin' => 'guardian_request', 'student_user_id' => null, 'requested_student_username' => 'sprimary1', 'verified_at' => null, 'verified_by_user_id' => null]);

    $race = guardianRace();
    $race->table('guardian_student_links')->where('id', $competing->id)->update(['status' => 'verified', 'is_primary' => true, 'verified_at' => now(), 'version' => 2, 'updated_at' => now()]);

    linkDecision(actAs($this, $admin), $institute, $request, 'verify')->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    linkDecision($this, $institute, $request, 'verify')->assertOk()->assertJsonPath('data.is_primary', false);

    expect(GuardianStudentLink::query()->where('student_user_id', $student->id)->where('status', GuardianLinkStatus::Verified)->where('is_primary', true)->count())->toBe(1);
});

it('lets the unresolved-request index stop a duplicate the checks cannot yet see', function () {
    [$institute] = readyInstitute();
    $guardian = guardianUser();
    $body = ['requested_institute_id' => $institute->id, 'student_username' => 'sdupe001', 'relationship' => 'father', 'declaration_accepted' => true];

    $race = guardianRace();
    $race->table('guardian_student_links')->insert([
        'id' => strtolower((string) Str::ulid()),
        'guardian_user_id' => $guardian->id,
        'institute_id' => $institute->id,
        'origin' => 'guardian_request',
        'status' => 'pending_verification',
        'relationship' => 'father',
        'requested_student_username' => 'sdupe001',
        'linked_by_user_id' => $guardian->id,
        'version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    actAs($this, $guardian)->postJson('/api/v1/guardian-links', $body)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    $this->postJson('/api/v1/guardian-links', $body)->assertStatus(422)->assertJsonPath('code', 'guardian_link.duplicate_request');
    expect(GuardianStudentLink::query()->count())->toBe(1);
});
