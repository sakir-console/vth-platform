<?php

/**
 * Builds responsive image derivatives from resources/images/originals.
 *
 *   php scripts/images/build-derivatives.php
 *
 * Originals are never modified. For every configured width that does not
 * exceed the original width (no upscaling) a WebP and a fallback (progressive
 * JPEG, or PNG for images with transparency) are written to
 * resources/images/derived, preserving the aspect ratio. A manifest records
 * dimensions and file sizes for the frontend and the completion report.
 */
if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
    fwrite(STDERR, "GD with WebP support is required.\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
$source = $root.'/resources/images/originals';
$target = $root.'/resources/images/derived';

$images = [
    'hero-student-app' => ['file' => 'hero-student-app.jpg', 'widths' => [640, 960, 1376]],
    'siblings-shared-phone' => ['file' => 'siblings-shared-phone.jpg', 'widths' => [480, 800, 1200]],
    'students-school' => ['file' => 'students-school.jpg', 'widths' => [480, 800, 1200]],
    'study-group-textbook' => ['file' => 'study-group-textbook.jpg', 'widths' => [480, 800, 1200]],
    'teacher-classroom' => ['file' => 'teacher-classroom.jpg', 'widths' => [480, 800, 1200]],
    'vth-logo' => ['file' => 'vth-logo.png', 'widths' => [120, 240, 480]],
    // The homepage's credit strip (owner request 2026-10-27): shown at about 76 px.
    'partner-diu-ice' => ['file' => 'partner-diu-ice.jpg', 'widths' => [96, 192, 384]],
    'partner-cab' => ['file' => 'partner-cab.jpg', 'widths' => [96, 192, 384]],
];

const WEBP_QUALITY = 80;
const JPEG_QUALITY = 82;
const PNG_COMPRESSION = 9;

if (! is_dir($target) && ! mkdir($target, 0775, true) && ! is_dir($target)) {
    fwrite(STDERR, "Cannot create {$target}\n");
    exit(1);
}

$manifest = [];

foreach ($images as $name => $config) {
    $path = "{$source}/{$config['file']}";
    [$width, $height, $type] = getimagesize($path);
    $isPng = $type === IMAGETYPE_PNG;
    $original = $isPng ? imagecreatefrompng($path) : imagecreatefromjpeg($path);

    $entry = [
        'original' => ['file' => $config['file'], 'width' => $width, 'height' => $height, 'bytes' => filesize($path)],
        'fallback' => $isPng ? 'png' : 'jpg',
        'variants' => [],
    ];

    foreach ($config['widths'] as $w) {
        if ($w > $width) {
            continue;
        }

        $h = (int) round($w * $height / $width);
        $canvas = imagecreatetruecolor($w, $h);

        if ($isPng) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        }

        imagecopyresampled($canvas, $original, 0, 0, 0, 0, $w, $h, $width, $height);

        $webp = "{$name}-{$w}.webp";
        imagewebp($canvas, "{$target}/{$webp}", WEBP_QUALITY);

        $fallback = "{$name}-{$w}.".$entry['fallback'];

        if ($isPng) {
            imagepng($canvas, "{$target}/{$fallback}", PNG_COMPRESSION);
        } else {
            imageinterlace($canvas, true);
            imagejpeg($canvas, "{$target}/{$fallback}", JPEG_QUALITY);
        }

        imagedestroy($canvas);

        $entry['variants'][] = [
            'width' => $w,
            'height' => $h,
            'webp' => $webp,
            'webpBytes' => filesize("{$target}/{$webp}"),
            'fallbackFile' => $fallback,
            'fallbackBytes' => filesize("{$target}/{$fallback}"),
        ];
    }

    imagedestroy($original);
    $manifest[$name] = $entry;
}

file_put_contents(
    "{$target}/manifest.json",
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
);

foreach ($manifest as $name => $entry) {
    printf("%-22s original %8.1f KB\n", $name, $entry['original']['bytes'] / 1024);

    foreach ($entry['variants'] as $variant) {
        printf(
            "  %5dx%-5d webp %7.1f KB   %s %7.1f KB\n",
            $variant['width'],
            $variant['height'],
            $variant['webpBytes'] / 1024,
            $entry['fallback'],
            $variant['fallbackBytes'] / 1024,
        );
    }
}
