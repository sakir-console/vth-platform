<?php

/*
| Shared helpers for database-backed Institute tests. Each test file opts in
| to RefreshDatabase itself; the database guard refuses to run those traits
| outside vth_platform_test.
*/

require_once __DIR__.'/IdentityAccess.php';

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\PlatformRoleAssignment;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Actions\ApproveApplication;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationDocument;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const TEST_PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

if (! function_exists('globalAdmin')) {
    function globalAdmin(string $email = 'admin@example.com'): User
    {
        $user = UserFactory::new()->withIdentity(IdentityType::Email, $email)->create(['display_name' => 'Global Admin']);

        $assignment = new PlatformRoleAssignment;
        $assignment->forceFill([
            'user_id' => $user->id,
            'role_id' => Role::query()->where('key', RoleKey::GlobalAdmin->value)->value('id'),
            'granted_at' => now(),
        ])->save();

        // Loaded as a request would load it, with every column.
        return $user->refresh();
    }

    function applicantUser(string $phone = '01711111111', array $state = []): User
    {
        return accountWith(IdentityType::Phone, $phone, $state)->refresh();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    function completeInstituteFields(array $overrides = []): array
    {
        return [
            'institute_name' => 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়',
            'institute_name_en' => 'Rupnagar Government Primary School',
            'has_eiin' => true,
            'eiin' => '012345',
            'institute_type' => 'government_primary',
            'address_line' => 'রূপনগর আবাসিক এলাকা, মিরপুর',
            'division' => 'dhaka',
            'district' => 'dhaka',
            'upazila' => 'মিরপুর',
            'union_name' => null,
            'contact_phone' => '+88029123456',
            'contact_email' => 'school@example.com',
            'head_name' => 'রহিমা খাতুন',
            'head_designation' => 'প্রধান শিক্ষক',
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function applicationFor(User $applicant, array $state = []): InstituteApplication
    {
        $application = new InstituteApplication;
        $application->forceFill([
            ...completeInstituteFields(),
            'applicant_user_id' => $applicant->id,
            'status' => ApplicationStatus::Draft,
            'submission_count' => 0,
            'version' => 1,
            ...$state,
        ])->save();

        return $application->refresh();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function documentFor(InstituteApplication $application, array $state = []): InstituteApplicationDocument
    {
        $id = strtolower((string) Str::ulid());
        $path = $application->id.'/'.$id;
        Storage::disk('institute_documents')->put($path, TEST_PDF);

        $document = new InstituteApplicationDocument;
        $document->forceFill([
            'id' => $id,
            'application_id' => $application->id,
            'uploaded_by_user_id' => $application->applicant_user_id,
            'status' => DocumentStatus::Stored,
            'disk' => 'institute_documents',
            'storage_path' => $path,
            'original_name' => 'recognition-letter.pdf',
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen(TEST_PDF),
            'sha256' => hash('sha256', TEST_PDF),
            'scan_status' => 'not_scanned',
            ...$state,
        ])->save();

        return $document;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    function submittedApplicationFor(User $applicant, array $state = []): InstituteApplication
    {
        $application = applicationFor($applicant, [
            'status' => ApplicationStatus::PendingGlobalApproval,
            'submission_count' => 1,
            'first_submitted_at' => now(),
            'last_submitted_at' => now(),
            ...$state,
        ]);
        documentFor($application, ['submitted_at' => now()]);

        return $application;
    }

    function approvedInstituteFor(User $applicant, ?User $admin = null, array $state = []): Institute
    {
        $application = submittedApplicationFor($applicant, $state);

        return app(ApproveApplication::class)->handle($admin ?? globalAdmin('approver'.Str::lower(Str::random(6)).'@example.com'), $application->id, $application->version, null, null);
    }

    function pdfUpload(string $name = 'recognition.pdf', string $content = TEST_PDF): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /**
     * Signs in as another user for the following requests.
     */
    function actAs(TestCase $test, User $user): TestCase
    {
        // After a request the default guard is "sanctum"; Sanctum reads the web guard.
        app('auth')->forgetGuards();

        return $test->actingAs($user, 'web');
    }
}
