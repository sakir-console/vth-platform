<?php

/*
| The content media library (Phase 3, spec §5.11, §6.2 routes 29–31, §6.3):
| image re-encoding to WebP with metadata dropped, MP3 frame extraction,
| refused formats, the three-step upload with its failure paths, the
| authorised stream (headers, ETag, Range), throttling, the hourly cleanup
| and the list.
*/

require_once __DIR__.'/../../Helpers/Content.php';
require_once __DIR__.'/../../Helpers/Features.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Models\MediaAsset;
use App\Support\Audit\AuditLog;
use Illuminate\Filesystem\FilesystemAdapter;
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
    actAs($this, $this->author);
});

function uploadMedia(TestCase $test, string $name, string $bytes, string $label = 'পরীক্ষার ছবি'): TestResponse
{
    return $test->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent($name, $bytes), 'label' => $label], ['Accept' => 'application/json']);
}

function storedBytes(string $id): string
{
    $asset = MediaAsset::query()->findOrFail($id);

    return (string) Storage::disk('content_media')->get($asset->storage_path);
}

/** One silent MPEG-1 Layer III frame of 417 bytes (128 kbit/s, 44.1 kHz). */
function mp3Frame(): string
{
    return "\xFF\xFB\x90\x64".str_repeat("\0", 413);
}

/**
 * A PNG written by hand, so bit depths and colour types GD never writes can
 * be tested. $rows are the raw scanlines without filter bytes.
 *
 * @param  list<string>  $rows
 */
function rawPng(int $width, int $height, int $bitDepth, int $colorType, array $rows): string
{
    $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $raw = implode('', array_map(fn (string $row): string => "\0".$row, $rows));

    return "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', $width, $height, $bitDepth, $colorType, 0, 0, 0))
        .$chunk('IDAT', (string) gzcompress($raw))
        .$chunk('IEND', '');
}

function gdBytes(callable $encode, int $width = 32, int $height = 32, bool $palette = false, bool $interlace = false): string
{
    $image = $palette ? imagecreate($width, $height) : imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 20, 140, 90));

    if ($interlace) {
        imageinterlace($image, true);
    }

    ob_start();
    $encode($image);

    return (string) ob_get_clean();
}

it('re-encodes a PNG as lossless WebP, keeping its dimensions, and answers the exact shape', function () {
    $png = pngBytes(64, 48);
    $body = uploadMedia($this, 'shape.png', $png)
        ->assertCreated()
        ->assertExactJsonStructure(['data' => ['id', 'kind', 'mime_type', 'size_bytes', 'width', 'height', 'duration_ms', 'label', 'uploaded_by' => ['id', 'display_name'], 'created_at', 'url']])
        ->assertJsonPath('data.kind', 'image')
        ->assertJsonPath('data.mime_type', 'image/webp')
        ->assertJsonPath('data.width', 64)
        ->assertJsonPath('data.height', 48)
        ->assertJsonPath('data.duration_ms', null)
        ->assertJsonPath('data.label', 'পরীক্ষার ছবি')
        ->assertJsonPath('data.uploaded_by.id', $this->author->id)
        ->json('data');

    $asset = MediaAsset::query()->findOrFail($body['id']);
    $bytes = storedBytes($body['id']);

    expect($body['url'])->toBe("/api/v1/admin/media/{$body['id']}/file")
        ->and($asset->status)->toBe(MediaStatus::Stored)
        ->and($asset->storage_path)->toBe('image/'.$body['id'])
        ->and($asset->disk)->toBe('content_media')
        ->and($asset->sha256)->toBe(hash('sha256', $bytes))
        ->and($asset->source_sha256)->toBe(hash('sha256', $png))
        ->and($asset->size_bytes)->toBe(strlen($bytes))
        ->and($body['size_bytes'])->toBe(strlen($bytes))
        ->and($asset->scan_status)->toBe('not_scanned')
        ->and(substr($bytes, 0, 4))->toBe('RIFF')
        ->and(substr($bytes, 8, 4))->toBe('WEBP')
        ->and(substr($bytes, 12, 4))->toBe('VP8L');

    $audit = AuditLog::query()->where('event', 'media_asset.uploaded')->sole();

    expect($audit->subject_id)->toBe($body['id'])
        ->and(array_keys($audit->properties))->toEqualCanonicalizing(['media_id', 'kind', 'mime_type', 'size_bytes', 'sha256']);
});

it('scales a large image so its longest side is at most 1600 pixels', function () {
    $body = uploadMedia($this, 'wide.png', pngBytes(3200, 1600))->assertCreated()->json('data');

    expect([$body['width'], $body['height']])->toBe([1600, 800]);
});

it('keeps the transparent pixel of an indexed PNG with tRNS', function () {
    $image = imagecreate(32, 32);
    imagecolorallocate($image, 200, 10, 10);
    $clear = imagecolorallocate($image, 0, 0, 0);
    imagecolortransparent($image, (int) $clear);
    imagesetpixel($image, 0, 0, (int) $clear);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $id = uploadMedia($this, 'indexed.png', $png)->assertCreated()->json('data.id');
    $webp = imagecreatefromstring(storedBytes($id));

    expect(imagecolorsforindex($webp, imagecolorat($webp, 0, 0))['alpha'])->toBe(127)
        ->and(imagecolorsforindex($webp, imagecolorat($webp, 5, 5))['alpha'])->toBe(0);
});

it('accepts or refuses unusual image encodings on file, never with a server error', function (callable $bytes, string $name) {
    $response = uploadMedia($this, $name, $bytes());

    expect($response->status())->toBeIn([201, 422]);

    if ($response->status() === 422) {
        $response->assertJsonPath('code', 'validation.failed')->assertJsonValidationErrors(['file' => __('media.invalid_file')]);
    }
})->with([
    'grayscale PNG' => [fn () => rawPng(20, 20, 8, 0, array_fill(0, 20, str_repeat("\x80", 20))), 'gray.png'],
    '16-bit PNG' => [fn () => rawPng(20, 20, 16, 2, array_fill(0, 20, str_repeat("\x12\x34\x56\x78\x9a\xbc", 20))), 'deep.png'],
    'interlaced PNG' => [fn () => gdBytes(fn ($image) => imagepng($image), interlace: true), 'interlaced.png'],
    'palette PNG' => [fn () => gdBytes(fn ($image) => imagepng($image), palette: true), 'palette.png'],
    'progressive JPEG' => [fn () => gdBytes(fn ($image) => imagejpeg($image, null, 90), interlace: true), 'progressive.jpg'],
    'JPEG declaring four (CMYK) components' => [function () {
        $jpeg = jpegBytes(32, 32);
        $sof = strpos($jpeg, "\xFF\xC0");

        // Nf = 4 in the frame header; the scan data no longer matches it.
        return substr($jpeg, 0, $sof + 9)."\x04".substr($jpeg, $sof + 10);
    }, 'cmyk.jpg'],
]);

it('keeps memory within bounds for the largest images', function (callable $bytes, string $name, array $stored) {
    $content = $bytes();
    gc_collect_cycles();
    $before = memory_get_usage(true);
    memory_reset_peak_usage();

    $body = uploadMedia($this, $name, $content)->assertCreated()->json('data');
    $rise = memory_get_peak_usage(true) - $before;

    expect([$body['width'], $body['height']])->toBe($stored)
        ->and($rise)->toBeLessThan(160 * 1024 * 1024);
})->with([
    '4096 × 4096 PNG' => [fn () => pngBytes(4096, 4096), 'huge.png', [1600, 1600]],
    '4096 × 3072 JPEG with EXIF orientation 6' => [fn () => jpegBytes(4096, 3072, false, 6), 'rotated.jpg', function_exists('exif_read_data') ? [1200, 1600] : [1600, 1200]],
]);

it('drops EXIF and every other JPEG segment', function () {
    $jpeg = jpegBytes(64, 48, true);
    expect($jpeg)->toContain(GPS_FIXTURE_MARKER);

    $bytes = storedBytes(uploadMedia($this, 'gps.jpg', $jpeg)->assertCreated()->json('data.id'));

    expect($bytes)->not->toContain(GPS_FIXTURE_MARKER)
        ->and($bytes)->not->toContain('Exif')
        ->and(substr($bytes, 12, 4))->toBe('VP8 ');
});

it('refuses a file over 5 MB with the size rule before any inspection', function () {
    $this->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->create('big.png', 6 * 1024), 'label' => 'বড়'], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file', [__('validation.max.file', ['attribute' => __('media.fields.file'), 'max' => 5120])]);

    expect(MediaAsset::query()->count())->toBe(0);
});

it('refuses a reservation beyond the library size with 503 and leaves no row', function () {
    config(['vth.content.media.max_total_bytes' => 10]);

    uploadMedia($this, 'full.png', pngBytes())
        ->assertStatus(503)
        ->assertJsonPath('code', 'media.storage_failed');

    expect(MediaAsset::query()->count())->toBe(0)
        ->and(Storage::disk('content_media')->allFiles())->toBe([]);
});

it('stores only the MPEG frames of an MP3', function () {
    $frames = str_repeat(mp3Frame(), 40);
    $ape = 'APETAGEX'.pack('V', 2000).pack('V', 0).pack('V', 0).pack('V', 0).str_repeat("\0", 8);
    $id3 = 'ID3'."\x04\x00\x00\x00\x00\x00\x05".'abcde';
    $mp3 = $frames.$ape.$id3.'<html>oops</html>';

    $body = uploadMedia($this, 'voice.mp3', $mp3, 'কণ্ঠ')->assertCreated()
        ->assertJsonPath('data.kind', 'audio')
        ->assertJsonPath('data.mime_type', 'audio/mpeg')
        ->assertJsonPath('data.width', null)
        ->assertJsonPath('data.height', null)
        ->json('data');

    $asset = MediaAsset::query()->findOrFail($body['id']);

    expect(storedBytes($body['id']))->toBe($frames)
        ->and($asset->storage_path)->toBe('audio/'.$body['id'])
        ->and($asset->size_bytes)->toBe(strlen($frames))
        ->and($asset->source_sha256)->toBe(hash('sha256', $mp3));
});

it('strips ID3v2 and ID3v1 tags from an MP3', function () {
    $mp3 = mp3Bytes(20, true);
    expect($mp3)->toContain(ID3_FIXTURE_MARKER);

    $bytes = storedBytes(uploadMedia($this, 'tagged.mp3', $mp3)->assertCreated()->json('data.id'));

    expect($bytes)->toBe(str_repeat(mp3Frame(), 20))
        ->and($bytes)->not->toContain(ID3_FIXTURE_MARKER)
        ->and($bytes)->not->toContain('TAG');
});

it('refuses an MP3 with too much trailing data or too few frames', function (callable $bytes) {
    uploadMedia($this, 'bad.mp3', $bytes())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file' => __('media.invalid_file')]);

    expect(MediaAsset::query()->count())->toBe(0);
})->with([
    'over 5% trailing bytes' => [fn () => str_repeat(mp3Frame(), 20).str_repeat('x', 1000)],
    'nine frames' => [fn () => str_repeat(mp3Frame(), 9)],
]);

it('refuses every format outside PNG, JPEG and MP3, and files outside the limits', function (callable $bytes, string $name, array $config = []) {
    config($config);

    uploadMedia($this, $name, $bytes())
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation.failed')
        ->assertJsonValidationErrors(['file' => __('media.invalid_file')]);

    expect(MediaAsset::query()->count())->toBe(0);
})->with([
    'SVG' => [fn () => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>', 'drawing.svg'],
    'SVG named .png' => [fn () => '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>', 'drawing.png'],
    'GIF' => [fn () => gdBytes(fn ($image) => imagegif($image)), 'moving.gif'],
    'GIF named .png' => [fn () => gdBytes(fn ($image) => imagegif($image)), 'moving.png'],
    'WebP input' => [fn () => gdBytes(fn ($image) => imagewebp($image)), 'picture.webp'],
    'WebP named .png' => [fn () => gdBytes(fn ($image) => imagewebp($image)), 'picture.png'],
    'BMP' => [fn () => gdBytes(fn ($image) => imagebmp($image)), 'picture.bmp'],
    'MP4' => [fn () => "\0\0\0\x18ftypmp42\0\0\0\0mp42isom".str_repeat("\0", 64), 'clip.mp4'],
    'WAV' => [fn () => 'RIFF'.pack('V', 36).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', 0), 'sound.wav'],
    'OGG' => [fn () => 'OggS'.str_repeat("\0", 60), 'sound.ogg'],
    'PDF' => [fn () => TEST_PDF, 'book.pdf'],
    'text renamed .png' => [fn () => 'just some text', 'notes.png'],
    'JPEG bytes named .png' => [fn () => jpegBytes(), 'photo.png'],
    'PNG bytes named .mp3' => [fn () => pngBytes(), 'song.mp3'],
    'side over 4096' => [fn () => pngBytes(4100, 16), 'tall.png'],
    'side under 16' => [fn () => pngBytes(15, 40), 'thin.png'],
    'over the pixel limit' => [fn () => pngBytes(64, 48), 'many.png', ['vth.content.media.image_max_pixels' => 3000]],
    'MP3 over 4 MB' => [fn () => str_repeat(mp3Frame(), intdiv(4 * 1024 * 1024, 417) + 50), 'long.mp3'],
    'ID3 tag with no frame' => [fn () => 'ID3'."\x03\x00\x00\x00\x00\x00\x0a".str_repeat('x', 10), 'empty.mp3'],
]);

it('streams a stored asset with the exact headers, ETag revalidation and byte ranges', function () {
    $id = uploadMedia($this, 'stream.png', pngBytes())->assertCreated()->json('data.id');
    $asset = MediaAsset::query()->findOrFail($id);
    $path = "/api/v1/admin/media/{$id}/file";

    $response = $this->get($path)->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/webp')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename="'.$id.'.webp"')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Security-Policy'))->toBe("default-src 'none'; sandbox")
        ->and(array_map('trim', explode(',', (string) $response->headers->get('Cache-Control'))))->toEqualCanonicalizing(['private', 'no-cache'])
        ->and($response->headers->get('ETag'))->toBe('"'.$asset->sha256.'"')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Cross-Origin-Resource-Policy'))->toBe('same-origin')
        ->and($response->headers->get('Accept-Ranges'))->toBe('bytes')
        ->and($response->headers->has('Last-Modified'))->toBeFalse()
        ->and((int) $response->headers->get('Content-Length'))->toBe($asset->size_bytes);

    $this->get($path, ['If-None-Match' => '"'.$asset->sha256.'"'])->assertStatus(304);
    $this->get($path, ['If-None-Match' => '"'.str_repeat('0', 64).'"'])->assertOk();

    $partial = $this->get($path, ['Range' => 'bytes=0-9'])->assertStatus(206);
    expect($partial->headers->get('Content-Range'))->toBe("bytes 0-9/{$asset->size_bytes}")
        ->and((int) $partial->headers->get('Content-Length'))->toBe(10);

    $this->get($path, ['Range' => 'bytes='.($asset->size_bytes + 10).'-'.($asset->size_bytes + 20)])->assertStatus(416);
});

it('authorises every stream before answering 304', function () {
    $id = uploadMedia($this, 'private.png', pngBytes())->assertCreated()->json('data.id');
    $etag = '"'.MediaAsset::query()->findOrFail($id)->sha256.'"';
    $path = "/api/v1/admin/media/{$id}/file";

    actAs($this, globalAdmin())->get($path)->assertOk();

    [$institute] = readyInstitute();
    [$teacher] = instructorMember($institute);
    actAs($this, $teacher)->getJson($path, ['If-None-Match' => $etag])->assertForbidden()->assertJsonPath('code', 'auth.forbidden');

    app('auth')->forgetGuards();
    $this->flushSession();
    $this->withoutToken()->getJson($path, ['If-None-Match' => $etag])->assertUnauthorized();
});

it('never streams an uploading reservation', function () {
    $asset = mediaAssetFor($this->author, MediaKind::Image, ['status' => MediaStatus::Uploading]);
    Storage::disk('content_media')->put($asset->storage_path, 'bytes');

    $this->getJson("/api/v1/admin/media/{$asset->id}/file")->assertNotFound();
    $this->getJson('/api/v1/admin/media/'.newUlid().'/file')->assertNotFound();
});

it('limits uploads per hour', function () {
    // The default is 300 an hour (D-189); the limiter reads the configuration on every request.
    config(['vth.content.media.uploads_per_hour' => 60]);

    for ($i = 0; $i < 60; $i++) {
        uploadMedia($this, 'notes.png', 'not an image')->assertUnprocessable();
    }

    uploadMedia($this, 'notes.png', 'not an image')->assertStatus(429)->assertJsonPath('code', 'http.rate_limited');
});

it('removes the reservation when the file cannot be written', function () {
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('put')->andThrow(new RuntimeException('disk full'));
    $disk->shouldReceive('delete')->andReturnTrue();
    Storage::set('content_media', $disk);

    uploadMedia($this, 'lost.png', pngBytes())
        ->assertStatus(503)
        ->assertJsonPath('code', 'media.storage_failed');

    expect(MediaAsset::query()->count())->toBe(0);
});

it('answers 409 and deletes the file when the reservation disappears before it is finalised', function () {
    $real = Storage::disk('content_media');
    $disk = Mockery::mock($real);
    $disk->shouldReceive('put')->andReturnUsing(function (string $path, string $bytes) use ($real) {
        // The cleanup removes the reservation while the file is written.
        DB::table('media_assets')->delete();

        return $real->put($path, $bytes);
    });
    Storage::set('content_media', $disk);

    uploadMedia($this, 'raced.png', pngBytes())
        ->assertConflict()
        ->assertJsonPath('code', 'resource.conflict');

    expect(MediaAsset::query()->count())->toBe(0)
        ->and($real->allFiles())->toBe([])
        ->and(AuditLog::query()->where('event', 'media_asset.uploaded')->count())->toBe(0);
});

it('cleans stale reservations and old orphan files, and nothing else', function () {
    $disk = Storage::disk('content_media');
    $old = now()->subDays(3)->getTimestamp();
    $age = fn (string $path) => touch($disk->path($path), $old);

    $stale = mediaAssetFor($this->author, MediaKind::Image, ['status' => MediaStatus::Uploading]);
    DB::table('media_assets')->where('id', $stale->id)->update(['created_at' => now()->subMinutes(61)]);
    $disk->put($stale->storage_path, 'stale');

    $fresh = mediaAssetFor($this->author, MediaKind::Audio, ['status' => MediaStatus::Uploading]);
    $disk->put($fresh->storage_path, 'fresh');

    $stored = mediaAssetFor($this->author);
    DB::table('media_assets')->where('id', $stored->id)->update(['created_at' => now()->subDays(3)]);
    $disk->put($stored->storage_path, 'stored');
    $age($stored->storage_path);

    $orphan = 'audio/'.newUlid();
    $disk->put($orphan, 'orphan');
    $age($orphan);

    $recentOrphan = 'image/'.newUlid();
    $disk->put($recentOrphan, 'recent');

    $notes = 'notes.txt';
    $disk->put($notes, 'keep');
    $age($notes);

    $nested = newUlid().'/'.newUlid();
    $disk->put($nested, 'keep');
    $age($nested);

    $this->artisan('vth:content-media:clean')->assertSuccessful();

    expect(MediaAsset::query()->pluck('id')->sort()->values()->all())->toBe(collect([$fresh->id, $stored->id])->sort()->values()->all())
        ->and($disk->exists($stale->storage_path))->toBeFalse()
        ->and($disk->exists($orphan))->toBeFalse()
        ->and($disk->exists($fresh->storage_path))->toBeTrue()
        ->and($disk->exists($stored->storage_path))->toBeTrue()
        ->and($disk->exists($recentOrphan))->toBeTrue()
        ->and($disk->exists($notes))->toBeTrue()
        ->and($disk->exists($nested))->toBeTrue();

    $audit = AuditLog::query()->where('event', 'media_asset.cleaned')->sole();

    expect($audit->actor_type)->toBe('system')
        ->and($audit->subject_id)->toBe($stale->id)
        ->and($audit->properties)->toEqual(['media_id' => $stale->id, 'kind' => 'image']);
});

it('lists stored media only, filtered by kind and label, newest first', function () {
    $image = mediaAssetFor($this->author, MediaKind::Image, ['label' => 'বাগানের ছবি']);
    $audio = mediaAssetFor($this->author, MediaKind::Audio, ['label' => 'কবিতার অডিও']);
    DB::table('media_assets')->where('id', $image->id)->update(['created_at' => now()->subMinute()]);
    mediaAssetFor($this->author, MediaKind::Image, ['status' => MediaStatus::Uploading, 'label' => 'বাগানের অসমাপ্ত']);

    $this->getJson('/api/v1/admin/media')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.id', $audio->id)
        ->assertJsonPath('data.1.id', $image->id)
        ->assertJsonPath('data.1.url', "/api/v1/admin/media/{$image->id}/file");

    $this->getJson('/api/v1/admin/media?kind=audio')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $audio->id);
    $this->getJson('/api/v1/admin/media?q='.urlencode('বাগান'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $image->id);
    $this->getJson('/api/v1/admin/media?per_page=1&page=2')->assertOk()->assertJsonPath('meta.last_page', 2)->assertJsonPath('data.0.id', $image->id);
    $this->getJson('/api/v1/admin/media?kind=lottie')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/admin/media?kind=video')->assertUnprocessable()->assertJsonValidationErrors(['kind']);

    $animation = mediaAssetFor($this->author, MediaKind::Lottie, ['mime_type' => 'application/json', 'width' => 200, 'height' => 200, 'duration_ms' => 2000, 'label' => 'আমের অ্যানিমেশন']);

    $this->getJson('/api/v1/admin/media?kind=lottie')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $animation->id)
        ->assertJsonPath('data.0.kind', 'lottie')
        ->assertJsonPath('data.0.mime_type', 'application/json')
        ->assertJsonPath('data.0.duration_ms', 2000);
});

it('refuses uploads without the author permission', function () {
    actAs($this, curriculumReviewer())->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent('a.png', pngBytes()), 'label' => 'x'], ['Accept' => 'application/json'])
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.forbidden');

    actAs($this, globalAdmin())->post('/api/v1/admin/media', ['file' => UploadedFile::fake()->createWithContent('a.png', pngBytes()), 'label' => 'x'], ['Accept' => 'application/json'])
        ->assertForbidden();

    expect(MediaAsset::query()->count())->toBe(0);
});
