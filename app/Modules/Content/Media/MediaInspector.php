<?php

namespace App\Modules\Content\Media;

use App\Modules\Content\Enums\MediaKind;
use finfo;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Accepts a PNG or JPEG image or an MP3 audio file for the content media
 * library and normalises it in memory (spec §5.11):
 *
 * - the extension must be png, jpg, jpeg or mp3, and the MIME type that
 *   finfo detects from the content must be the extension's;
 * - an image must also be reported as the same type by getimagesize(), and
 *   its sides (16–4096) and pixel count (≤ 16,777,216) are checked before
 *   anything is decoded; it is then re-encoded as WebP (ImageNormalizer);
 * - an audio file keeps only its chain of MPEG audio frames
 *   (AudioNormalizer).
 *
 * Only the upload's own temporary file (managed by PHP) is read, and no file
 * is written, so there is nothing to clean up on any path. Any failure
 * answers null; the rule turns it into 422 on `file`.
 */
final class MediaInspector
{
    /** @var array<string, string> */
    public const EXTENSIONS = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'mp3' => 'audio/mpeg'];

    public function inspect(UploadedFile $file): ?InspectedMedia
    {
        $path = $file->isValid() ? $file->getRealPath() : false;
        $expected = self::EXTENSIONS[strtolower($file->getClientOriginalExtension())] ?? null;
        $size = $file->getSize();

        if ($path === false || $expected === null || ! is_int($size) || $size <= 0) {
            return null;
        }

        try {
            $detected = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        } catch (Throwable) {
            return null;
        }

        if ($detected !== $expected) {
            return null;
        }

        return $expected === 'audio/mpeg' ? $this->audio($path, $size) : $this->image($path, $size, $expected);
    }

    private function image(string $path, int $size, string $mimeType): ?InspectedMedia
    {
        $limits = (array) config('vth.content.media');

        if ($size > (int) $limits['image_max_bytes']) {
            return null;
        }

        try {
            $info = @getimagesize($path);
        } catch (Throwable) {
            return null;
        }

        $type = $mimeType === 'image/png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;

        if (! is_array($info) || $info[2] !== $type) {
            return null;
        }

        [$width, $height] = [(int) $info[0], (int) $info[1]];
        $min = (int) $limits['image_min_side'];
        $max = (int) $limits['image_max_side'];

        // Checked before decoding: a decoded truecolour image takes 4 bytes per pixel.
        if ($width < $min || $height < $min || $width > $max || $height > $max || $width * $height > (int) $limits['image_max_pixels']) {
            return null;
        }

        $normalized = ImageNormalizer::normalize($path, $type);

        if ($normalized === null) {
            return null;
        }

        return new InspectedMedia(
            MediaKind::Image,
            'image/webp',
            'webp',
            $normalized['bytes'],
            strlen($normalized['bytes']),
            hash('sha256', $normalized['bytes']),
            (string) hash_file('sha256', $path),
            $normalized['width'],
            $normalized['height'],
        );
    }

    private function audio(string $path, int $size): ?InspectedMedia
    {
        if ($size > (int) config('vth.content.media.audio_max_bytes')) {
            return null;
        }

        $bytes = @file_get_contents($path);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $normalized = AudioNormalizer::normalize($bytes, (int) config('vth.content.media.audio_min_frames'));

        if ($normalized === null) {
            return null;
        }

        return new InspectedMedia(
            MediaKind::Audio,
            'audio/mpeg',
            'mp3',
            $normalized['bytes'],
            strlen($normalized['bytes']),
            hash('sha256', $normalized['bytes']),
            hash('sha256', $bytes),
            null,
            null,
        );
    }
}
