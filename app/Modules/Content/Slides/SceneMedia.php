<?php

namespace App\Modules\Content\Slides;

/**
 * The pictures of a stored scene (docs/interactive-slides.md): each slide's
 * base picture and each layer's picture. These are the media a version
 * pins beyond its rows' visuals (ContentSnapshot::mediaIds), so the media
 * closure of a version (learner media authorisation, publish re-checks,
 * hashing, preview and library) includes every one of them.
 *
 * It reads a scene that was validated before it was stored, but tolerates
 * a malformed one by skipping what it cannot read. Pure: no framework.
 */
final class SceneMedia
{
    /**
     * Every distinct picture id, in first-use order (the first slide's base
     * first).
     *
     * @param  array<string, mixed>  $scene
     * @return list<string>
     */
    public static function ids(array $scene): array
    {
        return array_keys(self::references($scene));
    }

    /**
     * Every distinct picture id with the path (inside the scene) of the
     * field that names it first.
     *
     * @param  array<string, mixed>  $scene
     * @return array<string, string> picture id => path
     */
    public static function references(array $scene): array
    {
        $references = [];

        foreach (self::list($scene['slides'] ?? null) as $slideIndex => $slide) {
            if (! is_array($slide)) {
                continue;
            }

            self::add($references, $slide['base'] ?? null, "slides.{$slideIndex}.base");

            foreach (self::list($slide['layers'] ?? null) as $layerIndex => $layer) {
                if (is_array($layer)) {
                    self::add($references, $layer['media'] ?? null, "slides.{$slideIndex}.layers.{$layerIndex}.media");
                }
            }
        }

        return $references;
    }

    /**
     * @param  array<string, string>  $references
     */
    private static function add(array &$references, mixed $id, string $path): void
    {
        if (is_string($id) && $id !== '' && ! isset($references[$id])) {
            $references[$id] = $path;
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
