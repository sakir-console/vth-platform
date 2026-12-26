/**
 * A scene's looping or repeating effects as Web Animations (O-16; docs/interactive-slides.md). Pure: it only builds
 * the keyframes and timing; `SceneBoard.vue` hands them to `element.animate`.
 *
 * - One animation per effect. `delay` counts from the moment the slide appears; `repeat` is the number of cycles
 *   (`'indefinite'` goes on for as long as the slide is shown) and every cycle starts again at the first keyframe.
 * - `scale` grows to `by` and, with `autoRev`, back: one cycle is then twice `dur`. Without `autoRev` and with a
 *   finite `repeat` it keeps the final size (`fill: forwards`), as PowerPoint's Grow/Shrink does.
 * - `fade` follows its `[offset, opacity]` keyframes over one `dur` and replaces the picture's opacity.
 * - `rotate` follows its `[offset, degrees]` keyframes over one `dur`, the angle relative to the picture's resting
 *   position. A wobble such as Teeter is one cycle (0, -a, +a, 0) that repeats whole, never a stroke at a time.
 * - Scale and rotation use `composite: 'add'`, so effects on one picture combine.
 * - A cycle that repeats is never shorter than `SCENE_LIMITS.minCycleMs`: the guard already refuses such an effect,
 *   and this is the second wall, so nothing handed to the browser can flicker or shake faster.
 * - Motion safety (D-244/D-248, `sceneMotion.ts`): the guard drops an effect that flashes or shakes more than 3 times a
 *   second, alone or with the other effects of its layer. This is the second wall for one effect handed to it directly:
 *   an effect that breaks the rule by itself gets the shortest cycle (rounded up to a whole millisecond) with which it
 *   keeps the rule, slower but still the same movement; one that cannot be made safe within `MAX_SAFE_CYCLE_MS` is
 *   handed over as a movement that does nothing. The animation that comes out never breaks the rule. (The combination of
 *   several effects on one layer is `playableSlide`'s: the runtime only hands out the animations of a slide that passed.)
 */
import { effectEvents, isCrowded, maxEventsOf, timelineOf } from './sceneMotion';
import { SCENE_LIMITS, type SceneEffect } from './types';

export interface WebAnimation {
    keyframes: Keyframe[];
    options: KeyframeAnimationOptions;
}

/** The longest cycle a stretched effect gets (ten times the longest `dur` the format allows); beyond it, no movement. */
export const MAX_SAFE_CYCLE_MS = 10 * SCENE_LIMITS.maxMs;

function iterationsOf(repeat: number | 'indefinite'): number {
    return repeat === 'indefinite' ? Infinity : Math.max(1, repeat);
}

/** `dur`, but at least `minCycleMs` when the effect goes round more than once, and at least 1 ms always. */
function cycleOf(dur: number, repeat: number | 'indefinite'): number {
    return Math.max(repeat === 'indefinite' || repeat > 1 ? SCENE_LIMITS.minCycleMs : 1, dur);
}

/** Whether an effect with this `dur` (and its own `delay`, `repeat`) flashes or shakes too fast on its timeline. */
function tooFast(effect: SceneEffect, dur: number): boolean {
    return isCrowded(effectEvents({ ...effect, dur }), maxEventsOf(timelineOf(effect)));
}

/**
 * The cycle length that keeps the motion rule for this effect alone: `dur` (with the floor) when that already does,
 * else the shortest whole number of milliseconds that does, else null (it cannot, within `MAX_SAFE_CYCLE_MS`).
 * Stretching `dur` stretches every distance between two events in the same proportion, so the cycle that is long
 * enough follows from the busiest stretch of one cycle of length 1.
 */
export function safeCycleOf(effect: SceneEffect): number | null {
    const dur = cycleOf(effect.dur, effect.repeat);

    if (!tooFast(effect, dur)) {
        return dur;
    }

    const events = effectEvents({ ...effect, dur: 1, delay: 0 }).sort((a, b) => a - b);
    const max = maxEventsOf(timelineOf(effect));
    let busiest = Infinity;

    for (let i = 0; i + max < events.length; i++) {
        busiest = Math.min(busiest, events[i + max]! - events[i]!);
    }

    let stretched = Math.max(dur, Math.ceil(SCENE_LIMITS.flashWindowMs / busiest));

    // The estimate is exact up to rounding; the check itself has the last word.
    for (let tries = 0; tries < 4 && Number.isFinite(stretched) && stretched <= MAX_SAFE_CYCLE_MS; tries++) {
        if (!tooFast(effect, stretched)) {
            return stretched;
        }

        stretched = Math.ceil(stretched * 1.01) + 1;
    }

    return null;
}

/** A movement that does nothing: how an effect that cannot be made safe is handed to the browser. */
function stillAnimation(effect: SceneEffect): WebAnimation {
    const rest =
        effect.kind === 'fade'
            ? [{ opacity: 1 }, { opacity: 1 }]
            : [
                  { transform: effect.kind === 'scale' ? 'scale(1)' : 'rotate(0deg)' },
                  { transform: effect.kind === 'scale' ? 'scale(1)' : 'rotate(0deg)' },
              ];

    return {
        keyframes: rest,
        options: {
            delay: 0,
            duration: 1,
            iterations: 1,
            fill: 'none',
            easing: 'linear',
            composite: effect.kind === 'fade' ? 'replace' : 'add',
        },
    };
}

export function effectToAnimation(effect: SceneEffect): WebAnimation {
    const dur = safeCycleOf(effect);

    if (dur === null) {
        return stillAnimation(effect);
    }

    switch (effect.kind) {
        case 'scale': {
            const [bx, by] = effect.by;
            const holds = !effect.autoRev && effect.repeat !== 'indefinite';

            return {
                keyframes: [
                    { transform: 'scale(1)' },
                    { transform: `scale(${bx}, ${by})` },
                    ...(effect.autoRev ? [{ transform: 'scale(1)' }] : []),
                ],
                options: {
                    delay: effect.delay,
                    duration: effect.autoRev ? dur * 2 : dur,
                    iterations: iterationsOf(effect.repeat),
                    fill: holds ? 'forwards' : 'none',
                    easing: 'linear',
                    composite: 'add',
                },
            };
        }
        case 'fade':
            return {
                keyframes: effect.keyframes.map(([offset, opacity]) => ({ offset, opacity })),
                options: {
                    delay: effect.delay,
                    duration: dur,
                    iterations: iterationsOf(effect.repeat),
                    fill: 'none',
                    easing: 'linear',
                    composite: 'replace',
                },
            };
        case 'rotate':
            return {
                keyframes: effect.keyframes.map(([offset, degrees]) => ({
                    offset,
                    transform: `rotate(${degrees}deg)`,
                })),
                options: {
                    delay: effect.delay,
                    duration: dur,
                    iterations: iterationsOf(effect.repeat),
                    fill: 'forwards',
                    easing: 'linear',
                    composite: 'add',
                },
            };
    }
}
