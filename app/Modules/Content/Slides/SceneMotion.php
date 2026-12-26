<?php

namespace App\Modules\Content\Slides;

/**
 * The motion safety rule of an interactive scene (owner decision O-16, D-244
 * and D-248, docs/interactive-slides.md "Flicker and shake"): on a child's
 * screen one picture (layer) never flashes more than three times a second and
 * never shakes or pulses more than three times a second, however its effects,
 * delays, repeats and steps are combined. The numbers are those of the
 * project's Lottie standard (LottieValidator): at most six transitions in any
 * sliding window of one second, a transition being a monotone change of at
 * least a fifth of the opacity between two turning points.
 *
 * The algorithm is written down in the document so that it can be implemented
 * again; the TypeScript guard of the player and the converter follow the same
 * vectors (tests/Fixtures/scene/motion-cases.json) as this class does. It is
 * pure: no framework, no configuration, no clock. It reads a slide that
 * SceneValidator has already normalised, takes what is well formed and
 * ignores the rest (that has been reported already), and returns the
 * problems it finds as `{path, code, replace}`:
 *
 * - `steps_dense`: a step list (`onEnter`, or one hotspot's `steps`) toggles
 *   one layer more than six times in a window of one second;
 * - `flash_rate`: the fades of a layer, then the `onEnter` toggles of the
 *   layer, make more than six swings in a window of one second;
 * - `shake_rate`: the rotations and size changes of a layer together make more
 *   than six swings in a window of one second.
 *
 * Whatever its size, position or `hidden`, a layer is judged alone: pictures
 * that are independent never add up.
 */
final class SceneMotion
{
    /** Tolerance for values (opacity, degrees, size). */
    private const EPSILON = 1e-9;

    /** Tolerance for times, in milliseconds. */
    private const EPSILON_MS = 1e-6;

    /**
     * @param  array<string, mixed>  $slide  a normalised slide: layers, hotspots, animations and onEnter may hold null where a part was refused
     * @param  string  $path  the path of the slide inside the scene (`slides.2`)
     * @return list<array{path: string, code: string, replace: array<string, int|float|string>}>
     */
    public static function problems(array $slide, string $path): array
    {
        $problems = [];
        $enter = self::steps($slide['onEnter'] ?? null);

        // 1. Every step list on its own.
        $lists = [[self::join($path, 'onEnter'), $enter]];

        foreach (self::items($slide['hotspots'] ?? null) as $index => $hotspot) {
            if (is_array($hotspot)) {
                $lists[] = [self::join($path, 'hotspots', (string) $index, 'steps'), self::steps($hotspot['steps'] ?? null)];
            }
        }

        foreach ($lists as [$at, $steps]) {
            foreach (self::toggles($steps) as $times) {
                if (self::crowded($times, SceneValidator::STEP_MAX_TOGGLES)) {
                    $problems[] = ['path' => $at, 'code' => 'steps_dense', 'replace' => ['max' => SceneValidator::STEP_MAX_TOGGLES]];

                    break;
                }
            }
        }

        // 2. Every layer: its flash timeline and its shake timeline.
        $effects = self::effects($slide['animations'] ?? null);
        $enterToggles = self::toggles($enter);

        foreach (self::layerKeys($slide['layers'] ?? null) as $layer) {
            $flash = [];
            $flagged = false;

            foreach ($effects as [$index, $animationLayer, $effect]) {
                if ($animationLayer !== $layer || $effect['kind'] !== 'fade') {
                    continue;
                }

                array_push($flash, ...self::swings(self::fadeSamples($effect), SceneValidator::FLASH_MIN_SWING));

                if (self::crowded($flash, SceneValidator::FLASH_MAX_TRANSITIONS)) {
                    $problems[] = self::flash(self::join($path, 'animations', (string) $index, 'effect'));
                    $flagged = true;

                    break;
                }
            }

            // The on-enter toggles run on the clock of the effects. A list that is too busy on its own is reported already.
            $toggles = $enterToggles[$layer] ?? [];

            if (! $flagged && ! self::crowded($toggles, SceneValidator::FLASH_MAX_TRANSITIONS) && self::crowded([...$flash, ...$toggles], SceneValidator::FLASH_MAX_TRANSITIONS)) {
                $problems[] = self::flash(self::join($path, 'onEnter'));
            }

            $shake = [];

            foreach ($effects as [$index, $animationLayer, $effect]) {
                if ($animationLayer !== $layer || $effect['kind'] === 'fade') {
                    continue;
                }

                $events = $effect['kind'] === 'rotate'
                    ? self::swings(self::rotateSamples($effect), SceneValidator::SHAKE_MIN_SWING_DEG)
                    : self::swings(self::scaleSamples($effect), SceneValidator::SHAKE_MIN_SWING_SCALE);
                array_push($shake, ...$events);

                if (self::crowded($shake, SceneValidator::SHAKE_MAX_SWINGS)) {
                    $problems[] = ['path' => self::join($path, 'animations', (string) $index, 'effect'), 'code' => 'shake_rate', 'replace' => ['max' => SceneValidator::SHAKE_MAX_SWINGS / 2]];

                    break;
                }
            }
        }

        return $problems;
    }

    /**
     * @return array{path: string, code: string, replace: array<string, int|float|string>}
     */
    private static function flash(string $path): array
    {
        return ['path' => $path, 'code' => 'flash_rate', 'replace' => ['max' => SceneValidator::FLASH_MAX_TRANSITIONS / 2]];
    }

    // ——— Swings ———

    /**
     * The events of a list of samples `[time, value]` (times not decreasing): the end time of every monotone stretch of
     * change of at least `$minimum` between two turning points. A flat stretch counts once, at its first sample; the
     * turning points are the first and the last sample and every sample at which the direction flips.
     *
     * @param  list<array{0: float, 1: float}>  $samples
     * @return list<float>
     */
    private static function swings(array $samples, float $minimum): array
    {
        $kept = [];

        foreach ($samples as $sample) {
            if ($kept === [] || abs($sample[1] - $kept[count($kept) - 1][1]) > self::EPSILON) {
                $kept[] = $sample;
            }
        }

        $last = count($kept) - 1;
        $turning = [];

        foreach ($kept as $index => $sample) {
            if ($index === 0 || $index === $last || ($sample[1] - $kept[$index - 1][1]) * ($kept[$index + 1][1] - $sample[1]) < 0) {
                $turning[] = $sample;
            }
        }

        $events = [];

        for ($i = 1; $i < count($turning); $i++) {
            if (abs($turning[$i][1] - $turning[$i - 1][1]) >= $minimum - self::EPSILON) {
                $events[] = $turning[$i][0];
            }
        }

        return $events;
    }

    /**
     * Whether more than `$max` events fall in a window of one second: the event `$max` places after one falls less
     * than a second after it. A window is half open, so events exactly a second apart are in different windows.
     *
     * @param  list<float|int>  $times
     */
    private static function crowded(array $times, int $max): bool
    {
        sort($times);

        for ($i = 0; $i + $max < count($times); $i++) {
            if (SceneValidator::FLASH_WINDOW_MS - self::EPSILON_MS > $times[$i + $max] - $times[$i]) {
                return true;
            }
        }

        return false;
    }

    // ——— Samples of an effect ———

    /**
     * The number of cycles looked at, and whether the effect ends within them.
     *
     * @param  array<string, mixed>  $effect
     * @return array{0: int, 1: bool}
     */
    private static function cycles(array $effect): array
    {
        $repeat = $effect['repeat'];

        if ($repeat === 'indefinite') {
            return [SceneValidator::MOTION_MAX_CYCLES, false];
        }

        return [min((int) $repeat, SceneValidator::MOTION_MAX_CYCLES), (int) $repeat <= SceneValidator::MOTION_MAX_CYCLES];
    }

    /**
     * A fade starts from the layer's own opacity (1), follows its keyframes cycle after cycle and, when it ends, falls
     * back to 1 (it does not hold): both jumps count.
     *
     * @param  array<string, mixed>  $effect
     * @return list<array{0: float, 1: float}>
     */
    private static function fadeSamples(array $effect): array
    {
        [$cycles, $ends] = self::cycles($effect);
        $delay = (float) $effect['delay'];
        $dur = (float) $effect['dur'];
        $samples = [[$delay, 1.0]];

        for ($k = 0; $k < $cycles; $k++) {
            foreach ($effect['keyframes'] as [$offset, $value]) {
                $samples[] = [$delay + $k * $dur + $offset * $dur, (float) $value];
            }
        }

        if ($ends) {
            $samples[] = [$delay + $cycles * $dur, 1.0];
        }

        return $samples;
    }

    /**
     * A rotation starts from the resting angle (0) and follows its keyframes cycle after cycle; it stays where it ended.
     *
     * @param  array<string, mixed>  $effect
     * @return list<array{0: float, 1: float}>
     */
    private static function rotateSamples(array $effect): array
    {
        [$cycles] = self::cycles($effect);
        $delay = (float) $effect['delay'];
        $dur = (float) $effect['dur'];
        $samples = [[$delay, 0.0]];

        for ($k = 0; $k < $cycles; $k++) {
            foreach ($effect['keyframes'] as [$offset, $value]) {
                $samples[] = [$delay + $k * $dur + $offset * $dur, (float) $value];
            }
        }

        return $samples;
    }

    /**
     * A size change goes from rest (0) to its peak (the larger distance from 1 of the two factors) and, with `autoRev`,
     * back; without it, the next cycle starts small again and the last one stays grown.
     *
     * @param  array<string, mixed>  $effect
     * @return list<array{0: float, 1: float}>
     */
    private static function scaleSamples(array $effect): array
    {
        [$cycles] = self::cycles($effect);
        $delay = (float) $effect['delay'];
        $dur = (float) $effect['dur'];
        $peak = max(abs((float) $effect['by'][0] - 1), abs((float) $effect['by'][1] - 1));
        $cycle = $effect['autoRev'] ? 2 * $dur : $dur;
        $samples = [[$delay, 0.0]];

        for ($k = 0; $k < $cycles; $k++) {
            $samples[] = [$delay + $k * $cycle, 0.0];
            $samples[] = [$delay + $k * $cycle + $dur, $peak];

            if ($effect['autoRev']) {
                $samples[] = [$delay + $k * $cycle + 2 * $dur, 0.0];
            }
        }

        return $samples;
    }

    // ——— Steps ———

    /**
     * The toggle times per layer of one step list: steps in time order (equal times in the order of the list), of the
     * steps of one layer at one instant only the last, and a toggle is a step whose operation differs from the one
     * before it on that layer; the first step of a layer always is one.
     *
     * @param  list<array{at: float, op: string, layer: string}>  $steps
     * @return array<string, list<float>>
     */
    private static function toggles(array $steps): array
    {
        usort($steps, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        $kept = [];

        foreach ($steps as $step) {
            $count = count($kept[$step['layer']] ?? []);

            if ($count > 0 && $kept[$step['layer']][$count - 1]['at'] === $step['at']) {
                $kept[$step['layer']][$count - 1] = $step;
            } else {
                $kept[$step['layer']][] = $step;
            }
        }

        $toggles = [];

        foreach ($kept as $layer => $list) {
            $previous = null;

            foreach ($list as $step) {
                if ($step['op'] !== $previous) {
                    $toggles[(string) $layer][] = $step['at'];
                }

                $previous = $step['op'];
            }
        }

        return $toggles;
    }

    /**
     * The well-formed steps of a list, in the order of the list.
     *
     * @return list<array{at: float, op: string, layer: string}>
     */
    private static function steps(mixed $list): array
    {
        $steps = [];

        foreach (self::items($list) as $step) {
            if (is_array($step) && self::isNumber($step['at'] ?? null) && in_array($step['op'] ?? null, SceneValidator::STEP_OPS, true) && is_string($step['layer'] ?? null)) {
                $steps[] = ['at' => (float) $step['at'], 'op' => $step['op'], 'layer' => $step['layer']];
            }
        }

        return $steps;
    }

    // ——— What is well formed ———

    /**
     * The keys of the layers that were accepted.
     *
     * @return list<string>
     */
    private static function layerKeys(mixed $layers): array
    {
        $keys = [];

        foreach (self::items($layers) as $layer) {
            if (is_array($layer) && is_string($layer['key'] ?? null)) {
                $keys[] = $layer['key'];
            }
        }

        return $keys;
    }

    /**
     * The animations whose layer and effect were accepted, with their index in the list. An effect that repeats with a
     * cycle under the floor has been refused (`cycle_short`) and is not analysed.
     *
     * @return list<array{0: int, 1: string, 2: array<string, mixed>}>
     */
    private static function effects(mixed $animations): array
    {
        $effects = [];

        foreach (self::items($animations) as $index => $animation) {
            $effect = is_array($animation) ? ($animation['effect'] ?? null) : null;

            if (! is_array($effect) || ! is_string($animation['layer'] ?? null) || ! self::wellFormed($effect)) {
                continue;
            }

            $effects[] = [$index, $animation['layer'], $effect];
        }

        return $effects;
    }

    /**
     * @param  array<string, mixed>  $effect
     */
    private static function wellFormed(array $effect): bool
    {
        $repeat = $effect['repeat'] ?? null;

        if (! self::isNumber($effect['dur'] ?? null) || ! self::isNumber($effect['delay'] ?? null)
            || ! ($repeat === 'indefinite' || (is_int($repeat) && $repeat >= 1))) {
            return false;
        }

        if (($repeat === 'indefinite' || $repeat > 1) && $effect['dur'] < SceneValidator::MIN_CYCLE_MS) {
            return false;
        }

        $kind = $effect['kind'] ?? null;

        if ($kind === 'scale') {
            $by = $effect['by'] ?? null;

            return is_array($by) && count($by) === 2 && self::isNumber($by[0] ?? null) && self::isNumber($by[1] ?? null) && is_bool($effect['autoRev'] ?? null);
        }

        if (($kind !== 'fade' && $kind !== 'rotate') || ! is_array($effect['keyframes'] ?? null)) {
            return false;
        }

        foreach ($effect['keyframes'] as $frame) {
            if (! is_array($frame) || count($frame) !== 2 || ! self::isNumber($frame[0] ?? null) || ! self::isNumber($frame[1] ?? null)) {
                return false;
            }
        }

        return $effect['keyframes'] !== [];
    }

    /**
     * @return list<mixed>
     */
    private static function items(mixed $list): array
    {
        return is_array($list) ? array_values($list) : [];
    }

    private static function isNumber(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }

    private static function join(string ...$parts): string
    {
        return implode('.', array_filter($parts, fn (string $part): bool => $part !== ''));
    }
}
