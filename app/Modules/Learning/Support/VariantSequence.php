<?php

namespace App\Modules\Learning\Support;

use App\Modules\Content\Enums\Variant;

/**
 * "I didn't understand" (D-160, spec §6.3), pure. Variants move in the
 * fixed order primary → simpler_words → drawing → real_life → small_steps
 * over the non-empty variants of the pinned version; after the last
 * alternative the sequence cycles back to the first alternative, never to
 * primary. A run's seen variants are a bit mask (bit i = Variant::values()[i]).
 */
final class VariantSequence
{
    /**
     * The next variant to show after $current.
     *
     * @param  list<string>  $available  the non-empty variants of the pinned version
     */
    public static function next(array $available, string $current): string
    {
        $alternatives = self::alternatives($available);
        $primary = Variant::Primary->value;

        if ($alternatives === []) {
            return $primary;
        }

        if ($current === $primary) {
            return $alternatives[0];
        }

        $order = array_flip(Variant::values());
        $at = $order[$current] ?? -1;

        foreach ($alternatives as $variant) {
            if ($order[$variant] > $at) {
                return $variant;
            }
        }

        return $alternatives[0];
    }

    /**
     * The available variants in the fixed order, without primary.
     *
     * @param  list<string>  $available
     * @return list<string>
     */
    public static function alternatives(array $available): array
    {
        return array_values(array_filter(self::ordered($available), fn (string $variant): bool => $variant !== Variant::Primary->value));
    }

    /**
     * Known variants of the list, deduplicated, in the fixed order.
     *
     * @param  list<string>  $variants
     * @return list<string>
     */
    public static function ordered(array $variants): array
    {
        return array_values(array_filter(Variant::values(), fn (string $variant): bool => in_array($variant, $variants, true)));
    }

    public static function bit(string $variant): int
    {
        $index = array_search($variant, Variant::values(), true);

        return $index === false ? 0 : 1 << $index;
    }

    /**
     * @param  list<string>  $variants
     */
    public static function mask(array $variants): int
    {
        return array_reduce($variants, fn (int $mask, string $variant): int => $mask | self::bit($variant), 0);
    }

    /**
     * The variants of a mask, in the fixed order.
     *
     * @return list<string>
     */
    public static function seen(int $mask): array
    {
        return array_values(array_filter(Variant::values(), fn (string $variant): bool => ($mask & self::bit($variant)) !== 0));
    }

    /**
     * Every available variant has been shown and the child has asked at
     * least once per alternative (at least once for a primary-only
     * version), so help is never offered before the first tap.
     *
     * @param  list<string>  $available
     */
    public static function allSeen(array $available, int $mask, int $explainAgainCount): bool
    {
        $needed = self::mask($available);

        return ($mask & $needed) === $needed
            && $explainAgainCount >= max(1, count(self::alternatives($available)));
    }
}
