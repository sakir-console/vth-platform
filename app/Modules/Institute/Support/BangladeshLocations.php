<?php

namespace App\Modules\Institute\Support;

/**
 * Division and district keys shared with the web client
 * (resources/js/content/bd-locations.json).
 */
final class BangladeshLocations
{
    /** @var array<string, list<string>>|null */
    private static ?array $divisions = null;

    /**
     * @return array<string, list<string>>
     */
    public static function map(): array
    {
        return self::$divisions ??= json_decode(
            (string) file_get_contents(resource_path('js/content/bd-locations.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        )['divisions'];
    }

    /**
     * @return list<string>
     */
    public static function divisions(): array
    {
        return array_keys(self::map());
    }

    /**
     * @return list<string>
     */
    public static function districts(): array
    {
        return array_merge(...array_values(self::map()));
    }

    public static function isDistrictOf(string $district, string $division): bool
    {
        return in_array($district, self::map()[$division] ?? [], true);
    }
}
