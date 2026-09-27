<?php

namespace App\Support\Text;

use Normalizer;

/**
 * Cleans author-provided text before it is stored (Phase 3, spec §5.7).
 * Curriculum and lesson text is plain text only: it is rendered as text,
 * never as HTML, so cleaning removes only what could disguise or corrupt it.
 *
 * - normalises to NFC;
 * - turns CRLF and CR into LF;
 * - strips control characters except LF, and the bidi embedding, override
 *   and isolate controls (U+202A–U+202E, U+2066–U+2069);
 * - trims, and collapses more than two consecutive blank lines to two.
 */
final class PlainText
{
    public static function clean(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = (string) preg_replace('/[^\P{Cc}\n]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $value);
        $value = (string) preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value);

        return (string) preg_replace('/\n(?:[^\S\n]*\n){3,}/u', "\n\n\n", $value);
    }

    /**
     * Cleans a nullable text; a text that is empty after cleaning is null.
     */
    public static function cleanOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = self::clean($value);

        return $clean === '' ? null : $clean;
    }
}
