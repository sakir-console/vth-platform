<?php

namespace App\Modules\Content\Media;

use JsonException;
use stdClass;

/**
 * The strict validator of Lottie animations (spec §5.9, D-188). A Lottie is
 * a program-like document, so only an inert subset is accepted: no
 * expressions, effects, repeaters, 3D, images, fonts, text or anything
 * outside the file, bounded sizes, counts and timing, resolvable and
 * acyclic references, and nothing that flashes more than three times a
 * second by a conservative rule (WCAG 2.3.1). The rules run in the order of
 * the spec and the first failure is the reason.
 *
 * Accepted documents are normalised: the root `meta` and `props` and the
 * DOM hooks `ln`, `cl` and `tg` (wherever they occur) are removed and the
 * document is re-encoded. Normalisation is idempotent.
 *
 * Pure: no I/O, no configuration, no clock. Every walk is iterative, so no
 * document can exhaust the stack.
 */
final class LottieValidator
{
    private const TOP_KEYS = ['v', 'fr', 'ip', 'op', 'w', 'h', 'nm', 'ddd', 'assets', 'layers', 'markers', 'meta', 'props', 'fonts', 'chars'];

    private const LAYER_TYPES = [0, 1, 3, 4];

    private const ASSET_KEYS = ['id', 'layers', 'nm', 'fr'];

    private const STRING_KEYS = ['v', 'nm', 'mn', 'id', 'refId', 'sc', 'cm', 'ty', 'mode', 'n', 'ln', 'cl', 'tg'];

    private const FORBIDDEN_KEYS = ['__proto__', 'constructor', 'prototype'];

    private const DOM_KEYS = ['ln', 'cl', 'tg'];

    private const EXTERNAL = ['url(', '://', 'data:', 'javascript:', 'vbscript:', 'blob:', 'file:', 'ftp:', 'http:', 'https:'];

    private const OPACITY_ITEMS = ['fl', 'st', 'gf', 'gs'];

    private const COLOUR_ITEMS = ['fl', 'st'];

    /** A flash is two transitions; more than three flashes a second are refused. */
    private const MAX_TRANSITIONS = 6;

    private const OPACITY_STEP = 20;

    private const LUMINANCE_STEP = 0.1;

    private const EPSILON = 1e-9;

    public static function inspect(string $bytes, LottieLimits $limits): LottieResult
    {
        // 1. Size; one leading UTF-8 BOM is removed.
        if (strlen($bytes) > $limits->maxBytes) {
            return LottieResult::refused('too_large');
        }

        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }

        // 2. JSON, objects kept as objects.
        try {
            $root = json_decode($bytes, false, max(1, $limits->maxDepth), JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return LottieResult::refused($exception->getCode() === JSON_ERROR_DEPTH ? 'too_deep' : 'invalid_json');
        }

        // 3. Values.
        if (self::countValues($root, $limits->maxNodes) > $limits->maxNodes) {
            return LottieResult::refused('too_many_nodes');
        }

        // 4. The shape of a Lottie document.
        if (! self::isLottie($root)) {
            return LottieResult::refused('not_lottie');
        }

        /** @var stdClass $root */
        // 5. Top-level keys; meta and props are dropped before any later rule.
        foreach (array_keys(get_object_vars($root)) as $key) {
            if (! in_array((string) $key, self::TOP_KEYS, true)) {
                return LottieResult::refused('unknown_key');
            }
        }

        unset($root->meta, $root->props);

        // 6. Frame rate.
        $fr = (float) $root->fr;

        if (! is_finite($fr) || $fr < 1 || $fr > $limits->maxFrameRate) {
            return LottieResult::refused('frame_rate');
        }

        // 7. Duration: at least one whole frame, at most the limit.
        $frames = (float) $root->op - (float) $root->ip;

        if (! is_finite($frames) || $frames < 1 || $frames / $fr > $limits->maxSeconds) {
            return LottieResult::refused('duration');
        }

        $durationMs = (int) round($frames / $fr * 1000);

        if ($durationMs < 1) {
            return LottieResult::refused('duration');
        }

        // 8. Composition size.
        foreach ([$root->w, $root->h] as $side) {
            if ($side < $limits->minSide || $side > $limits->maxSide) {
                return LottieResult::refused('dimensions');
            }
        }

        $assets = property_exists($root, 'assets') && is_array($root->assets) ? $root->assets : [];
        $compositions = self::compositions($root, $assets);
        $layers = array_merge(...array_map(fn (array $composition): array => $composition['layers'], $compositions));

        // 9. No 3D.
        if (property_exists($root, 'ddd') && ! self::isZero($root->ddd)) {
            return LottieResult::refused('three_d');
        }

        foreach ($layers as $layer) {
            if ($layer instanceof stdClass && property_exists($layer, 'ddd') && ! self::isZero($layer->ddd)) {
                return LottieResult::refused('three_d');
            }
        }

        // 10. Layer types.
        foreach ($layers as $layer) {
            if (! $layer instanceof stdClass || ! is_int($layer->ty ?? null) || ! in_array($layer->ty, self::LAYER_TYPES, true)) {
                return LottieResult::refused('layer_type');
            }
        }

        /** @var list<stdClass> $layers */
        // 11. Definitions.
        $masks = 0;

        foreach ($layers as $layer) {
            $masks += self::maskCount($layer);
        }

        if (count($layers) > $limits->maxLayers || count($assets) > $limits->maxPrecomps || $masks > $limits->maxMasks) {
            return LottieResult::refused('too_many_layers');
        }

        $flags = self::scan($root, $limits);

        // 12. No expressions.
        if ($flags['expressions']) {
            return LottieResult::refused('expressions');
        }

        // 13. No effects, layer styles or repeaters.
        if ($flags['repeater']) {
            return LottieResult::refused('effects');
        }

        foreach ($layers as $layer) {
            if (self::nonEmpty($layer->ef ?? null) || self::nonEmpty($layer->sy ?? null)) {
                return LottieResult::refused('effects');
            }
        }

        // 14. Assets are precompositions only.
        foreach ($assets as $asset) {
            if (! $asset instanceof stdClass || ! is_string($asset->id ?? null) || ! is_array($asset->layers ?? null) || ! array_is_list($asset->layers)) {
                return LottieResult::refused('image_asset');
            }

            foreach (array_keys(get_object_vars($asset)) as $key) {
                if (! in_array((string) $key, self::ASSET_KEYS, true)) {
                    return LottieResult::refused('image_asset');
                }
            }
        }

        /** @var list<stdClass> $assets */
        // 15. Nothing outside the file.
        if ($flags['external']) {
            return LottieResult::refused('external_reference');
        }

        // 16. No fonts or glyphs.
        if (! self::noFonts($root)) {
            return LottieResult::refused('fonts');
        }

        // 17. Precomposition references: unique ids, resolvable, acyclic.
        $byId = [];

        foreach ($assets as $asset) {
            if (isset($byId[$asset->id])) {
                return LottieResult::refused('precomp_reference');
            }

            $byId[$asset->id] = $asset;
        }

        if (! self::referencesResolve($compositions, $byId)) {
            return LottieResult::refused('precomp_reference');
        }

        // 18. Parenting.
        foreach ($compositions as $composition) {
            if (! self::parentingValid($composition['layers'], $limits->maxParentDepth)) {
                return LottieResult::refused('parent_reference');
            }
        }

        // 19. Rendered instances.
        if (! self::instancesWithinLimits($root, $byId, $limits)) {
            return LottieResult::refused('too_many_layers');
        }

        // 20. Values: finite, bounded numbers; bounded strings under known keys.
        if ($flags['value_range']) {
            return LottieResult::refused('value_range');
        }

        // 21. Time remapping and flashing.
        $flashing = self::flashing($root, $layers, $byId, $fr);

        if ($flashing !== null) {
            return LottieResult::refused($flashing);
        }

        // Normalisation.
        self::removeDomKeys($root);

        try {
            $json = json_encode($root, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return LottieResult::refused('invalid_json');
        }

        if (strlen($json) > $limits->maxBytes) {
            return LottieResult::refused('too_large');
        }

        return LottieResult::accepted($json, (int) $root->w, (int) $root->h, $durationMs);
    }

    /**
     * Counts every value (objects, lists and scalars), stopping past the limit.
     */
    private static function countValues(mixed $root, int $max): int
    {
        $count = 0;
        $stack = [$root];

        while ($stack !== []) {
            $value = array_pop($stack);
            $count++;

            if ($count > $max) {
                return $count;
            }

            if ($value instanceof stdClass) {
                foreach (get_object_vars($value) as $child) {
                    $stack[] = $child;
                }
            } elseif (is_array($value)) {
                foreach ($value as $child) {
                    $stack[] = $child;
                }
            }
        }

        return $count;
    }

    private static function isLottie(mixed $root): bool
    {
        if (! $root instanceof stdClass) {
            return false;
        }

        $number = fn (mixed $value): bool => is_int($value) || is_float($value);

        return is_string($root->v ?? null)
            && $number($root->fr ?? null) && $number($root->ip ?? null) && $number($root->op ?? null)
            && is_int($root->w ?? null) && is_int($root->h ?? null)
            && is_array($root->layers ?? null) && array_is_list($root->layers) && $root->layers !== []
            && (! property_exists($root, 'assets') || (is_array($root->assets) && array_is_list($root->assets)));
    }

    /**
     * The root composition and every asset that has a layer list.
     *
     * @param  list<mixed>  $assets
     * @return list<array{id: string|null, layers: list<mixed>}>
     */
    private static function compositions(stdClass $root, array $assets): array
    {
        $compositions = [['id' => null, 'layers' => $root->layers]];

        foreach ($assets as $asset) {
            if ($asset instanceof stdClass && is_array($asset->layers ?? null) && array_is_list($asset->layers)) {
                $compositions[] = ['id' => is_string($asset->id ?? null) ? $asset->id : null, 'layers' => $asset->layers];
            }
        }

        return $compositions;
    }

    /**
     * One walk after the top-level normalisation: the flags of rules 12, 13
     * (repeaters), 15 and 20.
     *
     * @return array{expressions: bool, repeater: bool, external: bool, value_range: bool}
     */
    private static function scan(stdClass $root, LottieLimits $limits): array
    {
        $flags = ['expressions' => false, 'repeater' => false, 'external' => false, 'value_range' => false];
        $stack = [[$root, null]];

        while ($stack !== []) {
            [$value, $key] = array_pop($stack);

            if ($value instanceof stdClass) {
                foreach (get_object_vars($value) as $name => $child) {
                    $name = (string) $name;

                    if ($name === 'x' && is_string($child)) {
                        $flags['expressions'] = true;
                    }

                    if ($name === 'ty' && $child === 'rp') {
                        $flags['repeater'] = true;
                    }

                    if (in_array($name, self::FORBIDDEN_KEYS, true)) {
                        $flags['value_range'] = true;
                    }

                    $stack[] = [$child, $name];
                }
            } elseif (is_array($value)) {
                foreach ($value as $child) {
                    $stack[] = [$child, $key];
                }
            } elseif (is_string($value)) {
                $flags['external'] = $flags['external'] || self::isExternal($value);
                $flags['value_range'] = $flags['value_range']
                    || mb_strlen($value, 'UTF-8') > $limits->maxString
                    || ! in_array($key, self::STRING_KEYS, true)
                    || ($key === 'sc' && preg_match('/^#[0-9a-fA-F]{6}$/', $value) !== 1);
            } elseif (is_int($value) || is_float($value)) {
                $flags['value_range'] = $flags['value_range'] || ! is_finite((float) $value) || abs((float) $value) > $limits->maxNumber;
            }
        }

        return $flags;
    }

    /**
     * A string that names or escapes to anything outside the file, after
     * lower-casing and removing every Unicode space and control character.
     */
    private static function isExternal(string $value): bool
    {
        $plain = (string) preg_replace('/[\p{Z}\p{C}]+/u', '', mb_strtolower($value, 'UTF-8'));

        if (str_contains($plain, '\\') || str_starts_with($plain, '//')) {
            return true;
        }

        foreach (self::EXTERNAL as $needle) {
            if (str_contains($plain, $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function isZero(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && (float) $value === 0.0;
    }

    private static function nonEmpty(mixed $value): bool
    {
        return match (true) {
            $value === null => false,
            is_array($value) => $value !== [],
            $value instanceof stdClass => get_object_vars($value) !== [],
            default => true,
        };
    }

    private static function maskCount(stdClass $layer): int
    {
        return is_array($layer->masksProperties ?? null) ? count($layer->masksProperties) : 0;
    }

    private static function isMatte(stdClass $layer): bool
    {
        foreach (['tt', 'td'] as $key) {
            $value = $layer->{$key} ?? null;

            if ($value !== null && $value !== 0 && $value !== 0.0 && $value !== false) {
                return true;
            }
        }

        return false;
    }

    private static function noFonts(stdClass $root): bool
    {
        if (property_exists($root, 'fonts')) {
            $fonts = $root->fonts;

            if (! $fonts instanceof stdClass || array_keys(get_object_vars($fonts)) !== ['list'] || $fonts->list !== []) {
                return false;
            }
        }

        return ! property_exists($root, 'chars') || $root->chars === [];
    }

    /**
     * Every precomposition layer names an asset, and the graph of assets is
     * acyclic (iterative three-colour walk).
     *
     * @param  list<array{id: string|null, layers: list<mixed>}>  $compositions
     * @param  array<string, stdClass>  $byId
     */
    private static function referencesResolve(array $compositions, array $byId): bool
    {
        foreach ($compositions as $composition) {
            foreach ($composition['layers'] as $layer) {
                if ($layer->ty === 0 && (! is_string($layer->refId ?? null) || ! isset($byId[$layer->refId]))) {
                    return false;
                }
            }
        }

        $colour = [];

        foreach (array_keys($byId) as $start) {
            if (isset($colour[$start])) {
                continue;
            }

            $colour[$start] = 1;
            $stack = [[(string) $start, self::references($byId[$start])]];

            while ($stack !== []) {
                $top = count($stack) - 1;

                if ($stack[$top][1] === []) {
                    $colour[$stack[$top][0]] = 2;
                    array_pop($stack);

                    continue;
                }

                $next = array_pop($stack[$top][1]);
                $state = $colour[$next] ?? 0;

                if ($state === 1) {
                    return false;
                }

                if ($state === 0) {
                    $colour[$next] = 1;
                    $stack[] = [$next, self::references($byId[$next])];
                }
            }
        }

        return true;
    }

    /**
     * The asset ids a composition's precomposition layers reference.
     *
     * @return list<string>
     */
    private static function references(stdClass $composition): array
    {
        $ids = [];

        foreach ($composition->layers as $layer) {
            if ($layer->ty === 0) {
                $ids[] = (string) $layer->refId;
            }
        }

        return $ids;
    }

    /**
     * Within one composition: `ind` values are unique integers; `parent`
     * and `tp` name another layer's `ind`; parent chains are acyclic and at
     * most `$maxDepth` links long.
     *
     * @param  list<stdClass>  $layers
     */
    private static function parentingValid(array $layers, int $maxDepth): bool
    {
        $parents = [];

        foreach ($layers as $layer) {
            if (property_exists($layer, 'ind')) {
                if (! is_int($layer->ind) || array_key_exists($layer->ind, $parents)) {
                    return false;
                }

                $parents[$layer->ind] = null;
            }
        }

        foreach ($layers as $layer) {
            foreach (['parent', 'tp'] as $key) {
                $target = $layer->{$key} ?? null;

                if ($target === null) {
                    continue;
                }

                if (! is_int($target) || ! array_key_exists($target, $parents) || (property_exists($layer, 'ind') && $layer->ind === $target)) {
                    return false;
                }

                if ($key === 'parent' && property_exists($layer, 'ind')) {
                    $parents[$layer->ind] = $target;
                }
            }
        }

        foreach ($layers as $layer) {
            $current = $layer->parent ?? null;
            $links = 0;

            while ($current !== null) {
                $links++;

                if ($links > $maxDepth) {
                    return false;
                }

                $current = $parents[$current] ?? null;
            }
        }

        return true;
    }

    /**
     * Precomposition nesting, rendered layer instances and masks per
     * instance (memoised over the acyclic asset graph; every sum stops past
     * its limit).
     *
     * @param  array<string, stdClass>  $byId
     */
    private static function instancesWithinLimits(stdClass $root, array $byId, LottieLimits $limits): bool
    {
        $memo = [];
        $capInstances = $limits->maxLayerInstances + 1;
        $capMasks = $limits->maxMasks + 1;
        $capDepth = $limits->maxPrecompDepth + 1;

        $measure = function (stdClass $composition) use (&$memo, $capInstances, $capMasks, $capDepth): array {
            $instances = 0;
            $masks = 0;
            $depth = 0;

            foreach ($composition->layers as $layer) {
                $instances = min($capInstances, $instances + 1);
                $masks = min($capMasks, $masks + self::maskCount($layer) + (self::isMatte($layer) ? 1 : 0));

                if ($layer->ty === 0) {
                    [$childInstances, $childMasks, $childDepth] = $memo[$layer->refId];
                    $instances = min($capInstances, $instances + $childInstances);
                    $masks = min($capMasks, $masks + $childMasks);
                    $depth = min($capDepth, max($depth, $childDepth + 1));
                }
            }

            return [$instances, $masks, $depth];
        };

        // Post-order over the assets reachable from the root.
        $stack = [[$root, false]];

        while ($stack !== []) {
            [$composition, $expanded] = array_pop($stack);
            $id = $composition === $root ? null : (string) $composition->id;

            if ($id !== null && isset($memo[$id])) {
                continue;
            }

            if ($expanded) {
                $measured = $measure($composition);

                if ($id === null) {
                    return $measured[0] <= $limits->maxLayerInstances
                        && $measured[1] <= $limits->maxMasks
                        && $measured[2] <= $limits->maxPrecompDepth;
                }

                $memo[$id] = $measured;

                continue;
            }

            $stack[] = [$composition, true];

            foreach (self::references($composition) as $child) {
                if (! isset($memo[$child])) {
                    $stack[] = [$byId[$child], false];
                }
            }
        }

        return false;
    }

    /**
     * Rule 21: a precomposition with time remapping (or without a positive
     * stretch) cannot be bounded in time; then the transitions of every
     * layer instance (a) and the visibility edges of all instances together
     * (b) are counted in every one-second window of the looping root
     * timeline.
     *
     * @param  list<stdClass>  $layers
     * @param  array<string, stdClass>  $byId
     */
    private static function flashing(stdClass $root, array $layers, array $byId, float $fr): ?string
    {
        foreach ($layers as $layer) {
            if ($layer->ty === 0) {
                $stretch = $layer->sr ?? 1;

                if (($layer->tm ?? null) !== null || ! (is_int($stretch) || is_float($stretch)) || $stretch <= 0) {
                    return 'time_remap';
                }
            }
        }

        $ip = (float) $root->ip;
        $op = (float) $root->op;
        $period = $op - $ip;
        $bound = self::MAX_TRANSITIONS * (int) ceil($period / $fr - self::EPSILON);
        $instances = [];
        $stack = [[$root->layers, 1.0, 0.0, $ip, $op]];

        while ($stack !== []) {
            [$compositionLayers, $scale, $offset, $from, $to] = array_pop($stack);

            foreach ($compositionLayers as $layer) {
                $start = max($from, $scale * self::number($layer->ip ?? null, -INF) + $offset);
                $end = min($to, $scale * self::number($layer->op ?? null, INF) + $offset);

                if ($end - $start <= self::EPSILON) {
                    continue;
                }

                $instances[] = [$layer, $scale, $offset, $start, $end];

                if ($layer->ty === 0) {
                    $stretch = (float) ($layer->sr ?? 1);
                    $stack[] = [$byId[$layer->refId]->layers, $scale * $stretch, $scale * self::number($layer->st ?? null, 0.0) + $offset, $start, $end];
                }
            }
        }

        // (a) Transitions of each instance.
        $transitions = [];

        foreach ($instances as [$layer, $scale, $offset, $start, $end]) {
            $key = spl_object_id($layer);
            $transitions[$key] ??= self::transitions($layer);
            $layerStart = self::number($layer->st ?? null, 0.0);
            $times = [];

            foreach ($transitions[$key] as $time) {
                $at = $scale * ($time + $layerStart) + $offset;

                if ($at >= $start - self::EPSILON && $at < $end - self::EPSILON) {
                    $times[] = $at;

                    if (count($times) > $bound) {
                        return 'flashing';
                    }
                }
            }

            if (self::busiestWindow($times, $ip, $period, $fr) > self::MAX_TRANSITIONS) {
                return 'flashing';
            }
        }

        // (b) Visibility edges of all instances together; one frame counts once.
        $edges = [];

        foreach ($instances as [, , , $start, $end]) {
            $startsInside = $start > $ip + self::EPSILON;
            $endsInside = $end < $op - self::EPSILON;

            if ($startsInside) {
                $edges[self::frameKey($start)] = $start;
            }

            if ($endsInside) {
                $edges[self::frameKey($end)] = $end;
            }

            if ($startsInside !== $endsInside) {
                $edges[self::frameKey($ip)] = $ip;
            }

            if (count($edges) > $bound) {
                return 'flashing';
            }
        }

        return self::busiestWindow(array_values($edges), $ip, $period, $fr) > self::MAX_TRANSITIONS ? 'flashing' : null;
    }

    /**
     * The key times (layer time) of a layer's transitions: each monotone
     * opacity change of at least 20 points between turning points (the
     * layer's opacity and the opacity of its fills, strokes and gradients),
     * and each hold keyframe that changes a fill or stroke colour by at
     * least 0.1 in relative luminance.
     *
     * @return list<float>
     */
    private static function transitions(stdClass $layer): array
    {
        $opacities = [];
        $colours = [];

        if (($layer->ks ?? null) instanceof stdClass && property_exists($layer->ks, 'o')) {
            $opacities[] = $layer->ks->o;
        }

        $stack = is_array($layer->shapes ?? null) ? $layer->shapes : [];

        while ($stack !== []) {
            $item = array_pop($stack);

            if (! $item instanceof stdClass) {
                continue;
            }

            if (in_array($item->ty ?? null, self::OPACITY_ITEMS, true) && property_exists($item, 'o')) {
                $opacities[] = $item->o;
            }

            if (in_array($item->ty ?? null, self::COLOUR_ITEMS, true) && property_exists($item, 'c')) {
                $colours[] = $item->c;
            }

            if (is_array($item->it ?? null)) {
                foreach ($item->it as $child) {
                    $stack[] = $child;
                }
            }
        }

        $times = [];

        foreach ($opacities as $property) {
            array_push($times, ...self::opacityTransitions(self::keyframes($property)));
        }

        foreach ($colours as $property) {
            array_push($times, ...self::colourTransitions(self::keyframes($property)));
        }

        sort($times);

        return $times;
    }

    /**
     * The keyframes of an animated property: [time, start value, hold].
     *
     * @return list<array{0: float, 1: mixed, 2: bool}>
     */
    private static function keyframes(mixed $property): array
    {
        if (! $property instanceof stdClass || ! self::isOne($property->a ?? null) || ! is_array($property->k ?? null)) {
            return [];
        }

        $frames = [];

        foreach ($property->k as $keyframe) {
            if ($keyframe instanceof stdClass && (is_int($keyframe->t ?? null) || is_float($keyframe->t ?? null)) && property_exists($keyframe, 's')) {
                $frames[] = [(float) $keyframe->t, $keyframe->s, self::isOne($keyframe->h ?? null)];
            }
        }

        usort($frames, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $frames;
    }

    /**
     * @param  list<array{0: float, 1: mixed, 2: bool}>  $frames
     * @return list<float>
     */
    private static function opacityTransitions(array $frames): array
    {
        $points = [];

        foreach ($frames as [$time, $value]) {
            $value = is_array($value) ? ($value[0] ?? null) : $value;

            if (! is_int($value) && ! is_float($value)) {
                continue;
            }

            if ($points === [] || $points[count($points) - 1][1] !== (float) $value) {
                $points[] = [$time, (float) $value];
            }
        }

        // Turning points: the ends and every change of direction.
        $turning = [];
        $count = count($points);

        foreach ($points as $index => $point) {
            if ($index === 0 || $index === $count - 1) {
                $turning[] = $point;

                continue;
            }

            if (($point[1] - $points[$index - 1][1]) * ($points[$index + 1][1] - $point[1]) < 0) {
                $turning[] = $point;
            }
        }

        $times = [];

        for ($i = 1; $i < count($turning); $i++) {
            if (abs($turning[$i][1] - $turning[$i - 1][1]) >= self::OPACITY_STEP) {
                $times[] = $turning[$i][0];
            }
        }

        return $times;
    }

    /**
     * @param  list<array{0: float, 1: mixed, 2: bool}>  $frames
     * @return list<float>
     */
    private static function colourTransitions(array $frames): array
    {
        $times = [];

        for ($i = 0; $i + 1 < count($frames); $i++) {
            if (! $frames[$i][2]) {
                continue;
            }

            $from = self::luminance($frames[$i][1]);
            $to = self::luminance($frames[$i + 1][1]);

            if ($from !== null && $to !== null && abs($from - $to) >= self::LUMINANCE_STEP) {
                $times[] = $frames[$i + 1][0];
            }
        }

        return $times;
    }

    /**
     * The relative luminance (WCAG) of a Lottie colour [r, g, b(, a)] in 0–1
     * (or 0–255).
     */
    private static function luminance(mixed $colour): ?float
    {
        if (! is_array($colour) || count($colour) < 3) {
            return null;
        }

        $channels = [];

        foreach (array_slice(array_values($colour), 0, 3) as $channel) {
            if (! is_int($channel) && ! is_float($channel)) {
                return null;
            }

            $channels[] = (float) $channel;
        }

        if (max($channels) > 1) {
            $channels = array_map(fn (float $channel): float => $channel / 255, $channels);
        }

        $linear = array_map(
            fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
            array_map(fn (float $c): float => min(1.0, max(0.0, $c)), $channels),
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    /**
     * The largest number of events in any window of `$window` frames on the
     * timeline that loops every `$period` frames from `$start`: a window
     * that starts at an event holds ⌊window ÷ period⌋ copies of every event
     * plus the events within the remainder.
     *
     * @param  list<float>  $times  root times within one period
     */
    private static function busiestWindow(array $times, float $start, float $period, float $window): int
    {
        $count = count($times);

        if ($count === 0) {
            return 0;
        }

        $offsets = array_map(fn (float $time): float => fmod(fmod($time - $start, $period) + $period, $period), $times);
        sort($offsets);
        $repeats = (int) floor($window / $period + self::EPSILON);
        $rest = $window - $repeats * $period;
        $doubled = [...$offsets, ...array_map(fn (float $offset): float => $offset + $period, $offsets)];
        $best = 0;
        $end = 0;

        for ($i = 0; $i < $count; $i++) {
            $end = max($end, $i);

            while ($end < $i + $count && $doubled[$end] < $offsets[$i] + $rest - self::EPSILON) {
                $end++;
            }

            $best = max($best, $repeats * $count + ($end - $i));
        }

        return $best;
    }

    private static function frameKey(float $time): string
    {
        return number_format($time, 6, '.', '');
    }

    private static function number(mixed $value, float $default): float
    {
        return is_int($value) || is_float($value) ? (float) $value : $default;
    }

    private static function isOne(mixed $value): bool
    {
        return $value === 1 || $value === 1.0 || $value === true;
    }

    /**
     * Removes `ln`, `cl` and `tg` from every object at any depth.
     */
    private static function removeDomKeys(stdClass $root): void
    {
        $stack = [$root];

        while ($stack !== []) {
            $value = array_pop($stack);

            if ($value instanceof stdClass) {
                foreach (self::DOM_KEYS as $key) {
                    unset($value->{$key});
                }

                foreach (get_object_vars($value) as $child) {
                    if ($child instanceof stdClass || is_array($child)) {
                        $stack[] = $child;
                    }
                }
            } elseif (is_array($value)) {
                foreach ($value as $child) {
                    if ($child instanceof stdClass || is_array($child)) {
                        $stack[] = $child;
                    }
                }
            }
        }
    }
}
