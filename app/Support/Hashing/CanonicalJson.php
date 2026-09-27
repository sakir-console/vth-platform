<?php

namespace App\Support\Hashing;

/**
 * A canonical JSON encoding and its SHA-256 (Phase 3, spec §5.8): object
 * keys are sorted recursively (SORT_STRING), list order is kept, and the
 * encoding keeps Unicode and slashes unescaped. The same document therefore
 * always hashes to the same value, whatever order its maps were built in.
 */
final class CanonicalJson
{
    /**
     * @param  array<array-key, mixed>  $document
     */
    public static function encode(array $document): string
    {
        return json_encode(self::sorted($document), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<array-key, mixed>  $document
     */
    public static function hash(array $document): string
    {
        return hash('sha256', self::encode($document));
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::sorted(...), $value);
    }
}
