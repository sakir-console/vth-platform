<?php

/*
| Shared helpers for database-backed instructor tests. Each test file opts in
| to a database trait itself; the database guard refuses those traits outside
| vth_platform_test.
*/

require_once __DIR__.'/Institute.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAccess;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\InstructorApplicationOrigin;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

if (! function_exists('readyInstitute')) {
    /**
     * An approved institute whose Institute Admin has confirmed the setup.
     *
     * @return array{0: Institute, 1: User} the institute and its Institute Admin
     */
    function readyInstitute(string $adminPhone = '01811111111', string $eiin = '012345', string $name = 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়', ?string $nameEn = 'Rupnagar Government Primary School'): array
    {
        $admin = applicantUser($adminPhone);
        $institute = approvedInstituteFor($admin, null, ['eiin' => $eiin, 'institute_name' => $name, 'institute_name_en' => $nameEn]);
        $institute->forceFill(['setup_completed_at' => now(), 'setup_completed_by_user_id' => $admin->id])->save();

        return [$institute->refresh(), $admin];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function instructorApplicationFor(User $applicant, Institute $institute, array $state = []): InstructorApplication
    {
        $application = new InstructorApplication;
        $application->forceFill([
            'applicant_user_id' => $applicant->id,
            'institute_id' => $institute->id,
            'origin' => InstructorApplicationOrigin::SelfService,
            'status' => InstructorApplicationStatus::PendingInstituteApproval,
            'designation' => 'সহকারী শিক্ষক',
            'declaration_accepted_at' => now(),
            'submission_count' => 1,
            'first_submitted_at' => now(),
            'last_submitted_at' => now(),
            'version' => 1,
            ...$state,
        ])->save();

        return $application->refresh();
    }

    function memberOf(User $user, Institute $institute, RoleKey $role, MembershipStatus $status = MembershipStatus::Active): InstituteMembership
    {
        $membership = new InstituteMembership;
        $membership->forceFill([
            'institute_id' => $institute->id,
            'user_id' => $user->id,
            'status' => $status,
            'source' => $role === RoleKey::Instructor ? MembershipSource::InstructorApplication->value : MembershipSource::InstituteAdmin->value,
            'activated_at' => now(),
        ])->save();

        app(AssignInstituteRole::class)->handle($membership, $role, $user);

        return $membership->refresh();
    }

    function instituteContextFor(User $user, Institute $institute): CurrentInstitute
    {
        $access = app(InstituteAccess::class);
        $membership = $access->membership($user, $institute->id);

        return new CurrentInstitute($membership->institute, $membership, $access->permissions($membership));
    }

    function institutePath(Institute $institute, string $suffix = ''): string
    {
        return '/api/v1/institutes/'.$institute->id.$suffix;
    }

    function issueTokenFor(TestCase $test, string $identifier, array $abilities = []): string
    {
        app('auth')->forgetGuards();

        return $test->withoutToken()
            ->postJson('/api/v1/auth/tokens', [...signInPayload($identifier), 'device_name' => 'Phone', 'abilities' => $abilities])
            ->assertCreated()
            ->json('data.token');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function instructorAccountPayload(array $overrides = []): array
    {
        return [
            'current_password' => UserFactory::PASSWORD,
            'display_name' => 'নতুন শিক্ষক',
            'phone' => '01922222222',
            'designation' => 'সহকারী শিক্ষক',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    function createInstructorAccount(TestCase $test, Institute $institute, array $overrides = []): TestResponse
    {
        return $test->postJson(institutePath($institute, '/instructors'), instructorAccountPayload($overrides));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    function decideInstructorApplication(TestCase $test, Institute $institute, InstructorApplication $application, string $decision, array $body = []): TestResponse
    {
        return $test->postJson(institutePath($institute, "/instructor-applications/{$application->id}/{$decision}"), $body);
    }

    function revokeRolePermission(RoleKey $role, string $permission): void
    {
        DB::table('role_permissions')
            ->where('role_id', DB::table('roles')->where('key', $role->value)->value('id'))
            ->where('permission_id', DB::table('permissions')->where('key', $permission)->value('id'))
            ->delete();
    }

    function grantRolePermission(RoleKey $role, string $permission): void
    {
        DB::table('role_permissions')->insert([
            'role_id' => DB::table('roles')->where('key', $role->value)->value('id'),
            'permission_id' => DB::table('permissions')->where('key', $permission)->value('id'),
            'created_at' => now(),
        ]);
    }
}
