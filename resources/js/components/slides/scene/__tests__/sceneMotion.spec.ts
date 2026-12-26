import { describe, expect, it } from 'vitest';

import {
    crowdedLayers,
    effectEvents,
    fadeSamples,
    isCrowded,
    maxEventsOf,
    playableSlide,
    rotateSamples,
    scaleSamples,
    slideMotionProblems,
    swingEvents,
    timelineOf,
    toggleTimes,
    withoutUnsafeMotion,
} from '../sceneMotion';
import type { SceneAnimation, SceneEffect, SceneSlide, SceneStep } from '../types';
import { hotspot, layer, slideOf } from './sceneFixtures';
import { motionCase, motionSlide } from './sceneMotionCases';

type Fade = Extract<SceneEffect, { kind: 'fade' }>;
type Rotate = Extract<SceneEffect, { kind: 'rotate' }>;
type Scale = Extract<SceneEffect, { kind: 'scale' }>;

const PULSE: Fade = {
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
};
const DIP: Fade = {
    kind: 'fade',
    keyframes: [
        [0, 1],
        [0.5, 0],
        [1, 1],
    ],
    dur: 100,
    repeat: 1,
    delay: 0,
};
const TURN30: Rotate = {
    kind: 'rotate',
    keyframes: [
        [0, 0],
        [0.5, 30],
        [1, 0],
    ],
    dur: 100,
    repeat: 1,
    delay: 0,
};
const GROW: Scale = { kind: 'scale', by: [2, 2], dur: 400, autoRev: true, repeat: 'indefinite', delay: 0 };

const on = (layerKey: string, effect: SceneEffect): SceneAnimation => ({ layer: layerKey, effect });
const chain = (effect: SceneEffect, count: number, every: number, layerKey = 'l1'): SceneAnimation[] =>
    Array.from({ length: count }, (_u, i) => on(layerKey, { ...effect, delay: i * every }));
const step = (at: number, op: 'show' | 'hide', layerKey = 'l1'): SceneStep => ({ at, op, layer: layerKey });
const blink = (count: number, every: number, layerKey = 'l1'): SceneStep[] =>
    Array.from({ length: count }, (_u, i) => step(i * every, i % 2 === 0 ? 'show' : 'hide', layerKey));

function slide(overrides: Partial<SceneSlide> = {}): SceneSlide {
    return slideOf('s1', { layers: [layer('l1'), layer('l2')], ...overrides });
}

describe('swingEvents', () => {
    it('counts a monotone change once, however many keyframes it has', () => {
        const samples = [
            [0, 0],
            [100, 0.1],
            [200, 0.2],
            [300, 0.5],
            [400, 1],
        ] as const;

        expect(swingEvents(samples, 0.2)).toEqual([400]);
    });

    it('counts a change that is small step by step but large as a whole', () => {
        expect(
            swingEvents(
                [
                    [0, 0],
                    [1, 0.1],
                    [2, 0.2],
                ],
                0.2,
            ),
        ).toEqual([2]);
    });

    it('does not count swings under the minimum, even many of them', () => {
        const wobble = Array.from({ length: 40 }, (_u, i): readonly [number, number] => [
            i * 10,
            i % 2 === 0 ? 0 : 0.15,
        ]);

        expect(swingEvents(wobble, 0.2)).toEqual([]);
    });

    it('counts a flat stretch once, at its first sample', () => {
        const samples = [
            [0, 1],
            [100, 0.5],
            [200, 0.5],
            [300, 0.5],
            [400, 1],
        ] as const;

        expect(swingEvents(samples, 0.2)).toEqual([100, 400]);
    });

    it('counts a jump as a swing that takes no time', () => {
        expect(
            swingEvents(
                [
                    [50, 1],
                    [50, 0],
                ],
                0.2,
            ),
        ).toEqual([50]);
    });

    it('counts both ways round: a rise and a fall are two swings', () => {
        const saw = [
            [0, 0],
            [100, 1],
            [200, 0],
            [300, 1],
        ] as const;

        expect(swingEvents(saw, 0.2)).toEqual([100, 200, 300]);
    });

    it('decides the edge of the minimum with a tolerance: 0.19 is not a swing, 0.2 (as 1 - 0.8) is', () => {
        expect(
            swingEvents(
                [
                    [0, 1],
                    [10, 0.81],
                ],
                0.2,
            ),
        ).toEqual([]);
        expect(
            swingEvents(
                [
                    [0, 1],
                    [10, 0.8],
                ],
                0.2,
            ),
        ).toEqual([10]);
        expect(
            swingEvents(
                [
                    [0, 0],
                    [10, 9.8],
                ],
                10,
            ),
        ).toEqual([]);
        expect(
            swingEvents(
                [
                    [0, 0],
                    [10, 10],
                ],
                10,
            ),
        ).toEqual([10]);
    });

    it('has no events for nothing, for one sample or for a layer that never changes', () => {
        expect(swingEvents([], 0.2)).toEqual([]);
        expect(swingEvents([[0, 1]], 0.2)).toEqual([]);
        expect(
            swingEvents(
                [
                    [0, 1],
                    [100, 1],
                ],
                0.2,
            ),
        ).toEqual([]);
    });
});

describe('isCrowded', () => {
    const spaced = (count: number, every: number, from = 0) =>
        Array.from({ length: count }, (_u, i) => from + i * every);

    it('allows 6 events in a second, even all at one instant, and refuses 7 within a second', () => {
        expect(isCrowded(spaced(6, 0), 6)).toBe(false);
        expect(isCrowded(spaced(7, 0), 6)).toBe(true);
        expect(isCrowded(spaced(7, 100), 6)).toBe(true);
    });

    it('has a half-open window: 7 events exactly a second apart are fine, 999 ms are not', () => {
        expect(isCrowded([0, 100, 200, 300, 400, 500, 1000], 6)).toBe(false);
        expect(isCrowded([0, 100, 200, 300, 400, 500, 999], 6)).toBe(true);
        expect(isCrowded([0, 100, 200, 300, 400, 500, 1000 - 1e-7], 6)).toBe(false);
        expect(isCrowded([0, 100, 200, 300, 400, 500, 1000 - 1e-5], 6)).toBe(true);
    });

    it('finds the crowd anywhere in the list, not only at its start', () => {
        expect(isCrowded([0, 5000, 9000, ...spaced(7, 10, 20000)], 6)).toBe(true);
        expect(isCrowded([0, 5000, 9000, ...spaced(6, 10, 20000)], 6)).toBe(false);
    });

    it('does not depend on the order of the list, and does not change it', () => {
        const events = [900, 100, 0, 800, 200, 700, 300];
        const copy = [...events];

        expect(isCrowded(events, 6)).toBe(true);
        expect(events).toEqual(copy);
    });

    it('takes the maximum it is given', () => {
        expect(isCrowded(spaced(4, 100), 3)).toBe(true);
        expect(isCrowded(spaced(3, 100), 3)).toBe(false);
    });
});

describe('the samples of an effect', () => {
    it('make a fade start at 1, follow the keyframes cycle by cycle and, when it ends, fall back to 1', () => {
        const samples = fadeSamples({ ...PULSE, delay: 200, dur: 1000, repeat: 2 });

        expect(samples).toEqual([
            [200, 1],
            [200, 1],
            [400, 0.5],
            [1000, 0.5],
            [1200, 1],
            [1200, 1],
            [1400, 0.5],
            [2000, 0.5],
            [2200, 1],
            [2200, 1],
        ]);
    });

    it('stop a fade that never ends at 16 cycles with no return, and do the same for 17 and for 1000 repeats', () => {
        const count = (repeat: Fade['repeat']) => fadeSamples({ ...PULSE, repeat }).length;

        expect(count('indefinite')).toBe(1 + 16 * 4);
        expect(count(1000)).toBe(1 + 16 * 4);
        expect(count(17)).toBe(1 + 16 * 4);
        expect(count(16)).toBe(1 + 16 * 4 + 1);
        expect(count(3)).toBe(1 + 3 * 4 + 1);
    });

    it('make a rotation start at rest, wrap from the last angle to the first, and stay where it ended', () => {
        const samples = rotateSamples({
            ...TURN30,
            keyframes: [
                [0, 0],
                [1, 90],
            ],
            repeat: 2,
            dur: 400,
            delay: 50,
        });

        expect(samples).toEqual([
            [50, 0],
            [50, 0],
            [450, 90],
            [450, 0],
            [850, 90],
        ]);
    });

    it('make a size change rest, peak and (with autoRev) rest again, by the larger distance from 1', () => {
        expect(scaleSamples({ ...GROW, by: [1.1, 0.5], repeat: 1 })).toEqual([
            [0, 0],
            [0, 0],
            [400, 0.5],
            [800, 0],
        ]);
        expect(scaleSamples({ ...GROW, autoRev: false, by: [1.5, 1], repeat: 2, dur: 300, delay: 10 })).toEqual([
            [10, 0],
            [10, 0],
            [310, 0.5],
            [310, 0],
            [610, 0.5],
        ]);
    });

    it('sort the effects onto two timelines with their own maximum', () => {
        expect(timelineOf(PULSE)).toBe('flash');
        expect(timelineOf(TURN30)).toBe('shake');
        expect(timelineOf(GROW)).toBe('shake');
        expect(maxEventsOf('flash')).toBe(6);
        expect(maxEventsOf('shake')).toBe(6);
    });

    it('give the events of the owner’s Pulse: two swings a second', () => {
        expect(effectEvents({ ...PULSE, repeat: 2 })).toEqual([200, 1000, 1200, 2000]);
    });
});

describe('toggleTimes', () => {
    it('reads the steps in time order, not in the order of the list', () => {
        expect([...toggleTimes([step(1500, 'hide'), step(0, 'show')])]).toEqual([['l1', [0, 1500]]]);
    });

    it('keeps equal times in the order of the list, and of one layer at one instant only the last', () => {
        expect([...toggleTimes([step(0, 'show'), step(0, 'hide'), step(0, 'show')])]).toEqual([['l1', [0]]]);
        // show then hide at one instant is a hide: the first step of a layer is a toggle whatever it does.
        expect([...toggleTimes([step(500, 'hide'), step(500, 'show'), step(900, 'hide')])]).toEqual([
            ['l1', [500, 900]],
        ]);
    });

    it('does not count a step that repeats the state, but always counts the first of a layer', () => {
        expect([...toggleTimes([step(0, 'show'), step(100, 'show'), step(200, 'hide'), step(300, 'hide')])]).toEqual([
            ['l1', [0, 200]],
        ]);
        expect([...toggleTimes([step(700, 'hide')])]).toEqual([['l1', [700]]]);
    });

    it('keeps the layers apart', () => {
        const times = toggleTimes([step(0, 'show', 'l1'), step(0, 'show', 'l2'), step(100, 'hide', 'l1')]);

        expect(times.get('l1')).toEqual([0, 100]);
        expect(times.get('l2')).toEqual([0]);
    });

    it('does not fall over a step that is not one', () => {
        const mixed = [step(0, 'show'), null, { at: 'x', op: 'show', layer: 'l1' }, { at: 5, op: 'jump', layer: 'l1' }];

        expect([...toggleTimes(mixed as never)]).toEqual([['l1', [0]]]);
    });

    it('names the layers whose toggles are crowded', () => {
        expect(crowdedLayers([...blink(7, 100, 'l1'), ...blink(3, 100, 'l2')])).toEqual(['l1']);
        expect(crowdedLayers(blink(6, 100))).toEqual([]);
    });
});

describe('slideMotionProblems', () => {
    it('finds nothing in a slide with nothing in it, and nothing in the owner’s Pulse, Teeter and banner', () => {
        expect(slideMotionProblems(slide())).toEqual([]);
        expect(slideMotionProblems(motionSlide(motionCase('owner: Pulse, 1000 ms, endless')))).toEqual([]);
        expect(slideMotionProblems(motionSlide(motionCase('owner: Teeter, 500 ms, endless')))).toEqual([]);
        expect(
            slideMotionProblems(motionSlide(motionCase('owner: the banner on a tap (show, hide 1500 ms later)'))),
        ).toEqual([]);
    });

    it('names the animation, the layer and the way the server words the path', () => {
        const problems = slideMotionProblems(slide({ animations: [on('l2', PULSE), ...chain(DIP, 4, 100, 'l1')] }));

        expect(problems).toEqual([
            { code: 'flash_rate', path: 'animations.4.effect', animation: 4, list: null, layers: ['l1'] },
        ]);
    });

    it('names the step list and the crowded layers, once per list', () => {
        const problems = slideMotionProblems(
            slide({
                onEnter: [...blink(8, 50, 'l1'), ...blink(8, 50, 'l2')],
                hotspots: [
                    hotspot('h1', 'a', { jump: { end: true } }),
                    hotspot('h2', 'b', { steps: blink(9, 20, 'l2') }),
                ],
            }),
        );

        expect(problems).toEqual([
            { code: 'steps_dense', path: 'onEnter', animation: null, list: 'onEnter', layers: ['l1', 'l2'] },
            { code: 'steps_dense', path: 'hotspots.1.steps', animation: null, list: 1, layers: ['l2'] },
        ]);
    });

    it('joins the on-enter toggles to the fades of the layer, and says so at onEnter', () => {
        const problems = slideMotionProblems(slide({ animations: [on('l1', PULSE)], onEnter: blink(6, 80) }));

        expect(problems).toEqual([
            { code: 'flash_rate', path: 'onEnter', animation: null, list: 'onEnter', layers: ['l1'] },
        ]);
    });

    it('does not report a list that is busy on its own a second time as a flash', () => {
        const problems = slideMotionProblems(slide({ animations: [on('l1', PULSE)], onEnter: blink(9, 50) }));

        expect(problems.map((p) => p.code)).toEqual(['steps_dense']);
    });

    it('keeps flashing and shaking apart, and layers apart', () => {
        const shakes = chain(TURN30, 8, 100, 'l1');
        const problems = slideMotionProblems(
            slide({ animations: [on('l1', PULSE), ...shakes, ...chain(DIP, 3, 100, 'l2')] }),
        );

        expect(problems.map((p) => [p.code, p.path])).toEqual([['shake_rate', 'animations.4.effect']]);
    });

    it('does not look at an effect with a repeating cycle under the floor, or at a layer the slide does not have', () => {
        // A strobe whose cycle is 1 ms under the floor is the floor's to refuse (cycle_short), not a second time a flash.
        const strobe: Fade = {
            ...PULSE,
            dur: 399,
            keyframes: [
                [0, 0],
                [0.14, 1],
                [0.28, 0],
                [0.42, 1],
                [0.57, 0],
                [0.71, 1],
                [0.85, 0],
                [1, 1],
            ],
        };

        expect(
            slideMotionProblems(slide({ animations: [on('l1', { ...strobe, dur: 400 })] })).map((p) => p.code),
        ).toEqual(['flash_rate']);
        expect(slideMotionProblems(slide({ animations: [on('l1', strobe)] }))).toEqual([]);
        expect(
            slideMotionProblems(slide({ animations: [on('l1', { ...strobe, repeat: 1 })] })).map((p) => p.code),
        ).toEqual(['flash_rate']);
        expect(slideMotionProblems(slide({ animations: chain(DIP, 20, 50, 'ghost') }))).toEqual([]);
    });

    it('reports a problem per timeline in the order of the layers', () => {
        const strobe: Fade = {
            ...PULSE,
            dur: 400,
            keyframes: [
                [0, 0],
                [0.14, 1],
                [0.28, 0],
                [0.42, 1],
                [0.57, 0],
                [0.71, 1],
                [0.85, 0],
                [1, 1],
            ],
        };
        const problems = slideMotionProblems(
            slide({ layers: [layer('l2'), layer('l1')], animations: [on('l1', strobe), on('l2', strobe)] }),
        );

        expect(problems.map((p) => p.animation)).toEqual([1, 0]);
    });

    it('does not fall over a slide made of anything', () => {
        const hostile = {
            layers: [null, { key: 7 }, layer('l1')],
            hotspots: [null, { steps: 'no' }, hotspot('h', 'x')],
            animations: [
                null,
                { layer: 'l1' },
                { layer: 'l1', effect: null },
                { layer: 'l1', effect: { kind: 'spin', dur: 1, delay: 0, repeat: 1 } },
                { layer: 'l1', effect: { kind: 'fade', keyframes: 'x', dur: 1, delay: 0, repeat: 1 } },
                {
                    layer: 'l1',
                    effect: {
                        kind: 'fade',
                        keyframes: [
                            [0, 'a'],
                            [1, 1],
                        ],
                        dur: 1,
                        delay: 0,
                        repeat: 1,
                    },
                },
                { layer: 'l1', effect: { kind: 'scale', by: [1], autoRev: true, dur: 1, delay: 0, repeat: 1 } },
                { layer: 'l1', effect: { kind: 'scale', by: [2, 2], autoRev: 1, dur: 1, delay: 0, repeat: 1 } },
                {
                    layer: 'l1',
                    effect: {
                        kind: 'rotate',
                        keyframes: [
                            [0, 0],
                            [1, 1],
                        ],
                        dur: NaN,
                        delay: 0,
                        repeat: 1,
                    },
                },
                {
                    layer: 'l1',
                    effect: {
                        kind: 'rotate',
                        keyframes: [
                            [0, 0],
                            [1, 1],
                        ],
                        dur: 1,
                        delay: 0,
                        repeat: 1.5,
                    },
                },
                { layer: 'l1', effect: { kind: 'rotate', keyframes: [], dur: 1, delay: 0, repeat: 1 } },
            ],
            onEnter: [null, 5, { at: 1, op: 'show', layer: 'l1' }],
        };

        expect(slideMotionProblems(hostile as never)).toEqual([]);
        expect(slideMotionProblems({} as never)).toEqual([]);
    });
});

describe('withoutUnsafeMotion', () => {
    it('answers a slide that passes with the very same object, and nothing dropped', () => {
        const fine = slide({ animations: [on('l1', PULSE)], onEnter: [step(0, 'hide')] });
        const result = withoutUnsafeMotion(fine);

        expect(result.slide).toBe(fine);
        expect(result.dropped).toBe(0);
    });

    it('does not change what it is given', () => {
        const hostile = slide({
            animations: chain(DIP, 10, 100),
            onEnter: blink(10, 50),
            hotspots: [hotspot('h', 'x', { jump: { end: true }, steps: blink(10, 50) })],
        });
        const before = JSON.stringify(hostile);

        withoutUnsafeMotion(hostile);

        expect(JSON.stringify(hostile)).toBe(before);
    });

    it('takes the animations away one by one until the layer is calm, first ones first', () => {
        // Each dip is 2 swings: three of them fit a second. The 4th to the 10th would make a 7th swing within a second
        // of the first; the dip that starts a whole second after the first one is let in again, as the server judges.
        const { slide: calm, dropped } = withoutUnsafeMotion(slide({ animations: chain(DIP, 24, 100) }));

        expect(calm.animations.map((a) => a.effect.delay)).toEqual([0, 100, 200, 1000, 1100, 1200, 2000, 2100, 2200]);
        expect(dropped).toBe(15);
        expect(slideMotionProblems(calm)).toEqual([]);
    });

    it('takes the on-enter steps of the layer the check names, and only that layer’s', () => {
        const { slide: calm } = withoutUnsafeMotion(
            slide({
                animations: [on('l1', PULSE)],
                onEnter: [...blink(6, 80, 'l1'), step(0, 'show', 'l2')],
            }),
        );

        expect(calm.animations).toHaveLength(1);
        expect(calm.onEnter).toEqual([step(0, 'show', 'l2')]);
    });

    it('takes the steps of the crowded layers of a busy list, keeps the button’s jump and its other steps', () => {
        const { slide: calm, dropped } = withoutUnsafeMotion(
            slide({
                hotspots: [
                    hotspot('h', 'x', { jump: { to: 's2' }, steps: [...blink(9, 40, 'l1'), step(0, 'show', 'l2')] }),
                ],
            }),
        );

        expect(calm.hotspots).toHaveLength(1);
        expect(calm.hotspots[0]).toMatchObject({ key: 'h', jump: { to: 's2' }, steps: [step(0, 'show', 'l2')] });
        expect(dropped).toBe(9);
    });

    it('leaves out a button that has no jump and no step any more, and counts it', () => {
        const { slide: calm, dropped } = withoutUnsafeMotion(
            slide({
                hotspots: [hotspot('h', 'x', { steps: blink(9, 40) }), hotspot('g', 'y', { jump: { end: true } })],
            }),
        );

        expect(calm.hotspots.map((h) => h.key)).toEqual(['g']);
        expect(dropped).toBe(10);
    });

    it('takes one slide’s several problems in one go and then looks again', () => {
        const { slide: calm } = withoutUnsafeMotion(
            slide({
                animations: [...chain(DIP, 5, 100, 'l1'), ...chain(TURN30, 5, 100, 'l1'), ...chain(DIP, 5, 100, 'l2')],
                onEnter: blink(10, 40, 'l1'),
            }),
        );

        expect(calm.animations.filter((a) => a.layer === 'l1' && a.effect.kind === 'fade')).toHaveLength(3);
        expect(calm.animations.filter((a) => a.layer === 'l1' && a.effect.kind === 'rotate')).toHaveLength(3);
        expect(calm.animations.filter((a) => a.layer === 'l2')).toHaveLength(3);
        expect(calm.onEnter).toEqual([]);
        expect(slideMotionProblems(calm)).toEqual([]);
    });

    it('ends, is calm, and only takes parts away, whatever it is given (3000 random slides)', () => {
        let seed = 7;
        const random = () => {
            seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;

            return seed / 4294967296;
        };
        const pick = <T>(list: readonly T[]): T => list[Math.floor(random() * list.length)]!;
        const keyframes = (values: readonly number[]): [number, number][] => {
            const offsets = new Set([0, 1]);

            while (offsets.size < 2 + Math.floor(random() * 7)) {
                offsets.add(pick([0.1, 0.2, 0.25, 0.4, 0.5, 0.6, 0.75, 0.9, 1 / 7, 3 / 7]));
            }

            return [...offsets].sort((a, b) => a - b).map((offset) => [offset, pick(values)]);
        };
        const effect = (): SceneEffect => {
            const common = {
                dur: pick([1, 50, 100, 400, 600, 1000]),
                delay: pick([0, 100, 250, 1000]),
                repeat: pick([1, 1, 2, 4, 'indefinite'] as const),
            };
            const kind = pick(['fade', 'rotate', 'scale'] as const);

            if (kind === 'fade') {
                return { kind, keyframes: keyframes([0, 0.5, 1]), ...common };
            }

            if (kind === 'rotate') {
                return { kind, keyframes: keyframes([0, -30, 30, 90]), ...common };
            }

            return { kind, by: [pick([1, 1.5, 2]), pick([1, 1.5, 2])], autoRev: random() < 0.5, ...common };
        };
        const steps = (): SceneStep[] =>
            Array.from({ length: Math.floor(random() * 20) }, () =>
                step(pick([0, 40, 80, 150, 400, 900]), pick(['show', 'hide'] as const), pick(['l1', 'l2'])),
            );

        for (let i = 0; i < 3000; i++) {
            const input = slide({
                animations: Array.from({ length: Math.floor(random() * 10) }, () => on(pick(['l1', 'l2']), effect())),
                onEnter: steps(),
                hotspots: Array.from({ length: Math.floor(random() * 3) }, (_u, h) =>
                    hotspot(`h${h}`, 'x', { jump: random() < 0.5 ? { end: true } : null, steps: steps() }),
                ),
            });
            const hadProblems = slideMotionProblems(input).length > 0;
            const { slide: calm, dropped } = withoutUnsafeMotion(input);
            const count = (s: SceneSlide) =>
                s.animations.length + s.onEnter.length + s.hotspots.reduce((n, h) => n + 1 + h.steps.length, 0);

            expect(slideMotionProblems(calm)).toEqual([]);
            expect(hadProblems || calm === input).toBe(true);
            expect(dropped).toBe(count(input) - count(calm));
            expect(calm.animations.every((a) => input.animations.includes(a))).toBe(true);
            expect(calm.onEnter.every((s) => input.onEnter.includes(s))).toBe(true);
            calm.hotspots.forEach((h) => {
                const came = input.hotspots.find((candidate) => candidate.key === h.key)!;

                expect(h.jump).toEqual(came.jump);
                expect(h.steps.every((s) => came.steps.includes(s))).toBe(true);
                expect(h.jump !== null || h.steps.length > 0 || (came.jump === null && came.steps.length === 0)).toBe(
                    true,
                );
            });
        }
    });
});

describe('playableSlide', () => {
    it('is the very slide when it passes, and the same calmed slide every time when it does not', () => {
        const fine = slide({ animations: [on('l1', PULSE)] });
        const hostile = slide({ animations: chain(DIP, 10, 100) });

        expect(playableSlide(fine)).toBe(fine);

        const calm = playableSlide(hostile);

        expect(calm).not.toBe(hostile);
        expect(calm.animations).toHaveLength(3);
        expect(playableSlide(hostile)).toBe(calm);
        expect(hostile.animations).toHaveLength(10);
    });

    it('lets what is not a slide through', () => {
        expect(playableSlide(null as never)).toBeNull();
        expect(playableSlide(undefined as never)).toBeUndefined();
    });
});
