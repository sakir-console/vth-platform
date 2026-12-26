import { describe, expect, it } from 'vitest';

import { effectToAnimation, type WebAnimation } from '../sceneEffects';
import { SCENE_LIMITS, type SceneEffect } from '../types';
import { TEETER } from './sceneFixtures';

/*
 * jsdom has no Web Animations, so the animation tests of SceneSlide only see the options handed to `element.animate`
 * and never a timeline. This is a small model of what a browser does with those options (delay, iterations that
 * restart at the first keyframe, fill, `composite: 'add'`), used to read the picture's angle, size and opacity at a
 * given time. It checks the effects as a child sees them (a wobble that repeats whole, a size that is kept) without
 * a browser; the real-browser run of the same game is the Playwright flow.
 */
interface Sample {
    /** Degrees, the sum of every rotation on the picture. */
    rotate: number;
    /** The product of every scale. */
    scale: number;
    /** The opacity, 1 when no fade is active. */
    opacity: number;
}

function parse(frame: Keyframe): { rotate?: number; scale?: number; opacity?: number } {
    const transform = typeof frame.transform === 'string' ? frame.transform : '';
    const rotate = /rotate\((-?[\d.]+)deg\)/.exec(transform);
    const scale = /scale\(([\d.]+)/.exec(transform);

    return {
        rotate: rotate === null ? undefined : Number(rotate[1]),
        scale: scale === null ? undefined : Number(scale[1]),
        opacity: typeof frame.opacity === 'number' ? frame.opacity : undefined,
    };
}

/** The value of a keyframed property at an offset (0 to 1) of one cycle, by straight lines between the frames. */
function at(animation: WebAnimation, property: 'rotate' | 'scale' | 'opacity', offset: number): number | undefined {
    const frames = animation.keyframes.map((frame, index, all) => ({
        offset: typeof frame.offset === 'number' ? frame.offset : index / (all.length - 1),
        value: parse(frame)[property],
    }));

    if (frames.some((frame) => frame.value === undefined)) {
        return undefined;
    }

    for (let i = 1; i < frames.length; i++) {
        const from = frames[i - 1]!;
        const to = frames[i]!;

        if (offset <= to.offset) {
            const span = to.offset - from.offset;

            return from.value! + (to.value! - from.value!) * (span === 0 ? 1 : (offset - from.offset) / span);
        }
    }

    return frames[frames.length - 1]!.value;
}

/** Where in the animation `t` ms after the slide appeared is: a cycle offset, or its end state, or not started. */
function position(animation: WebAnimation, t: number): number | 'before' | 'held' | 'gone' {
    const {
        delay = 0,
        duration,
        iterations = 1,
        fill,
    } = animation.options as {
        delay?: number;
        duration: number;
        iterations?: number;
        fill?: string;
    };
    const local = t - delay;

    if (local < 0) {
        return 'before';
    }

    if (local >= duration * iterations) {
        return fill === 'forwards' ? 'held' : 'gone';
    }

    return (local % duration) / duration;
}

function sample(effects: SceneEffect[], t: number): Sample {
    let rotate = 0;
    let scale = 1;
    let opacity = 1;

    for (const effect of effects) {
        const animation = effectToAnimation(effect);
        const where = position(animation, t);

        if (where === 'before' || where === 'gone') {
            continue;
        }

        const offset = where === 'held' ? 1 : where;

        rotate += at(animation, 'rotate', offset) ?? 0;
        scale *= at(animation, 'scale', offset) ?? 1;
        opacity = at(animation, 'opacity', offset) ?? opacity;
    }

    return { rotate, scale, opacity };
}

const angle = (effect: SceneEffect, t: number) => sample([effect], t).rotate;

describe('the effects as a timeline', () => {
    describe('a Teeter: one wobble cycle, repeated whole', () => {
        // 0 -> -5 -> +5 -> 0 over 600 ms, three times, starting 200 ms after the slide appears
        it('rests before it starts, wobbles through each cycle and rests when it has repeated enough', () => {
            expect(angle(TEETER, 0)).toBe(0);
            expect(angle(TEETER, 199)).toBe(0);
            expect(angle(TEETER, 200)).toBeCloseTo(0, 9);
            expect(angle(TEETER, 350)).toBeCloseTo(-5, 9); // a quarter of the cycle
            expect(angle(TEETER, 500)).toBeCloseTo(0, 9); // the middle
            expect(angle(TEETER, 650)).toBeCloseTo(5, 9); // three quarters
            expect(angle(TEETER, 800)).toBeCloseTo(0, 9); // the cycle ends where it began
        });

        it('does the same in the second and third cycle, and then stops at rest, not turned', () => {
            for (const cycle of [0, 1, 2]) {
                const start = 200 + cycle * 600;

                expect(angle(TEETER, start + 150)).toBeCloseTo(-5, 9);
                expect(angle(TEETER, start + 450)).toBeCloseTo(5, 9);
            }

            for (const t of [2000, 2100, 5000, 60_000]) {
                expect(angle(TEETER, t)).toBeCloseTo(0, 9);
            }
        });

        it('never turns further than its keyframes, whenever it is looked at', () => {
            for (let t = 0; t < 4000; t += 7) {
                expect(Math.abs(angle(TEETER, t))).toBeLessThanOrEqual(5 + 1e-9);
            }
        });

        it('keeps wobbling for the whole of a repeat of ten, as PowerPoint does (the owner’s deck)', () => {
            // A one second wobble with five strokes (2, -2, 2, -2, 0), ten times: it must still move at 9.4 s.
            const wobble: SceneEffect = {
                kind: 'rotate',
                keyframes: [
                    [0, 0],
                    [0.1, 2],
                    [0.3, -2],
                    [0.5, 2],
                    [0.7, -2],
                    [1, 0],
                ],
                dur: 1000,
                repeat: 10,
                delay: 0,
            };

            expect(angle(wobble, 100)).toBeCloseTo(2, 9);
            expect(angle(wobble, 2700)).toBeCloseTo(-2, 9); // where the per-stroke form had already stopped
            expect(angle(wobble, 8100)).toBeCloseTo(2, 9);
            expect(angle(wobble, 9300)).toBeCloseTo(-2, 9);
            expect(angle(wobble, 10_000)).toBeCloseTo(0, 9);
            expect(angle(wobble, 12_000)).toBeCloseTo(0, 9);
        });

        it('goes on for as long as the slide is shown with repeat “indefinite”, in time with its cycle', () => {
            const forever: SceneEffect = {
                ...(TEETER as Extract<SceneEffect, { kind: 'rotate' }>),
                repeat: 'indefinite',
            };

            for (const cycle of [0, 1, 7, 100, 1000]) {
                const start = 200 + cycle * 600;

                expect(angle(forever, start)).toBeCloseTo(0, 6);
                expect(angle(forever, start + 150)).toBeCloseTo(-5, 6);
                expect(angle(forever, start + 450)).toBeCloseTo(5, 6);
            }
        });
    });

    describe('a single turn', () => {
        const turn: SceneEffect = {
            kind: 'rotate',
            keyframes: [
                [0, 0],
                [1, 90],
            ],
            dur: 1000,
            repeat: 1,
            delay: 0,
        };

        it('turns a quarter and stays turned', () => {
            expect(angle(turn, 500)).toBeCloseTo(45, 9);
            expect(angle(turn, 1000)).toBeCloseTo(90, 9);
            expect(angle(turn, 30_000)).toBeCloseTo(90, 9);
        });
    });

    describe('a scale', () => {
        const grow = (autoRev: boolean, repeat: number | 'indefinite'): SceneEffect => ({
            kind: 'scale',
            by: [1.5, 1.5],
            dur: 2000,
            autoRev,
            repeat,
            delay: 0,
        });
        const size = (effect: SceneEffect, t: number) => sample([effect], t).scale;

        it('without autoRev grows and keeps the grown size, like PowerPoint’s Grow/Shrink', () => {
            const effect = grow(false, 1);

            expect(size(effect, 0)).toBe(1);
            expect(size(effect, 1000)).toBeCloseTo(1.25, 9);
            expect(size(effect, 2000)).toBeCloseTo(1.5, 9);
            expect(size(effect, 10_000)).toBeCloseTo(1.5, 9);
        });

        it('keeps the grown size after its last repeat too', () => {
            const effect = grow(false, 2);

            expect(size(effect, 3000)).toBeCloseTo(1.25, 9); // the second growth
            expect(size(effect, 4000)).toBeCloseTo(1.5, 9);
            expect(size(effect, 9000)).toBeCloseTo(1.5, 9);
        });

        it('with autoRev goes out and back, and is the size it was after the last cycle', () => {
            const effect = grow(true, 1);

            expect(size(effect, 2000)).toBeCloseTo(1.5, 9); // out for dur, back for dur
            expect(size(effect, 3000)).toBeCloseTo(1.25, 9);
            expect(size(effect, 4000)).toBeCloseTo(1, 9);
            expect(size(effect, 9000)).toBe(1);
        });

        it('goes on pulsing, in time, while the slide is shown', () => {
            const pulse = grow(true, 'indefinite');

            for (const cycle of [0, 1, 9, 400]) {
                expect(size(pulse, cycle * 4000 + 2000)).toBeCloseTo(1.5, 6);
                expect(size(pulse, cycle * 4000)).toBeCloseTo(1, 6);
            }
        });
    });

    describe('a fade', () => {
        const fade: SceneEffect = {
            kind: 'fade',
            keyframes: [
                [0, 1],
                [0.5, 0.4],
                [1, 1],
            ],
            dur: 1000,
            repeat: 2,
            delay: 0,
        };

        it('dips and comes back each cycle, and leaves the picture as it was', () => {
            expect(sample([fade], 500).opacity).toBeCloseTo(0.4, 9);
            expect(sample([fade], 1500).opacity).toBeCloseTo(0.4, 9);
            expect(sample([fade], 2000).opacity).toBe(1);
            expect(sample([fade], 9000).opacity).toBe(1);
        });
    });

    it('lets several effects on one picture combine: a pulse in size while it wobbles', () => {
        const pulse: SceneEffect = {
            kind: 'scale',
            by: [1.2, 1.2],
            dur: 500,
            autoRev: true,
            repeat: 'indefinite',
            delay: 0,
        };
        const both = sample([pulse, TEETER], 350);

        expect(both.rotate).toBeCloseTo(-5, 9);
        expect(both.scale).toBeCloseTo(1.14, 9);
        expect(sample([pulse], 350).rotate).toBe(0);
    });

    describe('what a child’s screen can bear', () => {
        it('goes round no faster than three times a second (WCAG 2.3.1) once the shortest cycle is applied', () => {
            expect(1000 / SCENE_LIMITS.minCycleMs).toBeLessThanOrEqual(3);

            // an effect that asks for a 1 ms cycle for ever is held to the minimum: it moves, but slowly
            const strobe: SceneEffect = {
                kind: 'fade',
                keyframes: [
                    [0, 1],
                    [0.5, 0],
                    [1, 1],
                ],
                dur: 1,
                repeat: 'indefinite',
                delay: 0,
            };
            const samples = Array.from({ length: 40 }, (_unused, i) => sample([strobe], i).opacity);

            // 40 ms into a 400 ms cycle the picture has hardly begun to fade; at 1 ms cycles it would have flipped 20 times
            expect(Math.min(...samples)).toBeGreaterThan(0.79);
        });
    });
});
