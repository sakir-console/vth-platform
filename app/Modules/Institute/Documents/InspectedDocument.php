<?php

namespace App\Modules\Institute\Documents;

/**
 * Metadata of an uploaded file that passed inspection.
 */
final readonly class InspectedDocument
{
    public function __construct(
        public string $extension,
        public string $mimeType,
        public int $size,
        public string $sha256,
        public string $originalName,
    ) {}
}
