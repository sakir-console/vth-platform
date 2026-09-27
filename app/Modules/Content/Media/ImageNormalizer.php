<?php

namespace App\Modules\Content\Media;

use GdImage;
use Throwable;

/**
 * Re-encodes an inspected PNG or JPEG as WebP in memory (spec §5.11, steps
 * 4–8). The file is decoded with the decoder of its own type only, palette
 * and grayscale images become truecolour with alpha kept, the longest side
 * is scaled to the output limit (the decoded source is freed at once), a
 * JPEG's EXIF orientation is applied to the scaled image, and the result is
 * encoded as lossless WebP (PNG) or at the configured quality (JPEG). No
 * metadata survives: WebP is written from pixels only. Nothing is written
 * to disk.
 */
final class ImageNormalizer
{
    /**
     * @return array{bytes: string, width: int, height: int}|null
     */
    public static function normalize(string $path, int $imageType): ?array
    {
        $source = self::decode($path, $imageType);

        if ($source === null) {
            return null;
        }

        $image = self::scale($source, (int) config('vth.content.media.image_output_max_side'));

        if ($image === null) {
            return null;
        }

        if ($imageType === IMAGETYPE_JPEG) {
            $image = self::orient($image, self::orientation($path));
        }

        $bytes = self::encode($image, $imageType === IMAGETYPE_PNG ? IMG_WEBP_LOSSLESS : (int) config('vth.content.media.jpeg_quality'));
        $width = imagesx($image);
        $height = imagesy($image);
        imagedestroy($image);

        if ($bytes === null || strlen($bytes) > (int) config('vth.content.media.image_output_max_bytes')) {
            return null;
        }

        return ['bytes' => $bytes, 'width' => $width, 'height' => $height];
    }

    /**
     * The EXIF orientation (1–8) of a JPEG, or 1 when it has none or EXIF
     * cannot be read.
     */
    public static function orientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        try {
            $exif = @exif_read_data($path, 'IFD0');
        } catch (Throwable) {
            return 1;
        }

        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($orientation) && $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /**
     * Applies an EXIF orientation, so the result is upright. Rotation angles
     * are counter-clockwise, as imagerotate() expects.
     */
    public static function orient(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, $orientation === 5 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        if ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 6, 7 => 270,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);
        self::keepAlpha($rotated);

        return $rotated;
    }

    private static function decode(string $path, int $imageType): ?GdImage
    {
        try {
            $image = match ($imageType) {
                IMAGETYPE_PNG => @imagecreatefrompng($path),
                IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
                default => false,
            };
        } catch (Throwable) {
            return null;
        }

        if (! $image instanceof GdImage) {
            return null;
        }

        // Indexed and grayscale PNGs decode as palette images, which WebP cannot encode.
        if (! imageistruecolor($image) && ! imagepalettetotruecolor($image)) {
            imagedestroy($image);

            return null;
        }

        self::keepAlpha($image);

        return $image;
    }

    private static function scale(GdImage $source, int $maxSide): ?GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $longest = max($width, $height);

        if ($longest <= $maxSide) {
            return $source;
        }

        $ratio = $maxSide / $longest;
        $scaled = imagescale($source, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        imagedestroy($source);

        if (! $scaled instanceof GdImage) {
            return null;
        }

        self::keepAlpha($scaled);

        return $scaled;
    }

    private static function encode(GdImage $image, int $quality): ?string
    {
        ob_start();

        try {
            $written = @imagewebp($image, null, $quality);
        } catch (Throwable) {
            $written = false;
        }

        $bytes = (string) ob_get_clean();

        return $written === true && $bytes !== '' ? $bytes : null;
    }

    private static function keepAlpha(GdImage $image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
    }
}
