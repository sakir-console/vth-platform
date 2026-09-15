<?php

/*
| Shared helpers for database-backed guardian and student tests. Each test
| file opts in to a database trait itself.
*/

require_once __DIR__.'/Instructor.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\AssignAccountRole;
use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\ApproveStudentApplication;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\MembershipSource;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\StudentApplication;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

if (! function_exists('guardianUser')) {
    /**
     * @param  array<string, mixed>  $state
     */
    function guardianUser(string $phone = '01955555555', array $state = []): User
    {
        $user = applicantUser($phone, $state);
        app(AssignAccountRole::class)->handle($user, RoleKey::Guardian, null);

        return $user->refresh();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function studentApplicationFor(User $guardian, Institute $institute, array $state = []): StudentApplication
    {
        $name = $state['student_display_name'] ?? 'রাফি আহমেদ';
        $application = new StudentApplication;
        $application->forceFill([
            'applicant_user_id' => $guardian->id,
            'institute_id' => $institute->id,
            'status' => StudentApplicationStatus::PendingInstituteApproval,
            'student_display_name' => $name,
            'student_name_key' => StudentApplication::nameKey($name),
            'relationship' => 'mother',
            'submission_key' => (string) Str::uuid(),
            'declaration_accepted_at' => now(),
            'submission_count' => 1,
            'first_submitted_at' => now(),
            'last_submitted_at' => now(),
            'version' => 1,
            ...$state,
        ])->save();

        return $application->refresh();
    }

    /**
     * Approves through the real action.
     *
     * @return array{0: User, 1: GuardianStudentLink, 2: StudentApplication}
     */
    function approvedChildFor(User $guardian, Institute $institute, User $admin, string $name = 'রাফি আহমেদ'): array
    {
        $application = studentApplicationFor($guardian, $institute, ['student_display_name' => $name]);
        $application = app(ApproveStudentApplication::class)->handle($admin, instituteContextFor($admin, $institute), $application->id, 1, null, null);
        $link = GuardianStudentLink::query()->where('source_student_application_id', $application->id)->sole();

        return [User::query()->findOrFail($application->student_user_id), $link, $application->refresh()];
    }

    /**
     * A student member created directly (source institute_admin), with a username.
     *
     * @param  array<string, mixed>  $state
     */
    function studentMemberOf(Institute $institute, string $username = 'stestkid1', array $state = []): User
    {
        $student = UserFactory::new()->withIdentity(IdentityType::Username, $username)->create(['display_name' => 'শিক্ষার্থী '.$username, 'status' => AccountStatus::Active, ...$state]);

        $membership = new InstituteMembership;
        $membership->forceFill([
            'institute_id' => $institute->id,
            'user_id' => $student->id,
            'status' => MembershipStatus::Active,
            'source' => MembershipSource::InstituteAdmin->value,
            'activated_at' => now(),
        ])->save();
        app(AssignInstituteRole::class)->handle($membership, RoleKey::Student, $student);

        return $student->refresh();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function guardianLinkFor(User $guardian, User $student, Institute $institute, array $state = []): GuardianStudentLink
    {
        $link = new GuardianStudentLink;
        $link->forceFill([
            'guardian_user_id' => $guardian->id,
            'student_user_id' => $student->id,
            'institute_id' => $institute->id,
            'origin' => GuardianLinkOrigin::InstituteAdmin,
            'status' => GuardianLinkStatus::Verified,
            'relationship' => 'father',
            'is_primary' => false,
            'linked_by_user_id' => $guardian->id,
            'verified_by_user_id' => $guardian->id,
            'verified_at' => now(),
            'version' => 1,
            ...$state,
        ])->save();

        return $link->refresh();
    }

    function childPath(User $student): string
    {
        return '/api/v1/guardian/children/'.$student->id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    function applyForChild(TestCase $test, Institute $institute, array $overrides = []): TestResponse
    {
        return $test->postJson('/api/v1/student-applications', [
            'requested_institute_id' => $institute->id,
            'student_display_name' => 'রাফি আহমেদ',
            'relationship' => 'mother',
            'declaration_accepted' => true,
            'submission_key' => (string) Str::uuid(),
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    function linkDecision(TestCase $test, Institute $institute, GuardianStudentLink $link, string $decision, array $body = []): TestResponse
    {
        return $test->postJson(institutePath($institute, "/guardian-links/{$link->id}/{$decision}"), ['version' => $link->refresh()->version, ...$body]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    function createStudentAccountVia(TestCase $test, Institute $institute, array $overrides = []): TestResponse
    {
        return $test->postJson(institutePath($institute, '/students'), [
            'current_password' => UserFactory::PASSWORD,
            'display_name' => 'নতুন শিক্ষার্থী',
            ...$overrides,
        ]);
    }
}
