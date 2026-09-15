<?php

/*
| Real lock contention for feature settings and delegated grants against
| vth_platform_test, with committed data (CommittedTestData) so a second
| connection can hold row locks or commit competing changes first.
*/

require_once __DIR__.'/../../Helpers/Features.php';

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\Permission;
use App\Modules\Institute\Models\InstituteFeatureState;
use App\Modules\Institute\Models\MembershipPermissionGrant;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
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

function featureRace(): ConnectionInterface
{
    $race = DB::connection('race');
    $race->beginTransaction();

    return $race;
}

function raceFeatureRow(ConnectionInterface $race, string $instituteId, string $feature, string $userId): void
{
    $race->table('institutes')->where('id', $instituteId)->lockForUpdate()->first();
    $race->table('institute_feature_states')->insert([
        'id' => strtolower((string) Str::ulid()), 'institute_id' => $instituteId, 'feature_key' => $feature, 'enabled' => false,
        'reason' => 'Disabled by a competing request.', 'changed_by_user_id' => $userId, 'changed_at' => now(), 'version' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('lets only one of two concurrent first feature updates win, and the other sees the new version', function () {
    [$institute] = readyInstitute();
    $global = globalAdmin();
    $race = featureRace();
    raceFeatureRow($race, $institute->id, 'guardian_links', $global->id);

    $body = ['enabled' => false, 'version' => 0, 'reason' => 'Disabled by the second request.'];
    actAs($this, $global)->putJson("/api/v1/admin/institutes/{$institute->id}/features/guardian_links", $body)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    $this->putJson("/api/v1/admin/institutes/{$institute->id}/features/guardian_links", $body)->assertStatus(409)->assertJsonPath('version', 1);
    expect(InstituteFeatureState::query()->count())->toBe(1);
});

it('never lets two saves starting from the same empty grant set overwrite each other', function () {
    [$institute, $admin] = readyInstitute();
    [, $membership] = instructorMember($institute);
    $race = featureRace();
    $race->table('institute_memberships')->where('id', $membership->id)->lockForUpdate()->first();
    $race->table('membership_permission_grants')->insert([
        'id' => strtolower((string) Str::ulid()), 'membership_id' => $membership->id,
        'permission_id' => Permission::query()->where('key', PermissionKey::InstituteProfileView->value)->value('id'),
        'granted_by_user_id' => $admin->id, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $body = ['revision' => hash('sha256', '[]'), 'changes' => ['institute.instructor_applications.view' => true]];
    actAs($this, $admin)->patchJson(institutePath($institute, "/memberships/{$membership->id}/permissions"), $body)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    $race->commit();

    $conflict = $this->patchJson(institutePath($institute, "/memberships/{$membership->id}/permissions"), $body)->assertStatus(409);
    expect($conflict->json('revision'))->not->toBe(hash('sha256', '[]'))
        ->and(MembershipPermissionGrant::query()->count())->toBe(1);
});

it('refuses a delegated write once a concurrent feature disable commits', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    grantPermission($membership, PermissionKey::InstituteInstructorApplicationsRequestInformation, $admin);
    $application = instructorApplicationFor(applicantUser('01955555555'), $institute);
    $body = ['version' => 1, 'message' => 'অনুগ্রহ করে আরও তথ্য দিন।'];
    $race = featureRace();
    raceFeatureRow($race, $institute->id, 'instructor_onboarding', globalAdmin()->id);

    actAs($this, $teacher)->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), $body)->assertStatus(409);

    $race->commit();

    $this->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), $body)->assertForbidden()->assertJsonPath('code', 'institute.feature_disabled');
    expect($application->refresh()->version)->toBe(1);
});

it('refuses a delegated write once a concurrent grant revocation commits', function () {
    [$institute, $admin] = readyInstitute();
    [$teacher, $membership] = instructorMember($institute);
    $grant = grantPermission($membership, PermissionKey::InstituteInstructorApplicationsRequestInformation, $admin);
    $application = instructorApplicationFor(applicantUser('01955555555'), $institute);
    $body = ['version' => 1, 'message' => 'অনুগ্রহ করে আরও তথ্য দিন।'];
    $race = featureRace();
    $race->table('membership_permission_grants')->where('id', $grant->id)->lockForUpdate()->first();
    $race->table('membership_permission_grants')->where('id', $grant->id)->update(['revoked_at' => now(), 'revoked_by_user_id' => $admin->id, 'updated_at' => now()]);

    actAs($this, $teacher)->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), $body)->assertStatus(409);

    $race->commit();

    $this->postJson(institutePath($institute, "/instructor-applications/{$application->id}/request-information"), $body)->assertForbidden();
    expect($application->refresh()->version)->toBe(1);
});
