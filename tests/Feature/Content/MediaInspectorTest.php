<?php

/*
| The media inspector and its normalisers (Phase 3, spec §5.11): extension,
| content and signature agreement, the ID3v2 sync-safe size, the MPEG
| Layer III frame-header rules and frame lengths for MPEG-1, 2 and 2.5, and
| the EXIF orientation of JPEGs. A feature test, because the inspector reads
| its limits from config.
*/

require_once __DIR__.'/../../Helpers/Content.php';
require_once __DIR__.'/../../Helpers/Lottie.php';

use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Media\AudioNormalizer;
use App\Modules\Content\Media\ImageNormalizer;
use App\Modules\Content\Media\InspectedMedia;
use App\Modules\Content\Media\MediaInspector;
use Illuminate\Http\UploadedFile;

function inspectMedia(string $name, string $bytes): ?InspectedMedia
{
    return (new MediaInspector)->inspect(UploadedFile::fake()->createWithContent($name, $bytes));
}

/**
 * A Layer III frame header: version bits (3 = MPEG-1, 2 = MPEG-2,
 * 0 = MPEG-2.5), bit-rate index, sample-rate index and padding bit.
 */
function layer3Header(int $version, int $bitrateIndex, int $rateIndex, int $padding = 0, int $layer = 1): string
{
    return "\xFF".chr(0xE0 | ($version << 3) | ($layer << 1) | 1).chr(($bitrateIndex << 4) | ($rateIndex << 2) | ($padding << 1))."\x00";
}

it('accepts only matching extensions, content types and signatures', function (string $name, callable $bytes, ?MediaKind $kind) {
    $inspected = inspectMedia($name, $bytes());

    expect($inspected?->kind)->toBe($kind);
})->with([
    'png' => ['a.png', fn () => pngBytes(), MediaKind::Image],
    'PNG in capitals' => ['A.PNG', fn () => pngBytes(), MediaKind::Image],
    'jpg' => ['a.jpg', fn () => jpegBytes(), MediaKind::Image],
    'jpeg' => ['a.jpeg', fn () => jpegBytes(), MediaKind::Image],
    'mp3' => ['a.mp3', fn () => mp3Bytes(), MediaKind::Audio],
    'png named jpg' => ['a.jpg', fn () => pngBytes(), null],
    'jpeg named png' => ['a.png', fn () => jpegBytes(), null],
    'mp3 named png' => ['a.png', fn () => mp3Bytes(), null],
    'no extension' => ['image', fn () => pngBytes(), null],
    'unknown extension' => ['a.webp', fn () => pngBytes(), null],
    'PNG signature followed by garbage' => ['a.png', fn () => "\x89PNG\r\n\x1a\n".str_repeat('x', 200), null],
    // Phase 4 (spec §5.9): a .json file goes to the Lottie validator.
    'json Lottie' => ['a.json', fn () => lottieBytes(lottieDocument()), MediaKind::Lottie],
    'JSON in capitals' => ['A.JSON', fn () => lottieBytes(lottieDocument()), MediaKind::Lottie],
    'png named json' => ['a.json', fn () => pngBytes(), null],
    'Lottie named png' => ['a.png', fn () => lottieBytes(lottieDocument()), null],
    'a .lottie archive' => ['a.lottie', fn () => "PK\x03\x04".str_repeat("\0", 40), null],
]);

it('routes a .json file to the Lottie validator and keeps its reason', function () {
    $inspector = new MediaInspector;
    $bytes = lottieBytes(lottieDocument(['op' => 90]));
    $lottie = $inspector->inspect(UploadedFile::fake()->createWithContent('a.json', $bytes));

    expect($lottie->kind)->toBe(MediaKind::Lottie)
        ->and($lottie->mimeType)->toBe('application/json')
        ->and($lottie->extension)->toBe('json')
        ->and([$lottie->width, $lottie->height, $lottie->durationMs])->toBe([200, 200, 3000])
        ->and($lottie->size)->toBe(strlen($lottie->bytes))
        ->and($lottie->sha256)->toBe(hash('sha256', $lottie->bytes))
        ->and($lottie->sourceSha256)->toBe(hash('sha256', $bytes))
        ->and($inspector->lastReason())->toBeNull();

    expect($inspector->inspect(UploadedFile::fake()->createWithContent('b.json', lottieBytes(lottieDocument(['fr' => 90])))))->toBeNull()
        ->and($inspector->lastReason())->toBe('frame_rate');

    // Any other refusal has no Lottie reason, and the reason never carries over.
    expect($inspector->inspect(UploadedFile::fake()->createWithContent('c.json', pngBytes())))->toBeNull()
        ->and($inspector->lastReason())->toBeNull()
        ->and(inspectMedia('d.png', pngBytes())->durationMs)->toBeNull();
});

it('describes the normalised output', function () {
    $png = pngBytes(40, 30);
    $image = inspectMedia('a.png', $png);

    expect($image->mimeType)->toBe('image/webp')
        ->and($image->extension)->toBe('webp')
        ->and([$image->width, $image->height])->toBe([40, 30])
        ->and($image->size)->toBe(strlen($image->bytes))
        ->and($image->sha256)->toBe(hash('sha256', $image->bytes))
        ->and($image->sourceSha256)->toBe(hash('sha256', $png));

    $audio = inspectMedia('a.mp3', mp3Bytes(12));

    expect($audio->mimeType)->toBe('audio/mpeg')
        ->and($audio->extension)->toBe('mp3')
        ->and($audio->width)->toBeNull()
        ->and($audio->height)->toBeNull()
        ->and($audio->size)->toBe(12 * 417);
});

it('reads the sync-safe size of an ID3v2 tag, with its footer', function () {
    // Size bytes 0x00 0x00 0x02 0x01 → (2 << 7) | 1 = 257.
    $header = 'ID3'."\x04\x00\x00"."\x00\x00\x02\x01";

    expect(AudioNormalizer::id3v2Size($header.str_repeat('x', 300)))->toBe(267)
        ->and(AudioNormalizer::id3v2Size('ID3'."\x04\x00\x10"."\x00\x00\x02\x01".str_repeat('x', 300)))->toBe(277)
        ->and(AudioNormalizer::id3v2Size('ID3'."\x04\x00\x00"."\x00\x00\x80\x01".str_repeat('x', 300)))->toBe(0)
        ->and(AudioNormalizer::id3v2Size(str_repeat("\xFF", 20)))->toBe(0);
});

it('accepts only valid Layer III frame headers', function (string $header, bool $valid) {
    expect(AudioNormalizer::frameHeader($header) !== null)->toBe($valid);
})->with([
    'MPEG-1 128 kbit/s 44.1 kHz' => [layer3Header(3, 9, 0), true],
    'MPEG-2 64 kbit/s 22.05 kHz' => [layer3Header(2, 8, 0), true],
    'MPEG-2.5 8 kbit/s 8 kHz' => [layer3Header(0, 1, 2), true],
    'reserved version' => [layer3Header(1, 9, 0), false],
    'layer II' => [layer3Header(3, 9, 0, 0, 2), false],
    'layer I' => [layer3Header(3, 9, 0, 0, 3), false],
    'free bit rate' => [layer3Header(3, 0, 0), false],
    'bad bit rate' => [layer3Header(3, 15, 0), false],
    'reserved sample rate' => [layer3Header(3, 9, 3), false],
    'no sync' => ["\xFF\x1B\x90\x64", false],
    'too short' => ["\xFF\xFB", false],
]);

it('computes frame lengths for MPEG-1, 2 and 2.5', function (string $header, string $version, int $length) {
    $frame = AudioNormalizer::frameHeader($header);

    expect($frame['version'])->toBe($version)
        ->and($frame['length'])->toBe($length);
})->with([
    'MPEG-1 128 kbit/s 44.1 kHz' => [layer3Header(3, 9, 0), '1', 417],
    'MPEG-1 128 kbit/s 44.1 kHz padded' => [layer3Header(3, 9, 0, 1), '1', 418],
    'MPEG-1 320 kbit/s 48 kHz' => [layer3Header(3, 14, 1), '1', 960],
    'MPEG-2 64 kbit/s 22.05 kHz' => [layer3Header(2, 8, 0), '2', 208],
    'MPEG-2 160 kbit/s 16 kHz' => [layer3Header(2, 14, 2), '2', 720],
    'MPEG-2.5 8 kbit/s 8 kHz' => [layer3Header(0, 1, 2), '2.5', 72],
    'MPEG-2.5 32 kbit/s 11.025 kHz' => [layer3Header(0, 4, 0), '2.5', 208],
]);

it('walks consecutive frames of each MPEG version and stops at the first non-frame', function (string $header) {
    $length = AudioNormalizer::frameHeader($header)['length'];
    $frame = $header.str_repeat("\0", $length - 4);
    $frames = str_repeat($frame, 30);

    $result = AudioNormalizer::normalize($frames.'TAG'.str_repeat("\0", 20), 10);

    expect($result['frames'])->toBe(30)
        ->and($result['bytes'])->toBe($frames);
})->with([
    'MPEG-1' => [layer3Header(3, 9, 0)],
    'MPEG-2' => [layer3Header(2, 8, 0)],
    'MPEG-2.5' => [layer3Header(0, 4, 0)],
]);

it('requires ten frames covering 95% of the bytes after the ID3v2 tag', function () {
    $frame = layer3Header(3, 9, 0).str_repeat("\0", 413);

    expect(AudioNormalizer::normalize(str_repeat($frame, 10), 10))->not->toBeNull()
        ->and(AudioNormalizer::normalize(str_repeat($frame, 9), 10))->toBeNull()
        ->and(AudioNormalizer::normalize(str_repeat($frame, 20).str_repeat('x', 400), 10))->not->toBeNull()
        ->and(AudioNormalizer::normalize(str_repeat($frame, 20).str_repeat('x', 500), 10))->toBeNull()
        ->and(AudioNormalizer::normalize('x'.str_repeat($frame, 20), 10))->toBeNull()
        ->and(AudioNormalizer::normalize(mp3Bytes(20, true), 10)['bytes'])->toBe(str_repeat("\xFF\xFB\x90\x64".str_repeat("\0", 413), 20));
});

it('applies the EXIF orientation of a JPEG to the scaled image', function (int $orientation, array $size) {
    $jpeg = jpegBytes(64, 32, false, $orientation);
    $inspected = inspectMedia('turned.jpg', $jpeg);

    expect([$inspected->width, $inspected->height])->toBe($size);
})->with([
    'upright' => [1, [64, 32]],
    'rotated 180°' => [3, [64, 32]],
    'rotated 90° clockwise' => [6, [32, 64]],
    'rotated 90° counter-clockwise' => [8, [32, 64]],
    'transposed' => [5, [32, 64]],
])->skip(! function_exists('exif_read_data'), 'exif is not loaded');

it('reads orientation 1 from a JPEG without EXIF', function () {
    $file = UploadedFile::fake()->createWithContent('plain.jpg', jpegBytes());

    expect(ImageNormalizer::orientation($file->getRealPath()))->toBe(1);
});

it('turns the pixels, not just the size, for orientation 6', function () {
    // Left half red, right half blue; after a 90° clockwise turn the top is red.
    $image = imagecreatetruecolor(40, 20);
    imagefilledrectangle($image, 0, 0, 19, 19, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 20, 0, 39, 19, (int) imagecolorallocate($image, 0, 0, 255));

    $turned = ImageNormalizer::orient($image, 6);
    $top = imagecolorsforindex($turned, imagecolorat($turned, 10, 2));
    $bottom = imagecolorsforindex($turned, imagecolorat($turned, 10, 37));

    expect([imagesx($turned), imagesy($turned)])->toBe([20, 40])
        ->and($top['red'])->toBeGreaterThan(200)
        ->and($bottom['blue'])->toBeGreaterThan(200);
});
