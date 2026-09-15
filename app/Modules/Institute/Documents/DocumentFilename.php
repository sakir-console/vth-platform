<?php

namespace App\Modules\Institute\Documents;

use Illuminate\Support\Str;
use Normalizer;

/**
 * The original filename is kept as display metadata only; it never becomes
 * part of a storage path.
 */
final class DocumentFilename
{
    public const MAX_LENGTH = 150;

    /**
     * Base name only, NFC, without control, bidirectional-override or path
     * characters, with the verified extension.
     */
    public static function sanitize(string $original, string $extension): string
    {
        $name = str_replace('\\', '/', $original);
        $name = basename($name);
        $name = Normalizer::normalize($name, Normalizer::FORM_C) ?: $name;
        $name = (string) preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name);
        $name = (string) preg_replace('/[\/\\\\:*?"<>|]+/u', '_', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        $stem = trim((string) preg_replace('/\.[^.]*$/u', '', $name), ' .');
        $stem = $stem === '' ? 'document' : $stem;
        $stem = mb_substr($stem, 0, self::MAX_LENGTH - strlen($extension) - 1);

        return $stem.'.'.$extension;
    }

    /**
     * ASCII fallback for the Content-Disposition filename parameter.
     */
    public static function asciiFallback(string $name, string $extension): string
    {
        $stem = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', Str::ascii((string) preg_replace('/\.[^.]*$/u', '', $name)));
        $stem = trim($stem, '._');

        return ($stem === '' ? 'document' : mb_substr($stem, 0, 100)).'.'.$extension;
    }
}
