<?php

require_once __DIR__.'/../../Helpers/Institute.php';

use App\Modules\IdentityAccess\Enums\AccountStatus;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationStatusHistory;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Audit\AuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function approve(object $test, InstituteApplication $application, int $version = 1, array $body = []): TestResponse
{
    return $test->postJson('/api/v1/admin/institute-applications/'.$application->id.'/approve', ['version' => $version, ...$body]);
}

it('creates the institute, the active membership and the Institute Admin role in one step', function () {
    $applicant = applicantUser();
    $admin = globalAdmin();
    $application = submittedApplicationFor($applicant);

    $response = approve($this->actingAs($admin), $application, body: ['applicant_note' => 'স্বাগতম!', 'internal_note' => 'Checked by phone call.'])
        ->assertOk()
        ->assertJsonPath('data.application.status', 'approved')
        ->assertJsonPath('data.institute.eiin', '012345')
        ->assertJsonPath('data.institute.status', 'active');

    $institute = Institute::query()->sole();
    $membership = InstituteMembership::query()->with('roles')->sole();

    expect($response->json('data.institute.id'))->toBe($institute->id)
        ->and($institute->source_application_id)->toBe($application->id)
        ->and($institute->approved_by_user_id)->toBe($admin->id)
        ->and($institute->status)->toBe(InstituteStatus::Active)
        ->and($membership->user_id)->toBe($applicant->id)
        ->and($membership->institute_id)->toBe($institute->id)
        ->and($membership->status)->toBe(MembershipStatus::Active)
        ->and($membership->roles->pluck('key')->all())->toBe(['institute_admin'])
        ->and($application->refresh()->status)->toBe(ApplicationStatus::Approved)
        ->and($application->decided_by_user_id)->toBe($admin->id)
        ->and(InstituteApplicationStatusHistory::query()->where('to_status', ApplicationStatus::Approved)->sole()->internal_note)->toBe('Checked by phone call.');

    expect(AuditLog::query()->where('institute_id', $institute->id)->orderBy('id')->pluck('event')->all())->toBe([
        'institute_application.approved',
        'institute.created',
        'institute_membership.created',
        'institute_membership.role_assigned',
    ]);

    actAs($this, $applicant)->getJson('/api/v1/me')
        ->assertJsonPath('data.contexts.0.key', 'institute:'.$institute->id)
        ->assertJsonPath('data.roles.0', ['key' => 'institute_admin', 'scope' => 'institute', 'institute_id' => $institute->id]);
});

it('never changes the applicant account status or identity verification', function () {
    $applicant = applicantUser();
    $application = submittedApplicationFor($applicant);

    approve($this->actingAs(globalAdmin()), $application)->assertOk();

    expect($applicant->refresh()->status)->toBe(AccountStatus::Active)
        ->and(UserIdentity::query()->whereNotNull('verified_at')->count())->toBe(0);
});

it('refuses a suspended applicant and leaves everything unchanged', function () {
    $applicant = applicantUser();
    $application = submittedApplicationFor($applicant);
    $applicant->forceFill(['status' => AccountStatus::Suspended])->save();

    approve($this->actingAs(globalAdmin()), $application)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'institute_application.applicant_ineligible');

    expect($applicant->refresh()->status)->toBe(AccountStatus::Suspended)
        ->and($application->refresh()->status)->toBe(ApplicationStatus::PendingGlobalApproval)
        ->and(Institute::query()->count())->toBe(0)
        ->and(InstituteMembership::query()->count())->toBe(0);
});

it('does not create duplicates when approval is repeated', function () {
    $application = submittedApplicationFor(applicantUser());
    $this->actingAs(globalAdmin());

    approve($this, $application)->assertOk();
    approve($this, $application)->assertStatus(409)->assertJsonPath('code', 'institute_application.invalid_transition');
    approve($this, $application, 2)->assertStatus(409);

    expect(Institute::query()->count())->toBe(1)
        ->and(InstituteMembership::query()->count())->toBe(1)
        ->and(DB::table('institute_membership_roles')->count())->toBe(1);
});

it('refuses a second approval for the same EIIN without partial records', function () {
    $first = submittedApplicationFor(applicantUser('01711111112'));
    $second = submittedApplicationFor(applicantUser('01711111113'));
    $this->actingAs(globalAdmin());

    $this->getJson('/api/v1/admin/institute-applications/'.$second->id)->assertJsonPath('data.conflicts.other_open_applications', 1);

    approve($this, $first)->assertOk();
    approve($this, $second)->assertUnprocessable()->assertJsonPath('code', 'institute.eiin_unavailable');

    expect(Institute::query()->count())->toBe(1)
        ->and(InstituteMembership::query()->count())->toBe(1)
        ->and($second->refresh()->status)->toBe(ApplicationStatus::PendingGlobalApproval)
        ->and(InstituteApplicationStatusHistory::query()->where('application_id', $second->id)->count())->toBe(0);

    $this->getJson('/api/v1/admin/institute-applications/'.$second->id)->assertJsonPath('data.conflicts.eiin_registered', true);
});

it('rolls back every record when a later approval step fails', function () {
    $application = submittedApplicationFor(applicantUser());
    DB::table('roles')->where('key', 'institute_admin')->update(['key' => 'institute_admin_renamed_for_test']);

    approve($this->actingAs(globalAdmin()), $application)->assertStatus(404);

    expect(Institute::query()->count())->toBe(0)
        ->and(InstituteMembership::query()->count())->toBe(0)
        ->and($application->refresh()->status)->toBe(ApplicationStatus::PendingGlobalApproval)
        ->and(AuditLog::query()->where('event', 'like', 'institute%')->count())->toBe(0);
});

it('requires the version the reviewer read', function () {
    $application = submittedApplicationFor(applicantUser(), ['version' => 4]);

    approve($this->actingAs(globalAdmin()), $application, 3)->assertStatus(409)->assertJsonPath('code', 'resource.conflict');

    expect(Institute::query()->count())->toBe(0);
});

it('only approves applications waiting for approval', function () {
    $application = submittedApplicationFor(applicantUser(), ['status' => ApplicationStatus::MoreInformationRequired]);

    approve($this->actingAs(globalAdmin()), $application)->assertStatus(409);
});

it('enforces institute EIIN and source-application uniqueness in the database', function () {
    $institute = approvedInstituteFor(applicantUser());
    $copy = $institute->replicate(['id']);

    expect(fn () => $copy->forceFill(['source_application_id' => null])->save())->toThrow(UniqueConstraintViolationException::class);

    $other = applicationFor(applicantUser('01799999990'), ['eiin' => '77777']);
    $withSource = $institute->replicate(['id']);

    expect(fn () => $withSource->forceFill(['eiin' => '77777', 'source_application_id' => $institute->source_application_id])->save())
        ->toThrow(UniqueConstraintViolationException::class)
        ->and($other->exists)->toBeTrue();
});

it('lists and shows registered institutes to reviewers', function () {
    $institute = approvedInstituteFor(applicantUser());

    $this->actingAs(globalAdmin('lister@example.com'))
        ->getJson('/api/v1/admin/institutes?q=Rupnagar')
        ->assertOk()
        ->assertJsonPath('data.0.id', $institute->id);

    $this->getJson('/api/v1/admin/institutes/'.$institute->id)
        ->assertOk()
        ->assertJsonPath('data.memberships.0.roles', ['institute_admin'])
        ->assertJsonPath('data.source_application.status', 'approved');
});
