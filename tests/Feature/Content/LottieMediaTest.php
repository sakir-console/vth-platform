<?php

/*
| Lottie media (Phase 4, spec §5.9, §8.5, D-188): the `.json` upload with
| its normalised bytes and length, refusals with the validator's reason,
| archives and PDFs refused by the server, the stream as application/json,
| the list filter and the cleanup; re-validation of the stored bytes at
| every save and publish that references a Lottie; and the report-only
| `vth:content-media:check-lottie` command.
*/

require_once __DIR__.'/../../Helpers/ContentApi.php';
require_once __DIR__.'/../../Helpers/Lottie.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Media\LottieLimits;
use App\Modules\Content\Media\LottieValidator;
use App\Modules\Content\Media\StoredLottieCheck;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\MediaAsset;
use App\Support\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('content_media');
    $this->author = curriculumAuthor();
    $this->reviewer = curriculumReviewer();
    actAs($this, $this->author);
});

function p4UploadLottie(TestCase $test, string $name, string $bytes, string $label = 'গোনার অ্যানিমেশন'): TestResponse
{
    return $test->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent($name, $bytes), 'label' => $label], ['Accept' => 'application/json']);
}

/**
 * Bytes of a Lottie that the current rules refuse (an expression).
 */
function p4ExpressionBytes(): string
{
    $document = lottieDocument();
    $document['layers'][0]['ks']['p']['x'] = 'wiggle(2, 10)';

    return lottieBytes($document);
}

/**
 * A stored Lottie row with the given bytes on the fake disk, written directly.
 */
function p4LottieWithBytes(mixed $by, string $bytes, string $label = 'পুরোনো অ্যানিমেশন'): MediaAsset
{
    $asset = lottieMediaFor($by, ['label' => $label, 'sha256' => hash('sha256', $bytes), 'size_bytes' => strlen($bytes)]);
    Storage::disk('content_media')->put($asset->storage_path, $bytes);

    return $asset;
}

it('stores a Lottie upload normalised, with its size and length', function () {
    $document = lottieDocument(['meta' => ['g' => 'LottieFiles AE 3.5'], 'layers' => [[...lottieDocument()['layers'][0], 'ln' => 'app', 'cl' => 'panel']]]);
    $upload = lottieBytes($document);
    $body = p4UploadLottie($this, 'counting.json', $upload)
        ->assertCreated()
        ->assertExactJsonStructure(['data' => ['id', 'kind', 'mime_type', 'size_bytes', 'width', 'height', 'duration_ms', 'label', 'uploaded_by' => ['id', 'display_name'], 'created_at', 'url']])
        ->assertJsonPath('data.kind', 'lottie')
        ->assertJsonPath('data.mime_type', 'application/json')
        ->assertJsonPath('data.width', 200)
        ->assertJsonPath('data.height', 200)
        ->assertJsonPath('data.duration_ms', 2000)
        ->json('data');
    $asset = MediaAsset::query()->findOrFail($body['id']);
    $stored = (string) Storage::disk('content_media')->get($asset->storage_path);

    expect($asset->storage_path)->toBe('lottie/'.$body['id'])
        ->and($asset->status)->toBe(MediaStatus::Stored)
        ->and($asset->duration_ms)->toBe(2000)
        ->and($stored)->toBe(LottieValidator::inspect($upload, new LottieLimits)->json)
        ->and($stored)->not->toContain('LottieFiles')->not->toContain('"ln"')->not->toContain('"cl"')
        ->and($asset->sha256)->toBe(hash('sha256', $stored))
        ->and($asset->source_sha256)->toBe(hash('sha256', $upload))
        ->and($asset->size_bytes)->toBe(strlen($stored))
        ->and(AuditLog::query()->where('event', 'media_asset.uploaded')->sole()->properties)->toEqual([
            'media_id' => $asset->id, 'kind' => 'lottie', 'mime_type' => 'application/json', 'size_bytes' => $asset->size_bytes, 'sha256' => $asset->sha256,
        ]);
});

it('accepts a Lottie that finfo reports as plain text', function () {
    // A leading byte-order mark makes finfo answer text/plain; the validator removes it.
    p4UploadLottie($this, 'bom.json', "\xEF\xBB\xBF".lottieBytes(lottieDocument()))
        ->assertCreated()
        ->assertJsonPath('data.kind', 'lottie');
});

it('refuses a Lottie with the reason of the validator and stores nothing', function (callable $bytes, string $reason) {
    p4UploadLottie($this, 'refused.json', $bytes())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['file' => __('media.lottie.'.$reason)]);

    expect(MediaAsset::query()->count())->toBe(0)
        ->and(Storage::disk('content_media')->allFiles())->toBe([]);
})->with([
    'an expression' => [fn () => p4ExpressionBytes(), 'expressions'],
    'over 1 MiB' => [fn () => str_pad(lottieBytes(lottieDocument()), 1024 * 1024 + 1, ' '), 'too_large'],
    'not JSON' => [fn () => 'not json at all', 'invalid_json'],
    'a text layer' => [fn () => lottieBytes(lottieDocument(['layers' => [[...lottieDocument()['layers'][0], 'ty' => 5]]])), 'layer_type'],
    'a web address' => [fn () => lottieBytes(lottieDocument(['nm' => 'https://example.invalid/a.json'])), 'external_reference'],
]);

it('refuses .lottie archives, PDFs and binary files named .json as invalid files', function (string $name, callable $bytes) {
    p4UploadLottie($this, $name, $bytes())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => __('media.invalid_file')]);

    expect(MediaAsset::query()->count())->toBe(0);
})->with([
    'a .lottie archive' => ['counting.lottie', fn () => "PK\x03\x04".str_repeat("\0", 64)],
    'a PDF' => ['deck.pdf', fn () => "%PDF-1.7\n".str_repeat('x', 64)],
    'a PNG named .json' => ['picture.json', fn () => pngBytes()],
]);

it('names Lottie animations in the invalid-file message in both languages', function () {
    expect(trans('media.invalid_file', [], 'en'))->toContain('Lottie animation (.json)')
        ->and(trans('media.invalid_file', [], 'bn'))->toContain('Lottie অ্যানিমেশন (.json)')
        ->and(trans('media.lottie.expressions', [], 'bn'))->toBe('এই অ্যানিমেশনে এক্সপ্রেশন আছে। এক্সপ্রেশন ছাড়া আবার এক্সপোর্ট করুন।')
        ->and(trans('media.lottie.expressions', [], 'en'))->toBe('This animation uses expressions. Export it again without expressions.');
});

it('streams a Lottie as application/json with the media headers and ranges', function () {
    $id = p4UploadLottie($this, 'stream.json', lottieBytes(lottieDocument()))->assertCreated()->json('data.id');
    $asset = MediaAsset::query()->findOrFail($id);
    $path = "/api/v1/admin/media/{$id}/file";

    $response = $this->get($path)->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/json')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename="'.$id.'.json"')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; sandbox")
        ->and(array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))))->toEqualCanonicalizing(['private', 'no-cache'])
        ->and($response->headers->get('ETag'))->toBe('"'.$asset->sha256.'"');

    $this->get($path, ['If-None-Match' => '"'.$asset->sha256.'"'])->assertStatus(304);
    $partial = $this->get($path, ['Range' => 'bytes=0-9'])->assertStatus(206);

    expect($partial->headers->get('Content-Range'))->toBe("bytes 0-9/{$asset->size_bytes}");
});

it('lists Lottie media by kind', function () {
    $lottie = lottieMediaFor($this->author, ['label' => 'গোনা']);
    mediaAssetFor($this->author, MediaKind::Image, ['label' => 'ছবি']);

    $this->getJson('/api/v1/admin/media?kind=lottie')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $lottie->id)
        ->assertJsonPath('data.0.kind', 'lottie')
        ->assertJsonPath('data.0.duration_ms', 2000);
});

it('cleans stale Lottie reservations and old orphan Lottie files', function () {
    $disk = Storage::disk('content_media');
    $old = now()->subDays(3)->getTimestamp();

    $stale = lottieMediaFor($this->author, ['status' => MediaStatus::Uploading]);
    DB::table('media_assets')->where('id', $stale->id)->update(['created_at' => now()->subMinutes(61)]);
    $disk->put($stale->storage_path, '{}');
    $stored = p4LottieWithBytes($this->author, lottieBytes(lottieDocument()));
    touch($disk->path($stored->storage_path), $old);
    $orphan = 'lottie/'.newUlid();
    $disk->put($orphan, '{}');
    touch($disk->path($orphan), $old);

    $this->artisan('vth:content-media:clean')->assertSuccessful();

    expect(MediaAsset::query()->pluck('id')->all())->toBe([$stored->id])
        ->and($disk->exists($stale->storage_path))->toBeFalse()
        ->and($disk->exists($orphan))->toBeFalse()
        ->and($disk->exists($stored->storage_path))->toBeTrue();
});

// ---------------------------------------------------------------------------
// Re-validation at save and publish (the rules may tighten)
// ---------------------------------------------------------------------------

it('refuses a save that references a stored Lottie failing the current rules', function () {
    $outline = lessonOutline($this->author, $this->reviewer);
    $draft = lessonDraftVia($this, $this->author, $outline);
    $failing = p4LottieWithBytes($this->author, p4ExpressionBytes());
    $document = lessonDocument($draft);
    $document['variants']['primary'] = [];
    $document['slides'] = slidesInput(['primary' => [slideInput($failing->id, 'lottie')]]);

    saveLessonVia($this, $draft['id'], $document)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'media.unavailable')
        ->assertJsonPath('media_id', $failing->id)
        ->assertJsonPath('field', 'slides.primary.0.translations.bn.visual_media_id')
        ->assertJsonPath('reason', 'expressions');

    expect(DB::table('content_slides')->count())->toBe(0)
        ->and(ContentVersion::query()->findOrFail($draft['id'])->version)->toBe($draft['version']);
});

it('refuses a publish when a referenced Lottie no longer passes the current rules', function () {
    $outline = lessonOutline($this->author, $this->reviewer);
    $valid = p4LottieWithBytes($this->author, lottieBytes(lottieDocument()));
    $document = lessonDocument(['version' => 1, 'topic' => ['id' => $outline['topics'][0]->id], 'exercise' => null, 'concepts' => [['learning_concept_id' => $outline['concepts']['first']->id]]]);
    $document['variants']['primary'] = [];
    $document['slides'] = slidesInput(['primary' => [slideInput($valid->id, 'lottie')]]);
    $inReview = lessonInReviewVia($this, $this->author, $outline, $document);

    // The rules tighten: the stored file now fails them.
    config(['vth.content.media.lottie_max_seconds' => 1]);

    actAs($this, $this->reviewer);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'media.unavailable')
        ->assertJsonPath('media_id', $valid->id)
        ->assertJsonPath('field', 'slides.primary.0.translations.bn.visual_media_id')
        ->assertJsonPath('reason', 'duration');

    expect(ContentVersion::query()->findOrFail($inReview['id'])->status->value)->toBe('in_review');

    config(['vth.content.media.lottie_max_seconds' => 60]);
    $this->postJson(lessonPath($inReview['id'], 'publish'), ['version' => $inReview['version']])->assertOk();
});

it('checks stored Lottie bytes only when a Lottie is referenced', function () {
    $check = new class
    {
        /** @var list<list<array{id: string, field: string}>> */
        public array $calls = [];

        /**
         * @param  list<array{id: string, field: string}>  $references
         */
        public function assert(array $references): void
        {
            $this->calls[] = $references;
        }
    };
    $this->app->instance(StoredLottieCheck::class, $check);
    $outline = lessonOutline($this->author, $this->reviewer);
    $draft = lessonDraftVia($this, $this->author, $outline);
    $image = mediaAssetFor($this->author);
    $lottie = lottieMediaFor($this->author);
    $document = lessonDocument($draft);
    $document['variants']['primary'] = [];
    $document['slides'] = slidesInput(['primary' => [slideInput($image->id)]]);

    $saved = saveLessonVia($this, $draft['id'], $document)->assertOk()->json('data');

    expect($check->calls)->toBe([]);

    $document['version'] = $saved['version'];
    $document['slides'] = slidesInput(['primary' => [slideInput($image->id), slideInput($lottie->id, 'lottie')]]);
    saveLessonVia($this, $draft['id'], $document)->assertOk();

    expect($check->calls)->toBe([[['id' => $lottie->id, 'field' => 'slides.primary.1.translations.bn.visual_media_id']]]);
});

it('reports stored Lottie media that fail the current rules, changing nothing', function () {
    $passing = p4LottieWithBytes($this->author, lottieBytes(lottieDocument()), 'ভালো অ্যানিমেশন');

    $this->artisan('vth:content-media:check-lottie')->assertExitCode(0);

    $failing = p4LottieWithBytes($this->author, p4ExpressionBytes(), 'পুরোনো অ্যানিমেশন');
    $before = MediaAsset::query()->orderBy('id')->get()->toArray();
    $files = Storage::disk('content_media')->allFiles();

    $this->artisan('vth:content-media:check-lottie')
        ->expectsTable(['id', 'label', 'reason'], [[$failing->id, 'পুরোনো অ্যানিমেশন', 'expressions']])
        ->assertExitCode(1);

    expect(MediaAsset::query()->orderBy('id')->get()->toArray())->toBe($before)
        ->and(Storage::disk('content_media')->allFiles())->toBe($files)
        ->and(Storage::disk('content_media')->get($failing->storage_path))->toBe(p4ExpressionBytes())
        ->and($passing->refresh()->status)->toBe(MediaStatus::Stored);
});
