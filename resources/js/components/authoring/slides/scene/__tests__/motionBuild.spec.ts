/**
 * PowerPoint timing that flashes or shakes faster than a child's screen may (owner decision O-16, D-244/D-248), run
 * through the real builder: whatever the file says, the scene the converter makes passes the "Flicker and shake" rule
 * the server enforces, the author is told when the converter had to change what PowerPoint does, and the owner's own
 * deck (Pulse, Teeter, the banner) comes out exactly as before.
 */
import { describe, expect, it } from 'vitest';

import { convertPptxToScene } from '@/components/authoring/slides/scene/convert';
import { slideMotionProblems } from '@/components/slides/scene/sceneMotion';
import type { Scene, SceneSlide } from '@/components/slides/scene/types';

import { animScale, interactiveSequence, runBuild, TEXTS, type BuildRun } from './buildHarness';
import { fakeSceneDeps, sceneEdgeFixtureBytes, sceneFixtureBytes } from './fakeScene';
import {
    appearAndDisappear,
    chainedDips,
    emph,
    fadeOf,
    HOPELESS_FADE,
    hideThenShow,
    motionDeckBytes,
    pairsAtOneInstant,
    pulse,
    sevenStrokes,
    sixAtATime,
    withSlide,
} from './motionTiming';
import { sceneInvariants } from './sceneInvariants';

const codes = (run: BuildRun) => run.notes.map((note) => note.code);
const calmNotes = (run: BuildRun) => run.notes.filter((note) => note.code === 'motion_calmed');
const asScene = (run: BuildRun): Scene => {
    const other = { ...run.slide, key: 's2', alt: 'অন্য', layers: [], hotspots: [], animations: [], onEnter: [] };

    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: run.slide.key,
        slides: [run.slide, other, { ...other, key: 's3' }],
    };
};
/** What the server would say about the built slide (the player's pure check, equal to the server's by the vectors). */
const refused = (slide: SceneSlide) => slideMotionProblems(slide).map((problem) => `${problem.code} ${problem.path}`);

describe('a Teeter of seven strokes of 57 ms (7 swings of 60 degrees in 399 ms)', () => {
    // +30, then 60 degrees to and fro, then back to rest: seven strokes of 57 ms, a cycle of 399 ms (floor: 400 ms).
    const teeter = (repeat: string) =>
        runBuild({ shapes: [{ id: '13', name: 'Robot' }], timing: withSlide(emph(sevenStrokes('13'), repeat)) });

    it('is slowed to the shortest cycle for which 7 swings span a second, and the author is told', async () => {
        const run = await teeter('repeatCount="indefinite"');
        const turn = run.slide.animations[0]!.effect;

        expect(run.slide.animations).toHaveLength(1);
        expect(turn).toMatchObject({ kind: 'rotate', repeat: 'indefinite', delay: 0 });
        expect(turn.kind === 'rotate' && turn.keyframes).toHaveLength(8);
        // 400 ms by the floor, then the rule: 6/7 of the cycle (offsets rounded to 4 decimals) must be a second.
        expect(turn.dur).toBeGreaterThan(1160);
        expect(turn.dur).toBeLessThanOrEqual(1170);
        expect(refused(run.slide)).toEqual([]);

        // One millisecond shorter is refused: nothing more than needed was changed.
        const shorter = {
            ...run.slide,
            animations: [{ ...run.slide.animations[0]!, effect: { ...turn, dur: turn.dur - 1 } }],
        };

        expect(refused(shorter)).toEqual(['shake_rate animations.0.effect']);

        expect(calmNotes(run)).toEqual([
            expect.objectContaining({
                slide: 1,
                level: 'warning',
                subject: 'Robot',
                detail: expect.stringContaining('"Robot": its turn was slowed from a cycle of 400 ms'),
            }),
        ]);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('runs proportionally fewer cycles when it repeats a fixed number of times, and just once when it does not repeat', async () => {
        const ten = await teeter('repeatCount="10000"');
        const once = await teeter('');

        expect(ten.slide.animations[0]!.effect).toMatchObject({ kind: 'rotate', repeat: 3 });
        expect(once.slide.animations[0]!.effect).toMatchObject({ kind: 'rotate', repeat: 1 });
        expect(refused(ten.slide)).toEqual([]);
        expect(refused(once.slide)).toEqual([]);
        expect(calmNotes(ten)).toHaveLength(1);
        expect(calmNotes(once)).toHaveLength(1);
    });
});

describe('a Pulse of 100 ms', () => {
    const pulsing = (attrs: string) =>
        runBuild({ shapes: [{ id: '9' }], timing: withSlide(emph(pulse('9', 100), attrs)) });

    it('is raised to the 400 ms floor (as before), and that already passes: nothing more is changed or said', async () => {
        const run = await pulsing('repeatCount="indefinite"');

        expect(run.slide.animations.map((animation) => animation.effect)).toEqual([
            {
                kind: 'fade',
                keyframes: [
                    [0, 1],
                    [0.2, 0.5],
                    [0.8, 0.5],
                    [1, 1],
                ],
                dur: 400,
                repeat: 'indefinite',
                delay: 0,
            },
            { kind: 'scale', by: [1.05, 1.05], dur: 400, autoRev: true, repeat: 'indefinite', delay: 0 },
        ]);
        expect(refused(run.slide)).toEqual([]);
        expect(calmNotes(run)).toEqual([]);
    });

    it('keeps a whole number of 400 ms cycles for a fixed repeat (10 x 100 ms is about 3 x 400 ms)', async () => {
        const run = await pulsing('repeatCount="10000"');

        expect(run.slide.animations.map((animation) => animation.effect)).toMatchObject([
            { kind: 'fade', dur: 400, repeat: 3 },
            { kind: 'scale', dur: 400, repeat: 3 },
        ]);
        expect(refused(run.slide)).toEqual([]);
        expect(calmNotes(run)).toEqual([]);
    });
});

describe('24 effects 100 ms apart that show and hide one shape', () => {
    const shapes = [
        { id: '15', name: 'Banner', rect: [300, 300, 200, 80] as [number, number, number, number], filled: true },
        {
            id: '20',
            name: 'Go',
            text: 'Go',
            rect: [600, 300, 200, 80] as [number, number, number, number],
            filled: true,
        },
    ];

    it('on a tap: the 16 steps a tap may hold are kept, six to a second, and the rest is said as before', async () => {
        const run = await runBuild({
            shapes,
            timing: interactiveSequence('20', appearAndDisappear('15', 24, 100, 'clickEffect', 'afterEffect')),
        });
        const go = run.slide.hotspots.find((hotspot) => hotspot.label === 'Go')!;

        expect(go.steps).toHaveLength(16);
        expect(go.steps.map((step) => step.at)).toEqual(sixAtATime(16, 100));
        expect(go.steps.map((step) => step.op)).toEqual(
            Array.from({ length: 16 }, (_, i) => (i % 2 === 0 ? 'show' : 'hide')),
        );
        expect(refused(run.slide)).toEqual([]);
        expect(codes(run).sort()).toEqual(['animation_unsupported', 'motion_calmed']);
        expect(calmNotes(run)).toHaveLength(1);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('on entry: all 24, six to a second, ending as PowerPoint ends (hidden)', async () => {
        const run = await runBuild({ shapes, timing: withSlide(appearAndDisappear('15', 24, 100)) });

        expect(run.slide.onEnter).toHaveLength(24);
        expect(run.slide.onEnter.map((step) => step.at)).toEqual(sixAtATime(24, 100));
        expect(run.slide.onEnter.at(-1)).toMatchObject({ op: 'hide', layer: 'l15' });
        expect(refused(run.slide)).toEqual([]);
        expect(codes(run)).toEqual(['motion_calmed']);
        expect(calmNotes(run)[0]).toMatchObject({ subject: 'Banner', level: 'warning' });
    });

    it('a banner that shows and hides 1500 ms later is not touched', async () => {
        const run = await runBuild({
            shapes,
            timing: interactiveSequence('20', appearAndDisappear('15', 2, 1500, 'clickEffect', 'afterEffect')),
        });

        expect(run.slide.hotspots.find((hotspot) => hotspot.label === 'Go')!.steps).toEqual([
            { at: 0, op: 'show', layer: 'l15' },
            { at: 1500, op: 'hide', layer: 'l15' },
        ]);
        expect(codes(run)).toEqual([]);
    });
});

describe('a hide and a show at the same instant', () => {
    const banner = [
        { id: '15', name: 'Banner', rect: [300, 300, 200, 80] as [number, number, number, number], filled: true },
    ];
    it('is one toggle (the last wins), so twenty such pairs in a second are fine and are kept as they are', async () => {
        // The same last operation twenty times over: "hide then show" at every instant.
        const same = hideThenShow('15', 20, 50);
        const run = await runBuild({ shapes: banner, timing: withSlide(same) });

        expect(run.slide.onEnter).toHaveLength(32);
        expect(refused(run.slide)).toEqual([]);
        expect(codes(run).includes('motion_calmed')).toBe(false);
    });

    it('collapses to its last operation when the layer has to be spaced: 15 instants of two steps become 15 toggles', async () => {
        const run = await runBuild({ shapes: banner, timing: withSlide(pairsAtOneInstant('15', 15, 50)) });

        expect(run.slide.onEnter).toHaveLength(15);
        expect(run.slide.onEnter.map((step) => step.op)).toEqual(
            Array.from({ length: 15 }, (_, index) => (index % 2 === 0 ? 'show' : 'hide')),
        );
        expect(run.slide.onEnter.map((step) => step.at)).toEqual(sixAtATime(15, 50));
        expect(refused(run.slide)).toEqual([]);
        expect(calmNotes(run)).toHaveLength(1);
    });
});

describe('24 single fades 100 ms apart on one shape', () => {
    // A dip: full, gone, full, over 100 ms, once; 24 of them one after the other.
    const dips = Array.from({ length: 24 }, (_, index) =>
        emph(fadeOf('9', 100, '0, 0; .5, 1; 1, 0'), '', index * 100),
    ).join('');

    it('are kept, start later, three a second, and the shape is named in one note', async () => {
        const run = await runBuild({ shapes: [{ id: '9', name: 'Star' }], timing: withSlide(chainedDips('9')) });
        const fades = run.slide.animations.map((animation) => animation.effect);

        expect(fades).toHaveLength(24);
        expect(fades.map((value) => value.dur)).toEqual(Array(24).fill(100));
        expect(fades.map((value) => value.delay)).toEqual(
            Array.from({ length: 24 }, (_, index) => Math.floor(index / 3) * 1000 + (index % 3) * 100),
        );
        expect(refused(run.slide)).toEqual([]);
        expect(calmNotes(run)).toHaveLength(1);
        expect(calmNotes(run)[0]).toMatchObject({
            subject: 'Star',
            detail: expect.stringContaining('and 20 more like it'),
        });
    });
});

describe('a fade that is too fast at any speed', () => {
    it("is left out with a note, and the shape's other effect stays", async () => {
        const run = await runBuild({
            shapes: [{ id: '9', name: 'Star' }],
            timing: withSlide(
                emph(fadeOf('9', 1000, HOPELESS_FADE)) +
                    emph(animScale('9', 105_000, 1000), 'repeatCount="indefinite"'),
            ),
        });

        expect(run.slide.animations.map((animation) => animation.effect.kind)).toEqual(['scale']);
        expect(refused(run.slide)).toEqual([]);
        expect(calmNotes(run)).toEqual([
            expect.objectContaining({ subject: 'Star', detail: expect.stringContaining('was left out') }),
        ]);
    });
});

describe('a whole deck of the awkward timings', () => {
    it('is converted to a scene that passes the rule on every slide, with a note for each slide that was changed', async () => {
        const bytes = await motionDeckBytes();
        const fake = await fakeSceneDeps(bytes);
        const { draft, notes } = await convertPptxToScene(bytes, { texts: TEXTS }, fake.deps);
        const calmedSlides = notes.filter((note) => note.code === 'motion_calmed').map((note) => note.slide);

        expect(draft.slides).toHaveLength(7);
        expect(draft.slides.flatMap((slide) => refused(slide))).toEqual([]);
        expect(sceneInvariants(draft)).toEqual([]);
        // The Pulse of 100 ms is only raised to the floor: slide 1 is told about its Teeter alone; slide 6 about its fade.
        expect([...new Set(calmedSlides)]).toEqual([1, 2, 3, 4, 5, 6]);
        expect(notes.filter((note) => note.slide === 1 && note.code === 'motion_calmed')).toHaveLength(1);
        expect(draft.slides[0]!.animations.map((animation) => animation.effect.kind)).toEqual([
            'rotate',
            'fade',
            'scale',
        ]);
        expect(draft.slides[6]!.animations).toEqual([]);
    });
});

describe("the owner's deck", () => {
    async function convert(bytes: ArrayBuffer) {
        const fake = await fakeSceneDeps(bytes);

        return convertPptxToScene(bytes, { texts: TEXTS }, fake.deps);
    }

    it('keeps its Pulse, its Teeter and its banner, and says nothing about motion', async () => {
        const { draft, notes } = await convert(sceneFixtureBytes());
        const slide = (key: string) => draft.slides.find((value) => value.key === key)!;

        expect(notes.filter((note) => note.code === 'motion_calmed')).toEqual([]);
        expect(slide('s1').animations).toEqual([
            {
                layer: 'l9',
                effect: {
                    kind: 'fade',
                    keyframes: [
                        [0, 1],
                        [0.2, 0.5],
                        [0.8, 0.5],
                        [1, 1],
                    ],
                    dur: 1000,
                    repeat: 4,
                    delay: 0,
                },
            },
            { layer: 'l9', effect: { kind: 'scale', by: [1.05, 1.05], dur: 500, autoRev: true, repeat: 4, delay: 0 } },
            {
                layer: 'l11',
                effect: {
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
                },
            },
            {
                layer: 'l11',
                effect: { kind: 'scale', by: [1.05, 1.05], dur: 500, autoRev: true, repeat: 'indefinite', delay: 0 },
            },
            {
                layer: 'l13',
                effect: {
                    kind: 'rotate',
                    keyframes: [
                        [0, 0],
                        [0.1, 2],
                        [0.2, 2],
                        [0.4, -2],
                        [0.6, 2],
                        [0.8, -2],
                        [1, 0],
                    ],
                    dur: 1000,
                    repeat: 3,
                    delay: 0,
                },
            },
        ]);
        expect(slide('s2').hotspots.find((hotspot) => hotspot.key === 'h20')!.steps).toEqual([
            { at: 0, op: 'show', layer: 'l15' },
            { at: 1500, op: 'hide', layer: 'l15' },
        ]);
        expect(slide('s6').onEnter).toEqual([{ at: 500, op: 'show', layer: 'l3' }]);
        expect(draft.slides.flatMap((value) => refused(value))).toEqual([]);
    });

    it("keeps the edge deck's Teeter of 500 ms for ever", async () => {
        const { draft, notes } = await convert(sceneEdgeFixtureBytes());
        const turning = draft.slides
            .flatMap((value) => value.animations)
            .find((value) => value.effect.kind === 'rotate')!;

        expect(turning.effect).toMatchObject({ kind: 'rotate', dur: 500, repeat: 'indefinite', delay: 0 });
        expect(notes.filter((note) => note.code === 'motion_calmed')).toEqual([]);
        expect(draft.slides.flatMap((value) => refused(value))).toEqual([]);
    });
});

describe("the converter's own invariants include the rule", () => {
    it('names a scene that flashes too fast, so no converter test can pass one through', async () => {
        const run = await runBuild({ shapes: [{ id: '9' }], timing: withSlide(emph(animScale('9'))) });
        const strobe = {
            ...run.slide,
            animations: [
                {
                    layer: 'l9',
                    effect: {
                        kind: 'fade' as const,
                        keyframes: [
                            [0, 1],
                            [0.5, 0],
                            [1, 1],
                        ] as [number, number][],
                        dur: 400,
                        repeat: 'indefinite' as const,
                        delay: 0,
                    },
                },
            ],
            onEnter: Array.from({ length: 12 }, (_, index) => ({
                at: index * 50,
                op: index % 2 === 0 ? ('show' as const) : ('hide' as const),
                layer: 'l9',
            })),
        };

        expect(sceneInvariants(asScene(run))).toEqual([]);
        expect(sceneInvariants({ ...asScene(run), slides: [strobe, ...asScene(run).slides.slice(1)] })).toEqual([
            `slide ${strobe.key}: steps_dense at onEnter (more than 3 flashes or shakes a second)`,
        ]);
    });
});
