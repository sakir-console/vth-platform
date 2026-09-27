<?php

namespace App\Modules\Content\Media;

use App\Modules\Content\Enums\MediaKind;

/**
 * An upload that passed inspection, already normalised in memory: a WebP
 * re-encoding of an image, or the chain of MPEG audio frames of an MP3.
 * `bytes` is what is stored; `sourceSha256` identifies the uploaded file.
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
    ) {}
}
