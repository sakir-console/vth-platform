/**
 * Motion safety of a scene (O-16; decisions D-244 and D-248; docs/interactive-slides.md "Flicker and shake").
 *
 * On a child's screen one picture (layer) never flashes more than 3 times a second and never shakes or pulses more
 * than 3 times a second, however its effects, delays, repeats and steps are combined. The numbers are the project's
 * Lottie standard (`LottieValidator`): at most 6 transitions in any sliding window of 1000 ms, a transition being a
 * monotone change of at least `flashMinSwing` (opacity), `shakeMinSwingDeg` (degrees) or `shakeMinSwingScale` (a
 * fraction of the size) between two turning points.
 *
 * This is the TypeScript form of the algorithm that the PHP `SceneMotion` (the authority) follows, as written out in
 * docs/interactive-slides.md "Flicker and shake". The two agree case by case with the shared vectors
 * `tests/Fixtures/scene/motion-cases.json`, which both test suites read. It is PURE: no DOM, no Vue, no clock, nothing
 * but `./types`, so the player's guard, the player's runtime, the effect builder and the converter all import this
 * one file.
 *
 * - `slideMotionProblems` is the check itself: what the server reports (`code`, `path` inside the slide) plus the
 *   animation, step list and layers it names.
 * - `withoutUnsafeMotion` is what the player does about a slide that fails it: an animation that the check names is
 *   dropped and the check runs again until it names none; the `onEnter` steps of a layer named by the check are
 *   dropped; in a step list named by the check the steps of its crowded layers are dropped (the button stays, and its
 *   jump still works).
 *
 * Every comparison uses a tolerance (values 1e-9, times 1e-6 ms) and evaluates times left to right as the document
 * writes them (`delay + k * dur + offset * dur`), so a sum cannot land on the other side of an edge in one language.
 */
import {
    SCENE_LIMITS,
    type SceneAnimation,
    type SceneEffect,
    type SceneHotspot,
    type SceneLayer,
    type SceneSlide,
    type SceneStep,
} from './types';

/** Tolerance for values (opacity, degrees, size). */
const EPSILON = 1e-9;
/** Tolerance for times, in milliseconds. */
const EPSILON_MS = 1e-6;

export type MotionCode = 'flash_rate' | 'shake_rate' | 'steps_dense';

/** `flash`: the fades of a layer (and its on-enter toggles). `shake`: its rotations and size changes. */
export type MotionTimeline = 'flash' | 'shake';

/** The parts of a slide that the check reads. */
export type MotionSlide = Pick<SceneSlide, 'layers' | 'hotspots' | 'animations' | 'onEnter'>;

/** One thing the check found wrong, as the server words it, plus what the player needs to act on it. */
export interface MotionProblem {
    code: MotionCode;
    /** Inside the slide, as the server reports it: `animations.<i>.effect`, `onEnter` or `hotspots.<h>.steps`. */
    path: string;
    /** The animation named (`flash_rate` and `shake_rate` on an effect), else null. */
    animation: number | null;
    /** The step list named: `'onEnter'`, or the index of the hotspot whose steps they are; null for an effect. */
    list: 'onEnter' | number | null;
    /** The layers at fault: the layer of the animation, or the layers whose toggles are crowded in the list. */
    layers: string[];
}

/** A point `[time in ms, value]` of what a layer does. */
export type MotionSample = readonly [number, number];

// ——— Swings ———

/**
 * The events of a list of samples (times not decreasing): the end time of every monotone stretch of change of at
 * least `minimum` between two turning points. A flat stretch counts once, at its first sample; the turning points are
 * the first and the last sample and every sample at which the direction flips.
 */
export function swingEvents(samples: readonly MotionSample[], minimum: number): number[] {
    const kept: MotionSample[] = [];

    for (const sample of samples) {
        const previous = kept[kept.length - 1];

        if (previous === undefined || Math.abs(sample[1] - previous[1]) > EPSILON) {
            kept.push(sample);
        }
    }

    const last = kept.length - 1;
    const turning = kept.filter((sample, index) => {
        if (index === 0 || index === last) {
            return true;
        }

        return (sample[1] - kept[index - 1]![1]) * (kept[index + 1]![1] - sample[1]) < 0;
    });
    const events: number[] = [];

    for (let i = 1; i < turning.length; i++) {
        if (Math.abs(turning[i]![1] - turning[i - 1]![1]) >= minimum - EPSILON) {
            events.push(turning[i]![0]);
        }
    }

    return events;
}

/**
 * Whether more than `max` events fall in a window of one second: the event `max` places after one falls less than a
 * second after it. A window is half open, so events exactly a second apart are in different windows.
 */
export function isCrowded(times: readonly number[], max: number): boolean {
    const sorted = [...times].sort((a, b) => a - b);

    for (let i = 0; i + max < sorted.length; i++) {
        if (sorted[i + max]! - sorted[i]! < SCENE_LIMITS.flashWindowMs - EPSILON_MS) {
            return true;
        }
    }

    return false;
}

// ——— Samples of an effect ———

/** The cycles looked at (the first `motionMaxCycles` at most), and whether the effect ends within them. */
function cyclesOf(effect: SceneEffect): { count: number; ends: boolean } {
    const max = SCENE_LIMITS.motionMaxCycles;

    if (effect.repeat === 'indefinite') {
        return { count: max, ends: false };
    }

    return { count: Math.min(effect.repeat, max), ends: effect.repeat <= max };
}

/**
 * A fade starts from the layer's own opacity (1), follows its keyframes cycle after cycle and, when it ends, falls back
 * to 1 (it does not hold): both jumps count.
 */
export function fadeSamples(effect: Extract<SceneEffect, { kind: 'fade' }>): MotionSample[] {
    const { delay, dur } = effect;
    const { count, ends } = cyclesOf(effect);
    const samples: MotionSample[] = [[delay, 1]];

    for (let k = 0; k < count; k++) {
        for (const [offset, value] of effect.keyframes) {
            samples.push([delay + k * dur + offset * dur, value]);
        }
    }

    if (ends) {
        samples.push([delay + count * dur, 1]);
    }

    return samples;
}

/** A rotation starts from the resting angle (0) and follows its keyframes cycle after cycle; it stays where it ended. */
export function rotateSamples(effect: Extract<SceneEffect, { kind: 'rotate' }>): MotionSample[] {
    const { delay, dur } = effect;
    const { count } = cyclesOf(effect);
    const samples: MotionSample[] = [[delay, 0]];

    for (let k = 0; k < count; k++) {
        for (const [offset, value] of effect.keyframes) {
            samples.push([delay + k * dur + offset * dur, value]);
        }
    }

    return samples;
}

/**
 * A size change goes from rest (0) to its peak (the larger distance from 1 of the two factors) and, with `autoRev`,
 * back; without it, the next cycle starts small again and the last one stays grown.
 */
export function scaleSamples(effect: Extract<SceneEffect, { kind: 'scale' }>): MotionSample[] {
    const { delay, dur, by, autoRev } = effect;
    const { count } = cyclesOf(effect);
    const peak = Math.max(Math.abs(by[0] - 1), Math.abs(by[1] - 1));
    const cycle = autoRev ? 2 * dur : dur;
    const samples: MotionSample[] = [[delay, 0]];

    for (let k = 0; k < count; k++) {
        samples.push([delay + k * cycle, 0], [delay + k * cycle + dur, peak]);

        if (autoRev) {
            samples.push([delay + k * cycle + 2 * dur, 0]);
        }
    }

    return samples;
}

/** Which timeline an effect belongs to: fades flash, rotations and size changes shake. */
export function timelineOf(effect: SceneEffect): MotionTimeline {
    return effect.kind === 'fade' ? 'flash' : 'shake';
}

/** The most events one second may hold on a timeline. */
export function maxEventsOf(timeline: MotionTimeline): number {
    return timeline === 'flash' ? SCENE_LIMITS.flashMaxTransitions : SCENE_LIMITS.shakeMaxSwings;
}

/** The swing events of one effect (milliseconds after the slide appears), on its own timeline. */
export function effectEvents(effect: SceneEffect): number[] {
    switch (effect.kind) {
        case 'fade':
            return swingEvents(fadeSamples(effect), SCENE_LIMITS.flashMinSwing);
        case 'rotate':
            return swingEvents(rotateSamples(effect), SCENE_LIMITS.shakeMinSwingDeg);
        case 'scale':
            return swingEvents(scaleSamples(effect), SCENE_LIMITS.shakeMinSwingScale);
    }
}

/**
 * Whether an effect can be read: numbers where numbers belong, a repeat that is a whole number or `'indefinite'`, and
 * (for a fade or a rotation) keyframes that are pairs of numbers. The player's guard only hands over such effects; this
 * keeps the check from throwing on anything else (it is not analysed, and was refused by the format before).
 */
function readable(effect: unknown): effect is SceneEffect {
    if (typeof effect !== 'object' || effect === null) {
        return false;
    }

    const { kind, dur, delay, repeat } = effect as Record<string, unknown>;
    const isNumber = (value: unknown): value is number => typeof value === 'number' && Number.isFinite(value);

    if (
        !isNumber(dur) ||
        !isNumber(delay) ||
        !(repeat === 'indefinite' || (Number.isInteger(repeat) && (repeat as number) >= 1))
    ) {
        return false;
    }

    if (kind === 'scale') {
        const { by, autoRev } = effect as Record<string, unknown>;

        return (
            Array.isArray(by) && by.length === 2 && isNumber(by[0]) && isNumber(by[1]) && typeof autoRev === 'boolean'
        );
    }

    if (kind !== 'fade' && kind !== 'rotate') {
        return false;
    }

    const { keyframes } = effect as Record<string, unknown>;

    return (
        Array.isArray(keyframes) &&
        keyframes.length > 0 &&
        keyframes.every(
            (frame) => Array.isArray(frame) && frame.length === 2 && isNumber(frame[0]) && isNumber(frame[1]),
        )
    );
}

/** An effect that goes round more than once with a cycle under the floor is the floor's to refuse, not analysed here. */
function underTheFloor(effect: SceneEffect): boolean {
    return (effect.repeat === 'indefinite' || effect.repeat > 1) && effect.dur < SCENE_LIMITS.minCycleMs;
}

// ——— Steps ———

function readableStep(step: unknown): step is SceneStep {
    if (typeof step !== 'object' || step === null) {
        return false;
    }

    const { at, op, layer } = step as Record<string, unknown>;

    return (
        typeof at === 'number' && Number.isFinite(at) && (op === 'show' || op === 'hide') && typeof layer === 'string'
    );
}

/**
 * The toggle times per layer of one step list: steps in time order (equal times in the order of the list, the order the
 * player runs them in), of the steps of one layer at one instant only the last, and a toggle is a step whose operation
 * differs from the one before it on that layer. The first step of a layer always is one: what state the layer is in
 * when a list starts is not known.
 */
export function toggleTimes(steps: readonly SceneStep[]): Map<string, number[]> {
    const ordered = steps
        .filter(readableStep)
        .map((step, index) => ({ step, index }))
        .sort((a, b) => a.step.at - b.step.at || a.index - b.index);
    const kept = new Map<string, SceneStep[]>();

    for (const { step } of ordered) {
        const list = kept.get(step.layer) ?? [];

        if (list.length > 0 && list[list.length - 1]!.at === step.at) {
            list[list.length - 1] = step;
        } else {
            list.push(step);
        }

        kept.set(step.layer, list);
    }

    const toggles = new Map<string, number[]>();

    for (const [layer, list] of kept) {
        const times: number[] = [];
        let previous: SceneStep['op'] | null = null;

        for (const step of list) {
            if (step.op !== previous) {
                times.push(step.at);
            }

            previous = step.op;
        }

        toggles.set(layer, times);
    }

    return toggles;
}

/** The layers of a step list whose toggles are crowded (more than `stepMaxToggles` in a window of one second). */
export function crowdedLayers(steps: readonly SceneStep[]): string[] {
    const crowded: string[] = [];

    for (const [layer, times] of toggleTimes(steps)) {
        if (isCrowded(times, SCENE_LIMITS.stepMaxToggles)) {
            crowded.push(layer);
        }
    }

    return crowded;
}

// ——— The check ———

function listOf<T>(value: readonly T[] | undefined): readonly T[] {
    return Array.isArray(value) ? value : [];
}

/**
 * What is wrong with the motion of one slide, in the order the server reports it: first every step list on its own
 * (`onEnter`, then the hotspots), then for every layer, in the order of `layers`, its flash timeline and its shake
 * timeline. One problem per list and per timeline.
 */
export function slideMotionProblems(slide: MotionSlide): MotionProblem[] {
    const problems: MotionProblem[] = [];
    const onEnter = listOf(slide.onEnter);
    const lists: { path: string; list: 'onEnter' | number; steps: readonly SceneStep[] }[] = [
        { path: 'onEnter', list: 'onEnter', steps: onEnter },
        ...listOf<SceneHotspot>(slide.hotspots).map((hotspot, index) => ({
            path: `hotspots.${index}.steps`,
            list: index,
            steps: listOf(hotspot?.steps),
        })),
    ];

    for (const { path, list, steps } of lists) {
        const layers = crowdedLayers(steps);

        if (layers.length > 0) {
            problems.push({ code: 'steps_dense', path, animation: null, list, layers });
        }
    }

    const effects: { index: number; layer: string; effect: SceneEffect }[] = [];

    listOf<SceneAnimation>(slide.animations).forEach((animation, index) => {
        if (typeof animation?.layer === 'string' && readable(animation.effect) && !underTheFloor(animation.effect)) {
            effects.push({ index, layer: animation.layer, effect: animation.effect });
        }
    });

    const enterToggles = toggleTimes(onEnter);

    for (const layerItem of listOf<SceneLayer>(slide.layers)) {
        const layer = layerItem?.key;

        if (typeof layer !== 'string') {
            continue;
        }

        const mine = effects.filter((item) => item.layer === layer);

        // Flash: the fades, effect after effect, then the on-enter toggles (they run on the clock of the effects).
        let flash: number[] = [];
        let flagged = false;

        for (const { index, effect } of mine) {
            if (effect.kind !== 'fade') {
                continue;
            }

            flash = flash.concat(effectEvents(effect));

            if (isCrowded(flash, SCENE_LIMITS.flashMaxTransitions)) {
                problems.push({
                    code: 'flash_rate',
                    path: `animations.${index}.effect`,
                    animation: index,
                    list: null,
                    layers: [layer],
                });
                flagged = true;

                break;
            }
        }

        // A list that is too busy on its own has been reported already.
        const toggles = enterToggles.get(layer) ?? [];

        if (
            !flagged &&
            !isCrowded(toggles, SCENE_LIMITS.flashMaxTransitions) &&
            isCrowded(flash.concat(toggles), SCENE_LIMITS.flashMaxTransitions)
        ) {
            problems.push({ code: 'flash_rate', path: 'onEnter', animation: null, list: 'onEnter', layers: [layer] });
        }

        // Shake: the rotations and the size changes together.
        let shake: number[] = [];

        for (const { index, effect } of mine) {
            if (effect.kind === 'fade') {
                continue;
            }

            shake = shake.concat(effectEvents(effect));

            if (isCrowded(shake, SCENE_LIMITS.shakeMaxSwings)) {
                problems.push({
                    code: 'shake_rate',
                    path: `animations.${index}.effect`,
                    animation: index,
                    list: null,
                    layers: [layer],
                });

                break;
            }
        }
    }

    return problems;
}

// ——— What the player does about it ———

/** The result of `withoutUnsafeMotion`: the slide that is safe to play, and how many parts were left out of it. */
export interface CalmSlide<T extends MotionSlide> {
    slide: T;
    /** Animations, steps and buttons left out. */
    dropped: number;
}

/**
 * The slide with what the check names left out, until the check names nothing:
 *
 * - an animation named by `flash_rate` or `shake_rate` is dropped (the others stay, as the server names the first one
 *   that makes the timeline too busy);
 * - the `onEnter` steps of a layer named by `flash_rate` at `onEnter` are dropped (the fades stay);
 * - in a step list named by `steps_dense` the steps of the crowded layers are dropped; a button left with neither a jump
 *   nor a step is left out too (no dead button), a button that jumps stays.
 *
 * Every round leaves out at least one part, so it ends. A slide that passes is returned as it is (the same object).
 */
export function withoutUnsafeMotion<T extends MotionSlide>(slide: T): CalmSlide<T> {
    let current = slide;
    let dropped = 0;

    for (let problems = slideMotionProblems(current); problems.length > 0; problems = slideMotionProblems(current)) {
        const animations = new Set<number>();
        const enterLayers = new Set<string>();
        const listLayers = new Map<number, Set<string>>();

        for (const problem of problems) {
            if (problem.animation !== null) {
                animations.add(problem.animation);
            } else if (problem.list === 'onEnter') {
                problem.layers.forEach((layer) => enterLayers.add(layer));
            } else if (problem.list !== null) {
                listLayers.set(problem.list, new Set([...(listLayers.get(problem.list) ?? []), ...problem.layers]));
            }
        }

        const keepAnimation = (_animation: SceneAnimation, index: number): boolean => !animations.has(index);
        const keepStep = (layers: ReadonlySet<string>) => (step: SceneStep) => !layers.has(step.layer);
        const nextAnimations = current.animations.filter(keepAnimation);
        const nextOnEnter = current.onEnter.filter(keepStep(enterLayers));

        // The steps of the busy lists go first, then a button left with nothing at all (and no jump) goes with them.
        let removedSteps = current.onEnter.length - nextOnEnter.length;
        const hotspots: SceneHotspot[] = [];
        let removedHotspots = 0;

        current.hotspots.forEach((hotspot, index) => {
            const layers = listLayers.get(index);

            if (layers === undefined) {
                hotspots.push(hotspot);

                return;
            }

            const steps = hotspot.steps.filter(keepStep(layers));
            removedSteps += hotspot.steps.length - steps.length;

            if (hotspot.jump === null && steps.length === 0) {
                removedHotspots += 1;

                return;
            }

            hotspots.push({ ...hotspot, steps });
        });

        dropped += current.animations.length - nextAnimations.length + removedSteps + removedHotspots;
        current = { ...current, animations: nextAnimations, onEnter: nextOnEnter, hotspots };
    }

    return { slide: current, dropped };
}

/** Slides already judged: asking again for the same slide gives the same answer and the same object. */
const calmed = new WeakMap<object, MotionSlide>();

/**
 * The slide the player may play: `withoutUnsafeMotion`, remembered per slide object so that a slide seen twice is the
 * same object twice (a view that keys its drawing on the slide does not start over for nothing).
 */
export function playableSlide<T extends SceneSlide>(slide: T): T {
    if (typeof slide !== 'object' || slide === null) {
        return slide;
    }

    const known = calmed.get(slide);

    if (known !== undefined) {
        return known as T;
    }

    const { slide: safe } = withoutUnsafeMotion(slide);
    calmed.set(slide, safe);

    return safe;
}
