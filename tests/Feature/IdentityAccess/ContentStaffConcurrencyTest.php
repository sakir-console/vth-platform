<?php

/*
| Content-staff role changes against concurrent institute writers (Phase 3,
| spec §4.4, D-124), with committed data (CommittedTestData) so that a second
| connection can commit an institute-side record while a grant is running.
*/

require_once __DIR__.'/../../Helpers/ContentStaff.php';
require_once __DIR__.'/../../Helpers/Race.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Support\ContentStaffRevision;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CommittedTestData;

uses(CommittedTestData::class);

beforeEach(function () {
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

it('refuses a grant when an institute-side record commits after the grant took its snapshot', function () {
    $admin = globalAdmin();
    $target = contentStaffUser([RoleKey::ContentAuthor], 'writer@example.com');
    $revision = ContentStaffRevision::of(ContentStaffRevision::assignments([$target->id])->get());

    // An institute writer holding the target's users row commits a record
    // after the grant's first read (its snapshot), before the grant locks
    // the target.
    afterFirstQuery('/from `users`/', function () use ($target) {
        $race = DB::connection('race');
        $race->beginTransaction();
        $race->table('users')->where('id', $target->id)->lockForUpdate()->first();
        $race->table('account_role_assignments')->insert([
            'id' => strtolower((string) Str::ulid()), 'user_id' => $target->id,
            'role_id' => Role::query()->where('key', RoleKey::Guardian->value)->where('scope', AccessScope::Account)->value('id'),
            'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $race->commit();
    });

    actAs($this, $admin)->patchJson('/api/v1/admin/content-staff/'.$target->id, [
        'current_password' => UserFactory::PASSWORD,
        'revision' => $revision,
        'changes' => ['content_reviewer' => true],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'platform_role.target_ineligible');

    expect(PlatformRoleAssignment::query()->where('user_id', $target->id)->count())->toBe(1);
});
