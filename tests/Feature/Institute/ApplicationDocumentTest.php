<?php

require_once __DIR__.'/../../Helpers/Institute.php';

use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationDocument;
use App\Support\Audit\AuditLog;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('institute_documents');
});

function documentsUrl(InstituteApplication $application, string $suffix = ''): string
{
    return '/api/v1/institute-applications/'.$application->id.'/documents'.$suffix;
}

/**
 * Replaces the documents disk with a mock whose file write runs $onWrite.
 */
function interceptDocumentWrites(callable $onWrite): MockInterface
{
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('putFileAs')->andReturnUsing($onWrite);
    $disk->shouldReceive('delete')->andReturnTrue();
    Storage::set('institute_documents', $disk);

    return $disk;
}

it('stores a valid PDF privately under a server-generated path with safe metadata', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);

    $response = $this->actingAs($applicant)
        ->post(documentsUrl($application), ['file' => pdfUpload("স্বীকৃতি\u{202E}পত্র <১>.PDF")], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.original_name', 'স্বীকৃতিপত্র _১_.pdf')
        ->assertJsonPath('data.mime_type', 'application/pdf')
        ->assertJsonPath('data.can_delete', true);

    $document = InstituteApplicationDocument::query()->sole();

    expect($document->status)->toBe(DocumentStatus::Stored)
        ->and($document->storage_path)->toBe($application->id.'/'.$document->id)
        ->and($document->sha256)->toBe(hash('sha256', TEST_PDF))
        ->and($response->getContent())->not->toContain('storage_path')->not->toContain($document->storage_path);

    Storage::disk('institute_documents')->assertExists($document->storage_path);
    expect(AuditLog::query()->where('event', 'institute_application_document.uploaded')->sole()->properties)
        ->toHaveCount(4)
        ->toMatchArray(['application_id' => $application->id, 'mime_type' => 'application/pdf', 'size_bytes' => strlen(TEST_PDF), 'sha256' => hash('sha256', TEST_PDF)]);
});

it('accepts PNG and JPEG images', function (string $name) {
    $applicant = applicantUser();
    $application = applicationFor($applicant);

    $this->actingAs($applicant)
        ->post(documentsUrl($application), ['file' => UploadedFile::fake()->image($name, 40, 40)], ['Accept' => 'application/json'])
        ->assertCreated();
})->with(['photo.png', 'scan.jpg', 'scan.jpeg']);

it('rejects files whose type, content or size is not allowed', function (UploadedFile $file) {
    $applicant = applicantUser();
    $application = applicationFor($applicant);

    $this->actingAs($applicant)
        ->post(documentsUrl($application), ['file' => $file], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(InstituteApplicationDocument::query()->count())->toBe(0);
})->with([
    'text named as PDF' => fn () => pdfUpload('letter.pdf', 'just some text'),
    'PNG named as PDF' => fn () => UploadedFile::fake()->image('letter.pdf'),
    'PDF named as PNG' => fn () => pdfUpload('photo.png'),
    'GIF image' => fn () => UploadedFile::fake()->image('photo.gif'),
    'executable' => fn () => UploadedFile::fake()->createWithContent('setup.exe', "MZ\x90\x00"),
    'over 5 MB' => fn () => pdfUpload('large.pdf', TEST_PDF.str_repeat('0', 5 * 1024 * 1024)),
]);

it('counts uploads in progress toward the five-file limit', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);
    foreach (range(1, 4) as $ignored) {
        documentFor($application);
    }
    documentFor($application, ['status' => DocumentStatus::Uploading]);

    $this->actingAs($applicant)
        ->post(documentsUrl($application), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'document.limit_reached');

    expect(InstituteApplicationDocument::query()->count())->toBe(5);
});

it('re-checks the application under lock before finalising an upload', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);

    $disk = interceptDocumentWrites(function (string $directory, $file, string $name) use ($application): string {
        DB::table('institute_applications')->where('id', $application->id)->update(['status' => 'withdrawn']);

        return $directory.'/'.$name;
    });

    $this->actingAs($applicant)
        ->post(documentsUrl($application), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'institute_application.invalid_transition');

    expect(InstituteApplicationDocument::query()->count())->toBe(0);
    $disk->shouldHaveReceived('delete')->once();
});

it('removes the reservation when the file cannot be written', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);

    $disk = interceptDocumentWrites(fn () => throw new RuntimeException('disk full'));

    $this->actingAs($applicant)
        ->post(documentsUrl($application), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertStatus(503)
        ->assertJsonPath('code', 'document.storage_failed');

    expect(InstituteApplicationDocument::query()->count())->toBe(0);
    $disk->shouldHaveReceived('delete')->once();
});

it('discards the written file when cleanup already reclaimed the reservation', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);

    $disk = interceptDocumentWrites(function (string $directory, $file, string $name): string {
        DB::table('institute_application_documents')->where('id', $name)->delete();

        return $directory.'/'.$name;
    });

    $this->actingAs($applicant)
        ->post(documentsUrl($application), ['file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'resource.conflict');

    $disk->shouldHaveReceived('delete')->once();
});

it('refuses submission, withdrawal and deletion while an upload is in progress', function () {
    $applicant = applicantUser();
    $application = applicationFor($applicant);
    documentFor($application);
    $uploading = documentFor($application, ['status' => DocumentStatus::Uploading]);

    $this->actingAs($applicant);
    $this->postJson('/api/v1/institute-applications/'.$application->id.'/submit', ['version' => 1, 'declaration_accepted' => true])
        ->assertStatus(409)->assertJsonPath('code', 'institute_application.upload_in_progress');
    $this->postJson('/api/v1/institute-applications/'.$application->id.'/withdraw', ['version' => 1])
        ->assertStatus(409)->assertJsonPath('code', 'institute_application.upload_in_progress');
    $this->deleteJson(documentsUrl($application, '/'.$uploading->id))
        ->assertStatus(409)->assertJsonPath('code', 'institute_application.upload_in_progress');

    expect($application->refresh()->status)->toBe(ApplicationStatus::Draft);
});

it('deletes unsubmitted documents with their file and keeps submitted ones for reviewers', function () {
    $applicant = applicantUser();
    $application = submittedApplicationFor($applicant, ['status' => ApplicationStatus::MoreInformationRequired]);
    $submitted = $application->documents()->sole();
    $fresh = documentFor($application);

    $this->actingAs($applicant);
    $this->deleteJson(documentsUrl($application, '/'.$fresh->id))->assertNoContent();
    $this->deleteJson(documentsUrl($application, '/'.$submitted->id))->assertNoContent();

    expect(InstituteApplicationDocument::query()->find($fresh->id))->toBeNull()
        ->and($submitted->refresh()->removed_at)->not->toBeNull();
    Storage::disk('institute_documents')->assertMissing($fresh->storage_path);
    Storage::disk('institute_documents')->assertExists($submitted->storage_path);

    $this->getJson(documentsUrl($application))->assertOk()->assertJsonCount(0, 'data');
    actAs($this, globalAdmin())
        ->getJson('/api/v1/admin/institute-applications/'.$application->id)
        ->assertJsonPath('data.documents.0.id', $submitted->id)
        ->assertJsonPath('data.documents.0.removed_at', $submitted->removed_at?->toIso8601String());
});

it('does not allow document changes while an application is under review or decided', function (ApplicationStatus $status) {
    $applicant = applicantUser();
    $application = submittedApplicationFor($applicant, ['status' => $status]);
    $document = $application->documents()->sole();

    $this->actingAs($applicant);
    $this->post(documentsUrl($application), ['file' => pdfUpload()], ['Accept' => 'application/json'])->assertStatus(409);
    $this->deleteJson(documentsUrl($application, '/'.$document->id))->assertStatus(409);

    expect($document->refresh()->removed_at)->toBeNull();
})->with([ApplicationStatus::PendingGlobalApproval, ApplicationStatus::Approved, ApplicationStatus::Rejected]);

it('downloads documents only for the owner and permitted reviewers, with safe headers', function () {
    $applicant = applicantUser();
    $application = submittedApplicationFor($applicant);
    $document = $application->documents()->sole();
    $other = submittedApplicationFor(applicantUser('01700000099'), ['eiin' => '31313']);

    $response = $this->actingAs($applicant)->get(documentsUrl($application, '/'.$document->id.'/download'))->assertOk();

    expect($response->streamedContent())->toBe(TEST_PDF);
    $response->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox")
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment; filename=recognition-letter.pdf')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    // Another application's document through this application's URL.
    $this->getJson(documentsUrl($application, '/'.$other->documents()->sole()->id.'/download'))->assertNotFound();

    actAs($this, applicantUser('01700000098'))->getJson(documentsUrl($application, '/'.$document->id.'/download'))->assertNotFound();
    $this->getJson('/api/v1/admin/institute-applications/'.$application->id.'/documents/'.$document->id.'/download')->assertForbidden();

    actAs($this, globalAdmin())->get('/api/v1/admin/institute-applications/'.$application->id.'/documents/'.$document->id.'/download')->assertOk();
    expect(AuditLog::query()->where('event', 'institute_application_document.downloaded')->count())->toBe(1);

    $this->app['auth']->forgetGuards();
    auth()->guard('web')->logout();
    $this->getJson(documentsUrl($application, '/'.$document->id.'/download'))->assertUnauthorized();
});

it('cleans abandoned uploads, unreferenced files and withdrawn draft files, but nothing in use', function () {
    $applicant = applicantUser();
    $active = applicationFor($applicant);
    $inProgress = documentFor($active, ['status' => DocumentStatus::Uploading]);
    $abandoned = documentFor($active, ['status' => DocumentStatus::Uploading, 'created_at' => now()->subHours(2)]);
    $stored = documentFor($active, ['created_at' => now()->subYear()]);

    $withdrawn = applicationFor($applicant, ['status' => ApplicationStatus::Withdrawn, 'withdrawn_at' => now()->subDays(31), 'eiin' => '1']);
    $expired = documentFor($withdrawn);
    $recentWithdrawn = applicationFor($applicant, ['status' => ApplicationStatus::Withdrawn, 'withdrawn_at' => now()->subDays(2), 'eiin' => '2']);
    $kept = documentFor($recentWithdrawn);

    $disk = Storage::disk('institute_documents');
    $orphan = $active->id.'/01jabcdefghjkmnpqrstvwxyz0';
    $disk->put($orphan, 'leftover');
    $freshOrphan = $active->id.'/01jabcdefghjkmnpqrstvwxyz1';
    $disk->put($freshOrphan, 'being written');
    touch($disk->path($orphan), now()->subDays(2)->getTimestamp());

    expect(Artisan::call('vth:institute-documents:clean'))->toBe(0);

    expect(InstituteApplicationDocument::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$inProgress->id, $stored->id, $kept->id])->sort()->values()->all());
    $disk->assertMissing($abandoned->storage_path);
    $disk->assertMissing($expired->storage_path);
    $disk->assertMissing($orphan);
    $disk->assertExists($freshOrphan);
    $disk->assertExists($inProgress->storage_path);
    expect(AuditLog::query()->where('event', 'institute_application_document.upload_abandoned')->count())->toBe(1);
});
