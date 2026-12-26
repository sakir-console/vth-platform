import { describe, expect, it } from 'vitest';

import { isSitePath, parseScene, readingOrder, utf8Length } from '../sceneGuard';
import { type DeliveredScene, SCENE_LIMITS } from '../types';
import { delivered, hotspot, layer, pictureUrl, robotScene, slideOf, TEETER } from './sceneFixtures';

/** A deep copy that the tests can damage, typed loosely on purpose: this is what arrives from the network. */
function raw(scene: DeliveredScene = delivered()): Record<string, any> {
    return JSON.parse(JSON.stringify(scene));
}

function parsed(input: unknown) {
    const result = parseScene(input);

    if (!result.ok) {
        throw new Error('the scene was refused');
    }

    return result.parsed;
}

/** Effects as they arrive from the network: loosely typed on purpose. */
const TEETER_KEYFRAMES = [
    [0, 0],
    [0.25, -5],
    [0.75, 5],
    [1, 0],
];
const TURN_KEYFRAMES = [
    [0, 0],
    [1, 90],
];
const rotate = (keyframes: unknown, overrides: Record<string, unknown> = {}) => ({
    kind: 'rotate',
    keyframes,
    dur: 600,
    repeat: 1,
    delay: 0,
    ...overrides,
});
const fade = () => ({
    kind: 'fade',
    keyframes: [
        [0, 1],
        [0.5, 0],
        [1, 1],
    ],
    dur: 1000,
    repeat: 1,
    delay: 0,
});

describe('parseScene', () => {
    it('reads a good scene as it is, with the URL of every picture it uses and nothing dropped', () => {
        const result = parsed(delivered());

        expect(result.scene).toEqual(robotScene());
        expect(result.dropped).toBe(0);
        expect(result.urls.get('bases1')).toBe(pictureUrl('bases1'));
        expect(result.urls.get('picl15')).toBe(pictureUrl('picl15'));
        expect(result.urls.size).toBe(5 + 3 + 2 + 1);
    });

    it('builds a fresh scene: unknown keys and prototype tricks are not carried over', () => {
        // JSON.parse makes "__proto__" an own property, as a hostile response would.
        const input = JSON.parse(
            JSON.stringify(delivered()).replace('{"v":1,', '{"v":1,"__proto__":{"polluted":true},'),
        );
        input.script = 'alert(1)';
        input.slides[0].onclick = 'alert(2)';
        input.slides[0].hotspots[0].href = 'https://example.org';
        input.slides[0].layers[0].html = '<b>x</b>';

        const result = parsed(input);

        expect(Object.keys(result.scene).sort()).toEqual(['size', 'slides', 'start', 'v']);
        expect(Object.keys(result.scene.slides[0]!).sort()).toEqual([
            'alt',
            'altAuto',
            'animations',
            'base',
            'hotspots',
            'key',
            'layers',
            'onEnter',
        ]);
        expect(Object.keys(result.scene.slides[0]!.hotspots[0]!)).not.toContain('href');
        expect(({} as Record<string, unknown>).polluted).toBeUndefined();
    });

    it('does not read inherited properties as media', () => {
        const input = raw();
        input.slides[0].layers[0].media = 'toString';
        input.slides[0].layers[1].media = '__proto__';

        const result = parsed(input);

        expect(result.scene.slides[0]!.layers.map((l) => l.key)).toEqual(['l13']);
        // the two layers, and the two effects on the first one
        expect(result.dropped).toBe(4);
    });

    describe('a scene that cannot be played', () => {
        const refusals: [string, (input: Record<string, any>) => void][] = [
            ['the wrong version', (input) => (input.v = 2)],
            ['no version', (input) => delete input.v],
            ['a size below the limit', (input) => (input.size = { w: 100, h: 720 })],
            ['a size that is not a number', (input) => (input.size = { w: '1280', h: 720 })],
            ['an infinite size', (input) => (input.size = { w: 1e999, h: 720 })],
            ['no slides', (input) => (input.slides = [])],
            ['slides that are not a list', (input) => (input.slides = { a: 1 })],
            ['more slides than the limit', (input) => (input.slides = Array.from({ length: 41 }, () => ({})))],
            ['a start slide that does not exist', (input) => (input.start = 's99')],
            ['a start key that is not a key', (input) => (input.start = 'S 1')],
            ['no media map', (input) => delete input.media],
            ['a start slide whose picture is missing', (input) => delete input.media.bases1],
            [
                'more distinct pictures than the limit',
                (input) => {
                    input.slides = Array.from({ length: 40 }, (_unused, i) => {
                        const slide = {
                            ...input.slides[1],
                            key: `x${i}`,
                            base: `big${i}`,
                            hotspots: [],
                            layers: Array.from({ length: 4 }, (_l, j) => ({ ...layer(`q${j}`), media: `m${i}-${j}` })),
                        };

                        [slide.base, ...slide.layers.map((l: { media: string }) => l.media)].forEach((id) => {
                            input.media[id] = { url: `/m/${id}` };
                        });

                        return slide;
                    });
                    input.start = 'x0';
                },
            ],
            ['a scene larger than 200 KiB', (input) => (input.slides[1].alt = 'a'.repeat(210_000))],
        ];

        it.each(refusals)('refuses %s', (_name, damage) => {
            const input = raw();
            damage(input);

            const result = parseScene(input);

            expect(result.ok).toBe(false);
        });

        it('refuses a scene that is not an object', () => {
            for (const value of [null, undefined, 42, 'scene', [], true]) {
                expect(parseScene(value)).toEqual({ ok: false, poster: null });
            }
        });

        it('offers the start slide’s picture as the poster', () => {
            const input = raw();
            input.v = 7;
            input.start = 's3';

            const result = parseScene(input);

            expect(result).toEqual({ ok: false, poster: { url: pictureUrl('bases3'), size: { w: 1280, h: 720 } } });
        });

        it('falls back to the first slide’s picture when the start slide is missing, and has no size when it is bad', () => {
            const input = raw();
            input.start = 'zz';
            input.size = null;

            expect(parseScene(input)).toEqual({ ok: false, poster: { url: pictureUrl('bases1'), size: null } });
        });

        it('has no poster when no picture can be found', () => {
            const input = raw();
            input.v = 7;
            input.media = {};

            expect(parseScene(input)).toEqual({ ok: false, poster: null });
        });

        it('never throws, whatever it is given', () => {
            const circular: Record<string, unknown> = { v: 1, size: { w: 1280, h: 720 }, start: 'a', media: {} };
            circular.slides = [circular];
            const hostile = [
                circular,
                { v: 1, slides: 'x' },
                { v: 1, size: { w: 1280, h: 720 }, start: 'a', media: [], slides: [null, 1, 'x', []] },
                { v: 1, size: { w: 1280, h: 720 }, start: 'a', media: { a: null }, slides: [{ key: 'a', base: 'a' }] },
                Object.create(null),
                new Proxy(
                    {},
                    {
                        get() {
                            throw new Error('boom');
                        },
                        has() {
                            throw new Error('boom');
                        },
                        getOwnPropertyDescriptor() {
                            throw new Error('boom');
                        },
                    },
                ),
            ];

            for (const input of hostile) {
                expect(() => parseScene(input)).not.toThrow();
                expect(parseScene(input).ok).toBe(false);
            }
        });
    });

    describe('parts outside the allow-list are left out, and the rest plays', () => {
        it('drops a layer with a bad key, a repeated key, a missing picture or a box off the slide', () => {
            const input = raw();
            const base = input.slides[2];
            base.layers = [
                { ...base.layers[0] },
                { ...base.layers[0], key: 'Bad Key' },
                { ...base.layers[0] },
                { ...base.layers[1], media: 'missing' },
                { ...base.layers[1], key: 'far', x: 2000 },
                { ...base.layers[1], key: 'tiny', w: 2 },
                { ...base.layers[1], key: 'nan', x: null },
            ];

            const result = parsed(input);

            expect(result.scene.slides[2]!.layers.map((l) => l.key)).toEqual(['l15']);
            expect(result.dropped).toBeGreaterThanOrEqual(6);
        });

        it('keeps a box that overhangs the slide by at most 64 px', () => {
            const input = raw();
            input.slides[2].layers[0] = { ...input.slides[2].layers[0], x: -64, y: -64, w: 100, h: 100 };
            input.slides[2].layers[1] = { ...input.slides[2].layers[1], x: 1000, w: 345 };

            const result = parsed(input);

            expect(result.scene.slides[2]!.layers.map((l) => l.key)).toEqual(['l15']);
        });

        it('trims labels, bounds them and turns an empty layer label into null', () => {
            const input = raw();
            input.slides[2].layers[0].label = '   ';
            input.slides[2].layers[1].label = 'z'.repeat(500);
            input.slides[2].hotspots[0].label = '  ৭৬৮  ';
            input.slides[2].alt = 'a'.repeat(900);

            const slide = parsed(input).scene.slides[2]!;

            expect(slide.layers[0]!.label).toBeNull();
            expect(slide.layers[1]!.label).toHaveLength(200);
            expect(slide.hotspots[0]!.label).toBe('৭৬৮');
            expect(slide.alt).toHaveLength(600);
        });

        it('drops a hotspot with neither a usable jump nor steps, so no dead button is drawn', () => {
            const input = raw();
            const slide = input.slides[0];
            slide.hotspots = [
                { ...slide.hotspots[0], key: 'a', jump: null, steps: [] },
                { ...slide.hotspots[0], key: 'b', jump: { to: 'nowhere' }, steps: [] },
                { ...slide.hotspots[0], key: 'c', jump: { rel: 'sideways' }, steps: [] },
                { ...slide.hotspots[0], key: 'd', jump: { href: 'https://example.org' }, steps: [] },
                { ...slide.hotspots[0], key: 'e', jump: { to: 's2', end: true }, steps: [] },
                { ...slide.hotspots[0], key: 'f', jump: { to: 's2' } },
            ];

            const result = parsed(input);

            expect(result.scene.slides[0]!.hotspots.map((h) => h.key)).toEqual(['f']);
        });

        it('keeps a hotspot whose steps are good when its jump is bad', () => {
            const input = raw();
            const wrong = input.slides[2].hotspots[0];
            wrong.jump = { to: 'nowhere' };

            const hotspot = parsed(input).scene.slides[2]!.hotspots[0]!;

            expect(hotspot.jump).toBeNull();
            expect(hotspot.steps).toHaveLength(2);
        });

        it('accepts every jump form of the format', () => {
            const input = raw();
            input.slides[4].hotspots = ['next', 'previous', 'first', 'last', 'back'].map((rel, i) =>
                hotspot(`r${i}`, rel, { jump: { rel } as never }),
            );
            input.slides[4].hotspots.push(
                hotspot('e', 'end', { jump: { end: true } }),
                hotspot('t', 'to', { jump: { to: 's1' } }),
            );

            const jumps = parsed(input).scene.slides[4]!.hotspots.map((h) => h.jump);

            expect(jumps).toEqual([
                { rel: 'next' },
                { rel: 'previous' },
                { rel: 'first' },
                { rel: 'last' },
                { rel: 'back' },
                { end: true },
                { to: 's1' },
            ]);
        });

        it('drops steps with a bad op, an unknown layer or a bad time, and refuses a hotspot with too many', () => {
            const input = raw();
            const steps = input.slides[2].hotspots[0].steps;
            input.slides[2].hotspots[0].steps = [
                ...steps,
                { at: 0, op: 'explode', layer: 'l15' },
                { at: 0, op: 'show', layer: 'ghost' },
                { at: -1, op: 'show', layer: 'l15' },
                { at: 60_001, op: 'show', layer: 'l15' },
                { at: '0', op: 'show', layer: 'l15' },
            ];

            const result = parsed(input);

            expect(result.scene.slides[2]!.hotspots[0]!.steps).toEqual(steps);

            input.slides[2].hotspots[0].steps = Array.from({ length: 17 }, () => steps[0]);
            expect(parsed(input).scene.slides[2]!.hotspots.map((h) => h.key)).toEqual(['h21', 'h18']);
        });

        it('drops a slide whose picture is missing, and the jumps that led to it', () => {
            const input = raw();
            delete input.media.bases2;

            const result = parsed(input);

            expect(result.scene.slides.map((s) => s.key)).toEqual(['s1', 's3', 's4', 's5']);
            expect(result.scene.slides[0]!.hotspots).toEqual([]);
        });

        it('drops a repeated slide key and a slide with too many layers', () => {
            const input = raw();
            input.slides.push({ ...input.slides[1] });
            input.slides[3].layers = Array.from({ length: 13 }, (_unused, i) => ({
                ...input.slides[3].layers[0],
                key: `q${i}`,
            }));

            const result = parsed(input);

            expect(result.scene.slides.map((s) => s.key)).toEqual(['s1', 's2', 's3', 's5']);
        });

        it('keeps at most the limits of hotspots and animations per slide by refusing the slide', () => {
            const input = raw();
            input.slides[1].hotspots = Array.from({ length: 25 }, (_unused, i) => ({
                ...input.slides[1].hotspots[0],
                key: `q${i}`,
            }));

            expect(parsed(input).scene.slides.map((s) => s.key)).not.toContain('s2');

            const many = raw();
            many.slides[3].animations = Array.from({ length: 25 }, () => many.slides[3].animations[0]);
            expect(parsed(many).scene.slides.map((s) => s.key)).not.toContain('s4');

            // the start slide is the one that cannot be spared
            const start = raw();
            start.slides[0].animations = Array.from({ length: 25 }, () => start.slides[0].animations[0]);
            expect(parseScene(start).ok).toBe(false);
        });

        describe('animations', () => {
            const good = () => ({
                layer: 'l9',
                effect: { kind: 'scale', by: [1.05, 1.05], dur: 500, autoRev: true, repeat: 'indefinite', delay: 0 },
            });
            const animationsAfter = (animation: unknown) => {
                const input = raw();
                input.slides[0].animations = [animation];

                return parsed(input).scene.slides[0]!.animations;
            };

            it('keeps the three kinds of effect', () => {
                const input = raw();

                expect(parsed(input).scene.slides[0]!.animations).toHaveLength(3);
                expect(parsed(input).scene.slides[0]!.animations.map((a) => a.effect.kind)).toEqual([
                    'scale',
                    'fade',
                    'rotate',
                ]);
            });

            it.each([
                ['an unknown effect', { layer: 'l9', effect: { kind: 'spin', dur: 100, delay: 0 } }],
                ['an unknown layer', { ...good(), layer: 'ghost' }],
                ['no effect', { layer: 'l9' }],
                ['a zero duration', { layer: 'l9', effect: { ...good().effect, dur: 0 } }],
                ['a negative delay', { layer: 'l9', effect: { ...good().effect, delay: -1 } }],
                ['a delay above a minute', { layer: 'l9', effect: { ...good().effect, delay: 60_001 } }],
                ['a scale below 0.1', { layer: 'l9', effect: { ...good().effect, by: [0.05, 1] } }],
                ['a scale above 4', { layer: 'l9', effect: { ...good().effect, by: [1, 4.5] } }],
                ['a scale that is not a pair', { layer: 'l9', effect: { ...good().effect, by: [1] } }],
                ['an autoRev that is not a boolean', { layer: 'l9', effect: { ...good().effect, autoRev: 'yes' } }],
                ['a repeat of 0', { layer: 'l9', effect: { ...good().effect, repeat: 0 } }],
                ['a repeat above 1000', { layer: 'l9', effect: { ...good().effect, repeat: 1001 } }],
                ['a repeat that is not whole', { layer: 'l9', effect: { ...good().effect, repeat: 1.5 } }],
                ['a repeat of "forever"', { layer: 'l9', effect: { ...good().effect, repeat: 'forever' } }],
                [
                    'a rotation above 360 degrees',
                    {
                        layer: 'l9',
                        effect: rotate([
                            [0, 0],
                            [1, 361],
                        ]),
                    },
                ],
                [
                    'a rotation below -360 degrees',
                    {
                        layer: 'l9',
                        effect: rotate([
                            [0, 0],
                            [1, -361],
                        ]),
                    },
                ],
                [
                    'the old rotation by one stroke',
                    { layer: 'l9', effect: { kind: 'rotate', byDeg: 4, dur: 200, repeat: 1, delay: 0 } },
                ],
                ['a rotation with one keyframe', { layer: 'l9', effect: rotate([[0, 0]]) }],
                [
                    'a rotation that does not start at 0',
                    {
                        layer: 'l9',
                        effect: rotate([
                            [0.1, 0],
                            [1, 5],
                        ]),
                    },
                ],
                [
                    'a rotation that does not end at 1',
                    {
                        layer: 'l9',
                        effect: rotate([
                            [0, 0],
                            [0.9, 5],
                        ]),
                    },
                ],
                [
                    'a rotation whose offsets stand still',
                    {
                        layer: 'l9',
                        effect: rotate([
                            [0, 0],
                            [0.5, 4],
                            [0.5, -4],
                            [1, 0],
                        ]),
                    },
                ],
                [
                    'a rotation with nine keyframes',
                    { layer: 'l9', effect: rotate(Array.from({ length: 9 }, (_u, i) => [i / 8, i])) },
                ],
                [
                    'a rotation that is not a list of pairs',
                    {
                        layer: 'l9',
                        effect: rotate([
                            [0, 0, 1],
                            [1, 5],
                        ]),
                    },
                ],
                [
                    'a fade that does not start at 0',
                    {
                        layer: 'l9',
                        effect: {
                            ...fade(),
                            keyframes: [
                                [0.2, 1],
                                [1, 0],
                            ],
                        },
                    },
                ],
                [
                    'a fade that does not end at 1',
                    {
                        layer: 'l9',
                        effect: {
                            ...fade(),
                            keyframes: [
                                [0, 1],
                                [0.8, 0],
                            ],
                        },
                    },
                ],
                [
                    'a fade whose offsets stand still',
                    {
                        layer: 'l9',
                        effect: {
                            ...fade(),
                            keyframes: [
                                [0, 1],
                                [0.5, 0],
                                [0.5, 1],
                                [1, 1],
                            ],
                        },
                    },
                ],
                [
                    'a repeating scale under 400 ms',
                    { layer: 'l9', effect: { ...good().effect, dur: 399, repeat: 'indefinite' } },
                ],
                [
                    'a scale repeated twice under 400 ms',
                    { layer: 'l9', effect: { ...good().effect, dur: 100, repeat: 2 } },
                ],
                [
                    'a flashing fade: 1 ms, for ever',
                    { layer: 'l9', effect: { ...fade(), dur: 1, repeat: 'indefinite' } },
                ],
                [
                    'a fade of 300 ms repeated 1000 times',
                    { layer: 'l9', effect: { ...fade(), dur: 300, repeat: 1000 } },
                ],
                [
                    'a shaking rotation: 50 ms, for ever',
                    { layer: 'l9', effect: rotate(TEETER_KEYFRAMES, { dur: 50, repeat: 'indefinite' }) },
                ],
                [
                    'a fade with one keyframe',
                    { layer: 'l9', effect: { kind: 'fade', keyframes: [[0, 1]], dur: 100, repeat: 1, delay: 0 } },
                ],
                [
                    'a fade with an opacity above 1',
                    {
                        layer: 'l9',
                        effect: {
                            kind: 'fade',
                            keyframes: [
                                [0, 1],
                                [1, 1.5],
                            ],
                            dur: 100,
                            repeat: 1,
                            delay: 0,
                        },
                    },
                ],
                [
                    'a fade whose offsets go back',
                    {
                        layer: 'l9',
                        effect: {
                            kind: 'fade',
                            keyframes: [
                                [0, 1],
                                [0.8, 0],
                                [0.4, 1],
                            ],
                            dur: 100,
                            repeat: 1,
                            delay: 0,
                        },
                    },
                ],
                [
                    'a fade with nine keyframes',
                    {
                        layer: 'l9',
                        effect: {
                            kind: 'fade',
                            keyframes: Array.from({ length: 9 }, (_u, i) => [i / 9, 1]),
                            dur: 100,
                            repeat: 1,
                            delay: 0,
                        },
                    },
                ],
                [
                    'an infinite number',
                    {
                        layer: 'l9',
                        effect: rotate([
                            [0, 0],
                            [1, Infinity],
                        ]),
                    },
                ],
            ])('drops %s', (_name, animation) => {
                expect(animationsAfter(animation)).toEqual([]);
            });

            it('keeps good effects of every kind', () => {
                expect(animationsAfter(good())).toEqual([good()]);
                expect(animationsAfter({ layer: 'l9', effect: TEETER })).toEqual([{ layer: 'l9', effect: TEETER }]);
                expect(animationsAfter({ layer: 'l9', effect: fade() })).toHaveLength(1);
            });

            it('lets a rotation repeat for ever, like the other two, once its cycle is long enough', () => {
                expect(animationsAfter({ layer: 'l9', effect: { ...TEETER, repeat: 'indefinite' } })).toHaveLength(1);
                expect(animationsAfter({ layer: 'l9', effect: { ...TEETER, repeat: 1000 } })).toHaveLength(1);
            });

            it('keeps a cycle of exactly 400 ms that repeats, and a short one that runs once', () => {
                const kept = (effect: object) => animationsAfter({ layer: 'l9', effect }).length;

                expect(kept({ ...fade(), dur: 400, repeat: 'indefinite' })).toBe(1);
                expect(kept({ ...TEETER, dur: 400, repeat: 2 })).toBe(1);
                expect(kept({ ...fade(), dur: 1, repeat: 1 })).toBe(1);
                expect(kept({ ...TEETER, dur: 100, repeat: 1 })).toBe(1);
                expect(kept({ ...good().effect, dur: 1, repeat: 1 })).toBe(1);
            });

            it('keeps a fade or a rotation of two keyframes and of eight', () => {
                expect(animationsAfter({ layer: 'l9', effect: rotate(TURN_KEYFRAMES) })).toHaveLength(1);
                expect(
                    animationsAfter({
                        layer: 'l9',
                        effect: rotate(Array.from({ length: 8 }, (_u, i) => [i / 7, i - 4])),
                    }),
                ).toHaveLength(1);
            });

            it('counts each dropped effect and keeps the good one beside it', () => {
                const input = raw();
                input.slides[0].animations = [
                    { layer: 'l9', effect: { ...fade(), dur: 10, repeat: 'indefinite' } },
                    { layer: 'l11', effect: TEETER },
                ];

                const result = parsed(input);

                expect(result.scene.slides[0]!.animations.map((a) => a.layer)).toEqual(['l11']);
                expect(result.dropped).toBe(1);
            });
        });

        describe('onEnter', () => {
            const step = (op: 'show' | 'hide', layer = 'l9') => ({ at: 0, op, layer });

            it('keeps up to 32 steps, and drops the bad ones among them', () => {
                const input = raw();
                input.slides[0].onEnter = [
                    step('hide'),
                    { at: 0, op: 'hide', layer: 'ghost' },
                    ...Array.from({ length: 30 }, () => step('show')),
                ];

                const steps = parsed(input).scene.slides[0]!.onEnter;

                expect(steps).toHaveLength(31);
                expect(steps[0]).toEqual(step('hide'));
            });

            it('takes exactly 32 steps', () => {
                const input = raw();
                input.slides[0].onEnter = Array.from({ length: 32 }, () => step('show'));

                expect(parsed(input).scene.slides[0]!.onEnter).toHaveLength(32);
            });

            it('refuses the slide with 33, as the server does, instead of cutting the list', () => {
                const input = raw();
                input.slides[1].onEnter = Array.from({ length: 33 }, () => step('show'));

                expect(SCENE_LIMITS.onEnterSteps).toBe(32);
                expect(parsed(input).scene.slides.map((s) => s.key)).not.toContain('s2');

                const start = raw();
                start.slides[0].onEnter = Array.from({ length: 400 }, () => step('show'));
                expect(parseScene(start).ok).toBe(false);
            });
        });
    });

    describe('the layer a hotspot sits on', () => {
        /** The second slide, with a hidden "Next" arrow on layer `arrow` and a hotspot over it. */
        function withArrow(overrides: Record<string, unknown>) {
            const input = raw();
            input.slides[1].layers = [{ ...layer('arrow', { hidden: true }), media: 'picl15' }];
            input.slides[1].hotspots = [{ ...hotspot('next', 'Next', { jump: { to: 's3' } }), ...overrides }];

            return input;
        }

        it('keeps a hotspot on a layer of its own slide, with the layer it names', () => {
            const slide = parsed(withArrow({ layer: 'arrow' })).scene.slides[1]!;

            expect(slide.hotspots.map((h) => [h.key, h.layer])).toEqual([['next', 'arrow']]);
        });

        it('keeps a hotspot that sits on no layer, as null', () => {
            const slide = parsed(withArrow({ layer: null })).scene.slides[1]!;

            expect(slide.hotspots.map((h) => h.layer)).toEqual([null]);
        });

        it('makes a slide malformed when a hotspot has no layer key at all: the key is part of the format', () => {
            const input = withArrow({});
            delete input.slides[1].hotspots[0].layer;

            const result = parsed(input);

            expect(result.scene.slides.map((s) => s.key)).toEqual(['s1', 's3', 's4', 's5']);
            // and the Start button that led to it has nothing to go to
            expect(result.scene.slides[0]!.hotspots).toEqual([]);
        });

        it('makes the scene unplayable when the start slide has such a hotspot', () => {
            const input = raw();
            delete input.slides[0].hotspots[0].layer;

            expect(parseScene(input).ok).toBe(false);
        });

        it.each([
            ['a layer of another slide', 'l15'],
            ['a layer that does not exist', 'ghost'],
            ['a number', 7],
            ['an empty string', ''],
            ['a bad key', 'Not A Key'],
            ['an object', { key: 'arrow' }],
        ])('makes a slide malformed when a hotspot names %s', (_name, layerName) => {
            const result = parsed(withArrow({ layer: layerName }));

            expect(result.scene.slides.map((s) => s.key)).not.toContain('s2');
        });

        it('leaves out a hotspot whose layer was itself left out, so no button floats over nothing', () => {
            const input = withArrow({ layer: 'arrow' });
            input.slides[1].layers[0].media = 'not-in-the-media-map';

            const slide = parsed(input).scene.slides[1]!;

            expect(slide.layers).toEqual([]);
            expect(slide.hotspots).toEqual([]);
        });

        it('does not count the pictures of a slide that is left out among the scene’s pictures', () => {
            const result = parsed(withArrow({ layer: 'ghost' }));

            expect(result.urls.has('bases2')).toBe(false);
            expect(result.urls.has('picl15')).toBe(true);
        });
    });

    describe('texts', () => {
        it('counts characters like the server: 200 emoji in a label are 200 characters, not 100', () => {
            const input = raw();
            input.slides[2].layers[0].label = '😀'.repeat(200);
            input.slides[2].hotspots[0].label = '😀'.repeat(250);
            input.slides[2].alt = '🎈'.repeat(700);

            const slide = parsed(input).scene.slides[2]!;

            expect(Array.from(slide.layers[0]!.label!)).toHaveLength(200);
            expect(Array.from(slide.hotspots[0]!.label)).toHaveLength(200);
            expect(Array.from(slide.alt)).toHaveLength(600);
            // never half a character
            expect(slide.hotspots[0]!.label).not.toMatch(/[\uD800-\uDBFF](?![\uDC00-\uDFFF])/);
        });

        it('counts a Bangla conjunct as the code points it has, like the server', () => {
            const input = raw();
            input.slides[2].layers[0].label = 'ক্ষ'.repeat(120); // 3 code points each: 360

            const label = parsed(input).scene.slides[2]!.layers[0]!.label!;

            expect(Array.from(label)).toHaveLength(200);
        });

        it('removes control and bidirectional characters', () => {
            const input = raw();
            input.slides[2].hotspots[0].label = '৭\u0000৬‮৮⁦‏\u0007';
            input.slides[2].alt = 'a\u0001b‪c';

            const slide = parsed(input).scene.slides[2]!;

            expect(slide.hotspots[0]!.label).toBe('৭৬৮');
            expect(slide.alt).toBe('abc');
        });

        it('keeps the zero-width joiners that Bangla and emoji need', () => {
            const input = raw();
            input.slides[2].hotspots[0].label = 'র‍যা';

            expect(parsed(input).scene.slides[2]!.hotspots[0]!.label).toBe('র‍যা');
        });

        it('reads a text of nothing visible as empty, so a button gets its fallback name and a layer stays silent', () => {
            const input = raw();
            input.slides[2].hotspots[0].label = '​‌  ⁠';
            input.slides[2].layers[0].label = '​ ‮';
            input.slides[2].alt = '   ​ ';

            const slide = parsed(input).scene.slides[2]!;

            expect(slide.hotspots[0]!.label).toBe('');
            expect(slide.layers[0]!.label).toBeNull();
            expect(slide.alt).toBe('');
        });
    });

    describe('picture URLs', () => {
        it.each([
            ['javascript:alert(1)'],
            ['data:image/png;base64,AAAA'],
            ['//evil.example/x.webp'],
            ['file:///etc/passwd'],
            ['relative/path.webp'],
            [''],
            ['https://evil.example/p.gif'],
            ['https://cdn.example.org/x.webp'],
            ['http://169.254.169.254/'],
            ['HTTPS://EVIL'],
            ['/\\evil.example/x.png'],
            ['/\t/evil.example/x.png'],
            ['/\n/evil.example/x.png'],
            ['/api/v1/../../etc/passwd'],
            ['/api/v1/./x'],
            ['/api/v1/%2e%2e/x'],
            ['/api/v1//x'],
            ['/api/v1/x?token=1'],
            ['/api/v1/x#frag'],
            ['/api/v1/x y'],
        ])('refuses %j', (url) => {
            const input = raw();
            input.media.picl15.url = url;

            const result = parsed(input);

            expect(result.scene.slides[2]!.layers.map((l) => l.key)).toEqual(['l16']);
        });

        it('takes the paths the delivery makes: the Studio, the library and the learner’s run', () => {
            const input = raw();
            input.media.picl15.url = '/api/v1/admin/media/01HZX3/file';
            input.media.picl16.url = '/api/v1/institutes/01HZ/learning/runs/01HY/media/01HX';
            input.media.picl13.url =
                '/api/v1/institutes/01HZ/content-library/class-subjects/01HY/lessons/01HX/media/01HW';

            expect(parsed(input).scene.slides[2]!.layers).toHaveLength(2);
            expect(parsed(input).urls.get('picl13')).toBe(input.media.picl13.url);
        });

        it('decides by the same rule outside a scene', () => {
            expect(isSitePath('/api/v1/admin/media/x/file')).toBe(true);
            expect(isSitePath('/media/x')).toBe(true);
            expect(isSitePath('https://example.org/x')).toBe(false);
            expect(isSitePath('//example.org/x')).toBe(false);
            expect(isSitePath('/a/../b')).toBe(false);
        });
    });
});

describe('readingOrder', () => {
    const box = (key: string, x: number, y: number, h = 60) => ({ key, x, y, w: 100, h });

    it('orders by row from the top, and by left edge within a row', () => {
        const ordered = readingOrder([box('d', 700, 400), box('b', 500, 100), box('a', 100, 104), box('c', 300, 98)]);

        expect(ordered.map((b) => b.key)).toEqual(['a', 'c', 'b', 'd']);
    });

    it('treats boxes that start within the top half of a row’s first box as one row', () => {
        const ordered = readingOrder([
            box('right', 800, 100, 80),
            box('left', 100, 130, 80),
            box('below', 50, 200, 80),
        ]);

        expect(ordered.map((b) => b.key)).toEqual(['left', 'right', 'below']);
    });

    it('does not change its input and handles nothing', () => {
        const input = [box('b', 500, 100), box('a', 100, 100)];

        expect(readingOrder(input).map((b) => b.key)).toEqual(['a', 'b']);
        expect(input.map((b) => b.key)).toEqual(['b', 'a']);
        expect(readingOrder([])).toEqual([]);
    });

    describe('with a background box (the whole-slide "next slide" button)', () => {
        const hnext = { key: 'hnext', x: 0, y: 0, w: 1280, h: 720 };
        const isBackground = (item: { key: string }) => item.key === 'hnext';
        const keys = (items: { key: string }[]) => items.map((item) => item.key);
        /** A 2 x 3 answer grid: rows at 150, 300 and 500 (the whole-slide box's half height is 360). */
        const grid = () => [
            box('A', 200, 150, 100),
            box('B', 700, 150, 100),
            box('C', 200, 300, 100),
            box('D', 700, 300, 100),
            box('E', 200, 500, 100),
            box('F', 700, 500, 100),
        ];

        it('lets a full-slide box set the row of the whole upper half when it is not told: the trap', () => {
            expect(keys(readingOrder([hnext, ...grid()]))).toEqual(['hnext', 'A', 'C', 'B', 'D', 'E', 'F']);
        });

        it('puts it first and reads the real buttons row by row, left to right', () => {
            const expected = ['hnext', 'A', 'B', 'C', 'D', 'E', 'F'];

            expect(keys(readingOrder([hnext, ...grid()], isBackground))).toEqual(expected);
            expect(keys(readingOrder([...grid().reverse(), hnext], isBackground))).toEqual(expected);
        });

        it('reads a 2 x 2 grid in the upper part of the slide in rows, not in columns', () => {
            const small = [
                box('A', 200, 200, 100),
                box('B', 700, 200, 100),
                box('C', 200, 330, 100),
                box('D', 700, 330, 100),
            ];

            expect(keys(readingOrder([hnext, ...small]))).toEqual(['hnext', 'A', 'C', 'B', 'D']);
            expect(keys(readingOrder([hnext, ...small], isBackground))).toEqual(['hnext', 'A', 'B', 'C', 'D']);
        });

        it('keeps several background boxes first, in the order given, and the rest in reading order', () => {
            const second = { ...hnext, key: 'hnext' };
            const input = [box('b', 500, 100), hnext, box('a', 100, 100), second];
            const ordered = readingOrder(input, isBackground);

            expect(keys(ordered)).toEqual(['hnext', 'hnext', 'a', 'b']);
            expect(ordered[0]).toBe(hnext);
            expect(ordered[1]).toBe(second);
        });

        it('is the plain order when nothing is background, and copes with only background boxes or none', () => {
            expect(keys(readingOrder([box('b', 500, 100), box('a', 100, 100)], isBackground))).toEqual(['a', 'b']);
            expect(keys(readingOrder([hnext], isBackground))).toEqual(['hnext']);
            expect(readingOrder([], isBackground)).toEqual([]);
        });

        it('does not change its input', () => {
            const input = [box('b', 500, 100), hnext, box('a', 100, 100)];

            readingOrder(input, isBackground);

            expect(keys(input)).toEqual(['b', 'hnext', 'a']);
        });
    });
});

describe('utf8Length', () => {
    it('counts bytes like UTF-8', () => {
        expect(utf8Length('abc')).toBe(3);
        expect(utf8Length('é')).toBe(2);
        expect(utf8Length('৭৬৮')).toBe(9);
        expect(utf8Length('😀')).toBe(4);
        expect(utf8Length('')).toBe(0);
    });
});
