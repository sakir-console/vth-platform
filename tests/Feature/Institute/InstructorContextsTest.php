<?php

require_once __DIR__.'/../../Helpers/Instructor.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\Institute\Actions\ApproveInstructorApplication;
use App\Modules\Institute\Actions\AssignInstituteRole;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

it('describes several institutes and several roles with permissions per institute', function () {
    [$first, $person] = readyInstitute('01811111111', '1001');
    [$second] = readyInstitute('01822222222', '2002');
    [$third] = readyInstitute('01833333333', '3003');
    [$unrelated] = readyInstitute('01844444444', '4004');
    $grantor = applicantUser('01866666666');

    app(AssignInstituteRole::class)->handle(InstituteMembership::query()->where('user_id', $person->id)->sole(), RoleKey::Instructor, $grantor);
    memberOf($person, $second, RoleKey::Instructor);
    memberOf($person, $third, RoleKey::Instructor, MembershipStatus::Suspended);

    $me = actAs($this, $person)->getJson('/api/v1/me')->assertOk();
    $permissions = collect($me->json('data.permissions'))->keyBy('institute_id');

    expect(collect($me->json('data.contexts'))->mapWithKeys(fn (array $context) => [$context['institute_id'] => $context['roles']])->all())
        ->toBe([$first->id => ['institute_admin', 'instructor'], $second->id => ['instructor']])
        ->and(collect($me->json('data.memberships'))->mapWithKeys(fn (array $membership) => [$membership['institute']['id'] => $membership['usable']])->all())
        ->toBe([$first->id => true, $second->id => true, $third->id => false])
        ->and($permissions[$second->id]['keys'])->toBe(['institute.assigned_classes.view', 'institute.assigned_content.view', 'institute.instructor_workspace.view'])
        ->and($permissions[$first->id]['keys'])->toContain('institute.instructor_workspace.view', 'institute.instructor_applications.decide')
        ->and($me->json('data.default_context'))->toBe('institute:'.$first->id);

    $this->getJson(institutePath($first, '/instructor-workspace'))->assertOk()->assertJsonPath('data.membership.roles', ['institute_admin', 'instructor']);
    $this->getJson(institutePath($first, '/instructor-applications'))->assertOk();
    $this->getJson(institutePath($second, '/instructor-workspace'))->assertOk();
    $this->getJson(institutePath($second, '/instructor-applications'))->assertForbidden();
    $this->getJson(institutePath($second))->assertForbidden();
    $this->getJson(institutePath($third, '/instructor-workspace'))->assertForbidden()->assertJsonPath('code', 'institute.membership_inactive');
    $this->getJson(institutePath($unrelated, '/instructor-workspace'))->assertNotFound();
});

it('never widens a token issued before approval', function () {
    [$institute, $admin] = readyInstitute();
    $teacher = applicantUser('01955555555');
    $application = instructorApplicationFor($teacher, $institute);
    $before = issueTokenFor($this, '01955555555', ['instructor-applications:read']);

    app(ApproveInstructorApplication::class)->handle($admin, instituteContextFor($admin, $institute), $application->id, 1, null, null);

    app('auth')->forgetGuards();
    $this->withToken($before)->getJson(institutePath($institute, '/instructor-workspace'))->assertForbidden();
    $this->withToken($before)->getJson('/api/v1/instructor-applications')->assertOk();

    $after = issueTokenFor($this, '01955555555', ['institute:read', 'platform:read']);

    app('auth')->forgetGuards();
    $this->withToken($after)->getJson(institutePath($institute, '/instructor-workspace'))->assertOk();
    $this->withToken($after)->getJson('/api/v1/admin/institute-applications')->assertForbidden();
    $this->withToken($after)->getJson('/api/v1/instructor-applications')->assertForbidden();
});
