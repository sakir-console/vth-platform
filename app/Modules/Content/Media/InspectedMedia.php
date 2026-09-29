<?php

namespace App\Modules\Content\Media;

use App\Modules\Content\Enums\MediaKind;

/**
 * An upload that passed inspection, already normalised in memory: a WebP
 * re-encoding of an image, the chain of MPEG audio frames of an MP3, or
 * the normalised JSON of a Lottie animation (with its length in
 * `durationMs`, Phase 4). `bytes` is what is stored; `sourceSha256`
 * identifies the uploaded file.
 */
final readonly class InspectedMedia
{
    public function __construct(
        public MediaKind $kind,
        public string $mimeType,
        public string $extension,
        public string $bytes,
        public int $size,
        public string $sha256,
        public string $sourceSha256,
        public ?int $width,
        public ?int $height,
        public ?int $durationMs = null,
    ) {}
}
