<?php

require_once __DIR__.'/../../Helpers/Institute.php';

use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationStatusHistory;
use App\Modules\Institute\Models\InstituteMembership;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function applicationUrl(InstituteApplication $application, string $suffix = ''): string
{
    return '/api/v1/institute-applications/'.$application->id.$suffix;
}

function reviewUrl(InstituteApplication $application, string $suffix = ''): string
{
    return '/api/v1/admin/institute-applications/'.$application->id.$suffix;
}

it('lets an existing account create a draft without another account', function () {
    $applicant = applicantUser();

    $this->actingAs($applicant)
        ->postJson('/api/v1/institute-applications', ['institute_name' => '  নতুন   বিদ্যালয়  '])
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.fields.institute_name', 'নতুন বিদ্যালয়')
        ->assertJsonPath('data.allowed_actions.submit', true);

    expect(InstituteApplication::query()->sole()->applicant_user_id)->toBe($applicant->id);
});

it('limits each applicant to three open applications', function () {
    $applicant = applicantUser();

    foreach (range(1, 3) as $ignored) {
        $this->actingAs($applicant)->postJson('/api/v1/institute-applications', [])->assertCreated();
    }

    $this->postJson('/api/v1/institute-applications', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'institute_application.limit_reached')
        ->assertJsonPath('max_open_applications', 3);

    $first = InstituteApplication::query()->orderBy('id')->firstOrFail();
    $this->postJson(applicationUrl($first, '/withdraw'), ['version' => 1])->assertOk();

    $this->postJson('/api/v1/institute-applications', [])->assertCreated();
});

it('updates drafts only with the current version and audits field names, not values', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);

    $this->actingAs($applicant)
        ->patchJson(applicationUrl($application), ['version' => 1, 'head_name' => 'নাসরিন আক্তার'])
        ->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.fields.head_name', 'নাসরিন আক্তার');

    $this->patchJson(applicationUrl($application), ['version' => 1, 'head_name' => 'Someone else'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict')
        ->assertJsonPath('version', 2);

    $audit = AuditLog::query()->where('event', 'institute_application.updated')->sole();

    expect($audit->properties)->toBe(['fields' => ['head_name']])
        ->and((string) json_encode($audit->properties))->not->toContain('নাসরিন');
});

it('submits a complete application once documents are attached', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);
    $document = documentFor($application);

    $this->actingAs($applicant)
        ->postJson(applicationUrl($application, '/submit'), ['version' => 1, 'declaration_accepted' => true])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_global_approval')
        ->assertJsonPath('data.submission_count', 1)
        ->assertJsonPath('data.allowed_actions.update', false)
        ->assertJsonPath('data.allowed_actions.withdraw', true);

    $history = InstituteApplicationStatusHistory::query()->where('to_status', ApplicationStatus::PendingGlobalApproval)->sole();

    expect($history->snapshot['eiin'])->toBe('012345')
        ->and($document->refresh()->submitted_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event', 'institute_application.submitted')->sole()->properties)
        ->toMatchArray(['from_status' => 'draft', 'to_status' => 'pending_global_approval', 'submission_count' => 1]);
});

it('reports every missing field and document at submission', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant, ['institute_type' => null, 'head_name' => null, 'has_eiin' => true, 'eiin' => null]);

    $this->actingAs($applicant)
        ->postJson(applicationUrl($application, '/submit'), ['version' => 1, 'declaration_accepted' => true])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['institute_type', 'head_name', 'eiin', 'documents']);

    $this->postJson(applicationUrl($application, '/submit'), ['version' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('declaration_accepted');

    expect($application->refresh()->status)->toBe(ApplicationStatus::Draft);
});

it('accepts applications from institutes without an EIIN', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant, ['has_eiin' => false, 'eiin' => null]);
    documentFor($application);

    $this->actingAs($applicant)
        ->postJson(applicationUrl($application, '/submit'), ['version' => 1, 'declaration_accepted' => true])
        ->assertOk();
});

it('refuses submission for an EIIN that belongs to a registered institute', function () {
    approvedInstituteFor(applicantUser('01722222222'));
    $applicant = applicantUser();
    $application = applicationFor($applicant);
    documentFor($application);

    $this->actingAs($applicant)
        ->postJson(applicationUrl($application, '/submit'), ['version' => 1, 'declaration_accepted' => true])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'institute.eiin_unavailable');
});

it('allows one open application per applicant and EIIN, but lets different applicants apply', function () {
    $applicant = applicantUser();
    submittedApplicationFor($applicant);
    $duplicate = applicationFor($applicant);
    documentFor($duplicate);

    $this->actingAs($applicant)
        ->postJson(applicationUrl($duplicate, '/submit'), ['version' => 1, 'declaration_accepted' => true])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'institute_application.duplicate_open');

    expect($duplicate->refresh()->status)->toBe(ApplicationStatus::Draft);

    $other = applicantUser('01733333333');
    $otherApplication = applicationFor($other);
    documentFor($otherApplication);

    actAs($this, $other)
        ->postJson(applicationUrl($otherApplication, '/submit'), ['version' => 1, 'declaration_accepted' => true])
        ->assertOk();
});

it('handles an information request and a resubmission, keeping internal notes internal', function () {
    $applicant = applicantUser();
    $admin = globalAdmin();
    $application = submittedApplicationFor($applicant);

    $this->actingAs($admin)
        ->postJson(reviewUrl($application, '/request-information'), ['version' => 1, 'message' => 'অনুমোদনপত্রের স্পষ্ট কপি দিন।', 'internal_note' => 'Scan is blurry; check stamp.'])
        ->assertOk()
        ->assertJsonPath('data.status', 'more_information_required')
        ->assertJsonPath('data.history.0.internal_note', 'Scan is blurry; check stamp.');

    $view = actAs($this, $applicant)->getJson(applicationUrl($application))
        ->assertOk()
        ->assertJsonPath('data.status', 'more_information_required')
        ->assertJsonPath('data.feedback.note', 'অনুমোদনপত্রের স্পষ্ট কপি দিন।')
        ->assertJsonPath('data.allowed_actions.update', true);

    expect($view->getContent())->not->toContain('Scan is blurry')->not->toContain('internal_note');

    $this->patchJson(applicationUrl($application), ['version' => 2, 'upazila' => 'পল্লবী'])->assertOk();
    documentFor($application);

    $this->postJson(applicationUrl($application, '/submit'), ['version' => 3, 'declaration_accepted' => true, 'response_note' => 'নতুন কপি যোগ করেছি।'])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_global_approval')
        ->assertJsonPath('data.submission_count', 2);

    expect(AuditLog::query()->where('event', 'institute_application.resubmitted')->count())->toBe(1);
});

it('rejects with a visible reason without touching the account or other memberships', function () {
    $applicant = applicantUser();
    $existingInstitute = approvedInstituteFor($applicant, state: ['eiin' => '11111']);
    $application = submittedApplicationFor($applicant, ['eiin' => '22222']);

    $this->actingAs(globalAdmin('reviewer@example.com'))
        ->postJson(reviewUrl($application, '/reject'), ['version' => 1, 'reason' => 'এই প্রতিষ্ঠানের কাগজপত্র মেলেনি।'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected');

    expect($applicant->refresh()->status->value)->toBe('active')
        ->and(InstituteMembership::query()->where('institute_id', $existingInstitute->id)->sole()->status)->toBe(MembershipStatus::Active);

    actAs($this, $applicant)->getJson(applicationUrl($application))
        ->assertJsonPath('data.feedback.note', 'এই প্রতিষ্ঠানের কাগজপত্র মেলেনি।')
        ->assertJsonPath('data.allowed_actions.withdraw', false);
});

it('requires a reason to reject and a message to request information', function () {
    $application = submittedApplicationFor(applicantUser());

    $this->actingAs(globalAdmin())->postJson(reviewUrl($application, '/reject'), ['version' => 1])->assertJsonValidationErrors('reason');
    $this->postJson(reviewUrl($application, '/request-information'), ['version' => 1, 'message' => 'short'])->assertJsonValidationErrors('message');
});

it('never reopens or edits decided or withdrawn applications', function (ApplicationStatus $status) {
    $applicant = applicantUser();
    $application = submittedApplicationFor($applicant, ['status' => $status]);

    $this->actingAs($applicant);
    $this->patchJson(applicationUrl($application), ['version' => 1, 'head_name' => 'X'])->assertStatus(409)->assertJsonPath('code', 'institute_application.invalid_transition');
    $this->postJson(applicationUrl($application, '/submit'), ['version' => 1, 'declaration_accepted' => true])->assertStatus(409);
    $this->postJson(applicationUrl($application, '/withdraw'), ['version' => 1])->assertStatus(409);

    actAs($this, globalAdmin());
    $this->postJson(reviewUrl($application, '/request-information'), ['version' => 1, 'message' => 'Please send more details.'])->assertStatus(409);
    $this->postJson(reviewUrl($application, '/approve'), ['version' => 1])->assertStatus(409);
    $this->postJson(reviewUrl($application, '/reject'), ['version' => 1, 'reason' => 'Not eligible for this.'])->assertStatus(409);

    expect($application->refresh()->status)->toBe($status);
})->with([ApplicationStatus::Approved, ApplicationStatus::Rejected, ApplicationStatus::Withdrawn]);

it('lets the applicant withdraw an open application', function (ApplicationStatus $status) {
    $applicant = applicantUser();
    $application = submittedApplicationFor($applicant, ['status' => $status]);

    $this->actingAs($applicant)
        ->postJson(applicationUrl($application, '/withdraw'), ['version' => 1, 'reason' => 'ভুল করে জমা দিয়েছি।'])
        ->assertOk()
        ->assertJsonPath('data.status', 'withdrawn');
})->with([ApplicationStatus::Draft, ApplicationStatus::PendingGlobalApproval, ApplicationStatus::MoreInformationRequired]);

it('answers 404 for another applicant\'s application', function () {
    $application = submittedApplicationFor(applicantUser('01744444444'), ['status' => ApplicationStatus::MoreInformationRequired]);
    $this->actingAs(applicantUser());

    $this->getJson(applicationUrl($application))->assertNotFound()->assertJsonPath('code', 'resource.not_found');
    $this->patchJson(applicationUrl($application), ['version' => 1])->assertNotFound();
    $this->postJson(applicationUrl($application, '/submit'), ['version' => 1, 'declaration_accepted' => true])->assertNotFound();
    $this->postJson(applicationUrl($application, '/withdraw'), ['version' => 1])->assertNotFound();
    $this->getJson(applicationUrl($application, '/documents'))->assertNotFound();
    $this->getJson('/api/v1/institute-applications')->assertOk()->assertJsonCount(0, 'data');
});

it('keeps drafts private from reviewers and filters the review queue', function () {
    $draft = applicationFor(applicantUser('01755555555'), ['eiin' => '99999']);
    $pending = submittedApplicationFor(applicantUser('01766666666'), ['institute_name' => 'সিলেট কিন্ডারগার্টেন', 'division' => 'sylhet', 'district' => 'sylhet', 'eiin' => '44444']);
    $rejected = submittedApplicationFor(applicantUser('01777777777'), ['status' => ApplicationStatus::Rejected, 'eiin' => '55555']);

    $this->actingAs(globalAdmin());
    $this->getJson(reviewUrl($draft))->assertNotFound();

    $this->getJson('/api/v1/admin/institute-applications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->id)->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/admin/institute-applications?status=rejected')->assertJsonPath('data.0.id', $rejected->id);
    $this->getJson('/api/v1/admin/institute-applications?division=dhaka')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/institute-applications?q='.urlencode('কিন্ডার'))->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/institute-applications?q=৪৪৪৪৪')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/admin/institute-applications?q=%25')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/admin/institute-applications?per_page=51')->assertJsonValidationErrors('per_page');
    $this->getJson('/api/v1/admin/institute-applications?status=draft')->assertJsonValidationErrors('status');
});

it('requires explicit platform permissions for review endpoints', function () {
    $application = submittedApplicationFor(applicantUser('01788888888'));
    $this->actingAs(applicantUser());

    $this->getJson('/api/v1/admin/institute-applications')->assertForbidden()->assertJsonPath('code', 'auth.forbidden');
    $this->getJson(reviewUrl($application))->assertForbidden();
    $this->postJson(reviewUrl($application, '/approve'), ['version' => 1])->assertForbidden();
    $this->getJson('/api/v1/admin/institutes')->assertForbidden();
});

it('refuses reviewer actions on the reviewer\'s own application', function () {
    $admin = globalAdmin();
    $application = submittedApplicationFor($admin);

    $this->actingAs($admin)
        ->getJson(reviewUrl($application))
        ->assertOk()
        ->assertJsonPath('data.own_application', true)
        ->assertJsonPath('data.allowed_actions.approve', false);

    $this->postJson(reviewUrl($application, '/approve'), ['version' => 1])->assertForbidden()->assertJsonPath('code', 'institute_application.self_review_forbidden');
    $this->postJson(reviewUrl($application, '/request-information'), ['version' => 1, 'message' => 'Please add details.'])->assertForbidden();
});

it('blocks applicant endpoints until a temporary password is changed', function () {
    $applicant = applicantUser(state: ['must_change_password' => true]);

    $this->actingAs($applicant)
        ->getJson('/api/v1/institute-applications')
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.password_change_required');
});
