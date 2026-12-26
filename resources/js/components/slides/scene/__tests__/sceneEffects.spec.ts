import { describe, expect, it } from 'vitest';

import { effectToAnimation, MAX_SAFE_CYCLE_MS, safeCycleOf } from '../sceneEffects';
import { effectEvents, isCrowded, maxEventsOf, timelineOf } from '../sceneMotion';
import { SCENE_LIMITS, type SceneEffect } from '../types';
import { TEETER, TURN } from './sceneFixtures';
import { MOTION_CASES, motionCase } from './sceneMotionCases';

describe('effectToAnimation', () => {
    it('makes a pulse of a scale with autoRev: out and back, a cycle of twice the duration, composited', () => {
        const { keyframes, options } = effectToAnimation({
            kind: 'scale',
            by: [1.05, 1.1],
            dur: 500,
            autoRev: true,
            repeat: 'indefinite',
            delay: 200,
        });

        expect(keyframes).toEqual([
            { transform: 'scale(1)' },
            { transform: 'scale(1.05, 1.1)' },
            { transform: 'scale(1)' },
        ]);
        expect(options).toEqual({
            delay: 200,
            duration: 1000,
            iterations: Infinity,
            fill: 'none',
            easing: 'linear',
            composite: 'add',
        });
    });

    it('grows without autoRev: two keyframes, one duration, a counted repeat', () => {
        const { keyframes, options } = effectToAnimation({
            kind: 'scale',
            by: [2, 2],
            dur: 800,
            autoRev: false,
            repeat: 3,
            delay: 0,
        });

        expect(keyframes).toEqual([{ transform: 'scale(1)' }, { transform: 'scale(2, 2)' }]);
        expect(options.duration).toBe(800);
        expect(options.iterations).toBe(3);
        expect(options.composite).toBe('add');
    });

    describe('what a scale leaves behind', () => {
        const scale = (autoRev: boolean, repeat: number | 'indefinite') =>
            effectToAnimation({ kind: 'scale', by: [1.5, 1.5], dur: 2000, autoRev, repeat, delay: 0 }).options.fill;

        it('keeps the grown size without autoRev and with a finite repeat, as PowerPoint’s Grow/Shrink does', () => {
            expect(scale(false, 1)).toBe('forwards');
            expect(scale(false, 5)).toBe('forwards');
        });

        it('lets go of it when the effect goes back by itself or never ends', () => {
            expect(scale(true, 1)).toBe('none');
            expect(scale(true, 'indefinite')).toBe('none');
            expect(scale(false, 'indefinite')).toBe('none');
        });
    });

    it('follows the keyframes of a fade and replaces the opacity', () => {
        const { keyframes, options } = effectToAnimation({
            kind: 'fade',
            keyframes: [
                [0, 1],
                [0.2, 0.5],
                [0.8, 0.5],
                [1, 1],
            ],
            dur: 1000,
            repeat: 'indefinite',
            delay: 0,
        });

        expect(keyframes).toEqual([
            { offset: 0, opacity: 1 },
            { offset: 0.2, opacity: 0.5 },
            { offset: 0.8, opacity: 0.5 },
            { offset: 1, opacity: 1 },
        ]);
        expect(options).toEqual({
            delay: 0,
            duration: 1000,
            iterations: Infinity,
            fill: 'none',
            easing: 'linear',
            composite: 'replace',
        });
    });

    describe('rotate', () => {
        it('is one animation for the whole cycle: the angles of the keyframes, added to the resting position', () => {
            const { keyframes, options } = effectToAnimation(TEETER);

            expect(keyframes).toEqual([
                { offset: 0, transform: 'rotate(0deg)' },
                { offset: 0.25, transform: 'rotate(-5deg)' },
                { offset: 0.75, transform: 'rotate(5deg)' },
                { offset: 1, transform: 'rotate(0deg)' },
            ]);
            expect(options).toEqual({
                delay: 200,
                duration: 600,
                iterations: 3,
                fill: 'forwards',
                easing: 'linear',
                composite: 'add',
            });
        });

        it('repeats the cycle, not a stroke: the effect’s repeat is the iteration count of its one animation', () => {
            expect(effectToAnimation({ ...TEETER, repeat: 10 }).options.iterations).toBe(10);
            expect(effectToAnimation({ ...TEETER, repeat: 'indefinite' }).options.iterations).toBe(Infinity);
        });

        it('turns once and stays turned when the cycle is a single turn', () => {
            const { keyframes, options } = effectToAnimation({
                kind: 'rotate',
                keyframes: TURN,
                dur: 500,
                repeat: 1,
                delay: 0,
            });

            expect(keyframes).toEqual([
                { offset: 0, transform: 'rotate(0deg)' },
                { offset: 1, transform: 'rotate(90deg)' },
            ]);
            expect(options).toMatchObject({ iterations: 1, fill: 'forwards', composite: 'add' });
        });
    });

    describe('the shortest cycle', () => {
        it('never makes a duration below 1 ms, nor an iteration count below 1', () => {
            expect(
                effectToAnimation({ kind: 'rotate', keyframes: TURN, dur: 0, repeat: 0, delay: 0 }).options,
            ).toMatchObject({
                duration: 1,
                iterations: 1,
            });
        });

        it.each([
            ['a scale', { kind: 'scale', by: [1.2, 1.2], dur: 50, autoRev: false, delay: 0 }, 400],
            ['a scale that goes back', { kind: 'scale', by: [1.2, 1.2], dur: 50, autoRev: true, delay: 0 }, 800],
            [
                'a fade',
                {
                    kind: 'fade',
                    keyframes: [
                        [0, 1],
                        [1, 0],
                    ],
                    dur: 50,
                    delay: 0,
                },
                400,
            ],
            ['a rotation', { kind: 'rotate', keyframes: TURN, dur: 50, delay: 0 }, 400],
        ] as const)('holds a repeating %s to at least minCycleMs per cycle', (_name, effect, duration) => {
            expect(SCENE_LIMITS.minCycleMs).toBe(400);

            for (const repeat of ['indefinite', 2] as const) {
                const { options } = effectToAnimation({ ...effect, repeat } as never);

                expect(options.duration).toBe(duration);
            }
        });

        it('leaves a short effect that runs once as it is', () => {
            expect(
                effectToAnimation({ kind: 'rotate', keyframes: TURN, dur: 50, repeat: 1, delay: 0 }).options.duration,
            ).toBe(50);
        });
    });
});

/** The effect as the browser will play it: the cycle that was handed over (a scale that goes back takes two of them). */
function playedAs(effect: SceneEffect): SceneEffect {
    const { options } = effectToAnimation(effect);
    const cycles = effect.kind === 'scale' && effect.autoRev ? 2 : 1;

    return { ...effect, dur: Number(options.duration) / cycles };
}

const tooFast = (effect: SceneEffect): boolean => isCrowded(effectEvents(effect), maxEventsOf(timelineOf(effect)));

const STROBE: SceneEffect = {
    kind: 'fade',
    keyframes: [
        [0, 0],
        [1 / 7, 1],
        [2 / 7, 0],
        [3 / 7, 1],
        [4 / 7, 0],
        [5 / 7, 1],
        [6 / 7, 0],
        [1, 1],
    ],
    dur: 400,
    repeat: 'indefinite',
    delay: 0,
};

const DENSE: SceneEffect = {
    kind: 'fade',
    keyframes: [
        [0, 0],
        [1e-7, 1],
        [2e-7, 0],
        [3e-7, 1],
        [4e-7, 0],
        [5e-7, 1],
        [6e-7, 0],
        [1, 1],
    ],
    dur: 400,
    repeat: 'indefinite',
    delay: 0,
};

describe('motion safety: nothing handed to the browser flashes or shakes more than 3 times a second', () => {
    const effects = MOTION_CASES.flatMap((c) => c.animations.map((a) => ({ name: c.name, effect: a.effect })));

    it('has effects to look at: the vectors hold many, strobes and the owner’s alike', () => {
        expect(effects.length).toBeGreaterThan(100);
        expect(effects.some(({ effect }) => tooFast(effect))).toBe(true);
    });

    it('does not touch an effect the rule accepts: the same cycle as the floor alone would give', () => {
        for (const { name, effect } of effects.filter(({ effect: e }) => !tooFast(e))) {
            const floor = Math.max(
                effect.repeat === 'indefinite' || effect.repeat > 1 ? SCENE_LIMITS.minCycleMs : 1,
                effect.dur,
            );

            expect(safeCycleOf(effect), name).toBe(floor);
            expect(playedAs(effect).dur, name).toBe(floor);
        }
    });

    it('never hands over an effect that is too fast by itself, whatever the vectors hold', () => {
        for (const { name, effect } of effects) {
            expect(tooFast(playedAs(effect)), name).toBe(false);
        }
    });

    it('keeps the owner’s Pulse, Teeter and grow exactly as they were', () => {
        const pulse = motionCase('owner: Pulse, 1000 ms, endless').animations[0]!.effect;
        const teeter = motionCase('owner: Teeter, 500 ms, endless').animations[0]!.effect;
        const grow = motionCase('owner: Pulse with its 5% grow and back on one layer').animations.find(
            (a) => a.effect.kind === 'scale',
        )!.effect;

        expect(effectToAnimation(pulse).options).toMatchObject({ duration: 1000, iterations: Infinity });
        expect(effectToAnimation(teeter).options).toMatchObject({ duration: 500, iterations: Infinity });
        expect(effectToAnimation(grow).options).toMatchObject({ duration: 2 * grow.dur });
    });

    it('slows a strobe down until it keeps the rule, and no more than it must', () => {
        const dur = safeCycleOf(STROBE)!;

        expect(dur).toBeGreaterThan(400);
        expect(tooFast({ ...STROBE, dur })).toBe(false);
        expect(tooFast({ ...STROBE, dur: dur - 2 })).toBe(true);
        expect(effectToAnimation(STROBE).options).toMatchObject({ duration: dur, iterations: Infinity });
        // The movement is the same one, only slower.
        expect(effectToAnimation(STROBE).keyframes).toHaveLength(8);
    });

    it('slows a shake the same way, and leaves a size change that goes back alone when it is slow enough', () => {
        const zigzag = motionCase('shake: a -360 and +360 zigzag in 400 ms, endless').animations[0]!.effect;
        const pulses: SceneEffect = {
            kind: 'scale',
            by: [4, 4],
            dur: 400,
            autoRev: true,
            repeat: 'indefinite',
            delay: 0,
        };

        expect(tooFast(zigzag)).toBe(true);
        expect(tooFast(playedAs(zigzag))).toBe(false);
        expect(playedAs(zigzag).dur).toBeGreaterThan(400);
        expect(tooFast(pulses)).toBe(false);
        expect(playedAs(pulses).dur).toBe(400);
    });

    it('slows an effect with exactly 7 swings in a second, one more than the rule allows', () => {
        const seven: SceneEffect = {
            kind: 'rotate',
            keyframes: [
                [0, 0],
                [0.1, 20],
                [0.2, 0],
                [0.3, 20],
                [0.4, 0],
                [0.5, 20],
                [0.6, 0],
                [1, 20],
            ],
            dur: 600,
            repeat: 1,
            delay: 0,
        };

        expect(effectEvents(seven)).toHaveLength(7);
        expect(tooFast(seven)).toBe(true);
        expect(playedAs(seven).dur).toBeGreaterThan(600);
        expect(tooFast(playedAs(seven))).toBe(false);
    });

    it('slows a single cycle with many swings in a few milliseconds, which the floor never looked at', () => {
        const one: SceneEffect = { ...STROBE, dur: 1, repeat: 1 };

        expect(tooFast(one)).toBe(true);
        expect(playedAs(one).dur).toBeGreaterThan(1);
        expect(tooFast(playedAs(one))).toBe(false);
    });

    it('keeps the delay and the repeat of the effect it slows', () => {
        const { options } = effectToAnimation({ ...STROBE, delay: 700, repeat: 40 });

        expect(options).toMatchObject({ delay: 700, iterations: 40, fill: 'none', composite: 'replace' });
    });

    it('hands over a movement that does nothing when no cycle within the limit can keep the rule', () => {
        expect(tooFast(DENSE)).toBe(true);
        expect(safeCycleOf(DENSE)).toBeNull();
        expect(MAX_SAFE_CYCLE_MS).toBe(10 * SCENE_LIMITS.maxMs);

        const still = effectToAnimation(DENSE);

        expect(still.keyframes).toEqual([{ opacity: 1 }, { opacity: 1 }]);
        expect(still.options).toEqual({
            delay: 0,
            duration: 1,
            iterations: 1,
            fill: 'none',
            easing: 'linear',
            composite: 'replace',
        });
    });

    it('does the same for a rotation that cannot be slowed enough: it stays at rest', () => {
        const dense = DENSE as Extract<SceneEffect, { kind: 'fade' }>;
        const rotate: SceneEffect = {
            kind: 'rotate',
            keyframes: dense.keyframes.map(([offset, value]) => [offset, value * 90]),
            dur: 400,
            repeat: 'indefinite',
            delay: 0,
        };
        const still = effectToAnimation(rotate);

        expect(still.keyframes).toEqual([{ transform: 'rotate(0deg)' }, { transform: 'rotate(0deg)' }]);
        expect(still.options).toMatchObject({ iterations: 1, duration: 1, fill: 'none', composite: 'add' });
    });
});
