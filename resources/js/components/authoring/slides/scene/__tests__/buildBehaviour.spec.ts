/**
 * The builder's behaviour after the review of the interactive-slides feature (O-16): a way forward on every slide,
 * a hotspot that knows its layer, shapes kept above what animates, shapes that are not drawn, Teeter as one cycle,
 * the floors and ceilings of effects, links worded by what they are, and plain words in every text.
 */
import { describe, expect, it } from 'vitest';

import { NEXT_HOTSPOT_KEY } from '@/components/authoring/slides/scene/build';
import { SCENE_LIMITS, type Scene } from '@/components/slides/scene/types';

import {
    animFade,
    animRot,
    animScale,
    clickToReveal,
    effect,
    interactiveSequence,
    mainSequence,
    runBuild,
    setVisibility,
    target,
    TEXTS,
    TEXTS_EN,
    type BuildRun,
    type ShapeSpec,
} from './buildHarness';
import { sceneInvariants } from './sceneInvariants';

const LINK: [string, string] = ['ppaction://hlinksldjump', 'rId4'];
const emph = (inner: string, attrs = '') =>
    effect(`presetID="26" presetClass="emph" nodeType="withEffect" ${attrs}`, inner);
const withSlide = (effects: string) => mainSequence([{ auto: true, effects }]);
const codes = (run: BuildRun) => run.notes.map((note) => note.code);
const details = (run: BuildRun, code: string) =>
    run.notes.filter((note) => note.code === code).map((note) => note.detail);
const buttons = (run: BuildRun) => run.slide.hotspots.filter((hotspot) => hotspot.key !== NEXT_HOTSPOT_KEY);

/** The built slide in a three-slide scene, for the converter's own invariants. */
function asScene(run: BuildRun): Scene {
    const other = { ...run.slide, key: 's2', alt: 'অন্য', layers: [], hotspots: [], animations: [], onEnter: [] };

    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: run.slide.key,
        slides: [run.slide, other, { ...other, key: 's3' }],
    };
}

const ids = (count: number, from = 1) => Array.from({ length: count }, (_, index) => String(from + index));

describe('a slide with no way forward (decision 7a)', () => {
    it('gets a full-slide "next slide" hotspot, first, that jumps to the next slide', async () => {
        const run = await runBuild({ shapes: [{ id: '2', text: 'শুধু লেখা' }] });

        expect(run.slide.hotspots).toEqual([
            {
                key: NEXT_HOTSPOT_KEY,
                x: 0,
                y: 0,
                w: 1280,
                h: 720,
                label: 'পরের স্লাইড',
                jump: { to: 's2' },
                steps: [],
                layer: null,
            },
        ]);
        expect(run.notes).toEqual([]);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('leaves the scene from the last slide', async () => {
        const run = await runBuild({ shapes: [{ id: '2', text: 'শেষ' }], nextJump: { end: true } });

        expect(run.slide.hotspots[0]).toMatchObject({ key: NEXT_HOTSPOT_KEY, jump: { end: true } });
    });

    it('draws it under every real button, which are the ones that only reveal something', async () => {
        const run = await runBuild({
            shapes: [
                { id: '15', text: 'আবার', filled: true },
                { id: '20', text: '৭৬৮', filled: true, rect: [529, 320, 160, 55] },
            ],
            timing: clickToReveal('20', '15'),
        });

        expect(run.slide.hotspots.map((hotspot) => hotspot.key)).toEqual([NEXT_HOTSPOT_KEY, 'h20']);
    });

    it('is not added when a button leads on, also when that button is inert until a layer appears', async () => {
        const plain = await runBuild({ shapes: [{ id: '4', text: 'ক', filled: true, shapeLink: LINK }] });
        // A "Next" arrow that PowerPoint shows only after the right answer is clicked.
        const revealed = await runBuild({
            shapes: [
                { id: '20', text: '৭৭৮', filled: true, rect: [529, 320, 160, 55] },
                { id: '30', text: 'Next', filled: true, rect: [900, 500, 200, 80], shapeLink: LINK },
            ],
            timing: interactiveSequence(
                '20',
                effect('presetID="1" presetClass="entr" nodeType="clickEffect"', setVisibility('30', 'visible')),
            ),
        });

        expect(plain.slide.hotspots.map((hotspot) => hotspot.key)).toEqual(['h4']);
        expect(revealed.slide.hotspots.map((hotspot) => hotspot.key)).toEqual(['h20', 'h30']);
        expect(revealed.slide.hotspots[1]).toMatchObject({ jump: { to: 's2' }, layer: 'l30' });
        expect(revealed.slide.layers).toMatchObject([{ key: 'l30', hidden: true }]);
    });

    it('is not added when the slide says a click does not move on (advClick="0"), and the author is told', async () => {
        const run = await runBuild({
            shapes: [{ id: '2', text: 'শুধু লেখা' }],
            transition: '<p:transition advClick="0"><p:fade/></p:transition>',
        });

        expect(run.slide.hotspots).toEqual([]);
        expect(run.notes.find((note) => note.code === 'slide_no_way_forward')).toMatchObject({
            slide: 1,
            level: 'warning',
        });
    });

    it('is skipped, with a note, when the slide already has the most hotspots', async () => {
        const trigger = (spid: string) =>
            `<p:seq><p:cTn id="2" nodeType="interactiveSeq" fill="hold"><p:stCondLst><p:cond evt="onClick" delay="0">${target(spid)}</p:cond></p:stCondLst><p:childTnLst>` +
            `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effect('presetID="1" presetClass="entr" nodeType="clickEffect"', setVisibility('100', 'visible'))}</p:childTnLst></p:cTn></p:par>` +
            '</p:childTnLst></p:cTn></p:seq>';
        const run = await runBuild({
            shapes: [
                { id: '100' },
                ...ids(SCENE_LIMITS.hotspotsPerSlide, 1).map((id, index): ShapeSpec => ({
                    id,
                    text: `ক${id}`,
                    filled: true,
                    rect: [(index % 12) * 100, 200 + Math.floor(index / 12) * 100, 90, 80],
                })),
            ],
            timing: `<p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>${ids(SCENE_LIMITS.hotspotsPerSlide).map(trigger).join('')}</p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>`,
        });

        expect(run.slide.hotspots).toHaveLength(SCENE_LIMITS.hotspotsPerSlide);
        expect(run.slide.hotspots.some((hotspot) => hotspot.key === NEXT_HOTSPOT_KEY)).toBe(false);
        expect(details(run, 'slide_no_way_forward')).toEqual([expect.stringContaining('most clickable areas')]);
    });
});

describe('a button knows the layer it sits on', () => {
    it('is inert until the layer of a shape that starts hidden is shown', async () => {
        const run = await runBuild({
            shapes: [{ id: '3', text: 'Next', filled: true, shapeLink: LINK }],
            timing: withSlide(
                effect('presetID="1" presetClass="entr" nodeType="withEffect"', setVisibility('3', 'visible'), 500),
            ),
        });

        expect(run.slide.layers).toMatchObject([{ key: 'l3', hidden: true }]);
        expect(run.slide.hotspots).toMatchObject([{ key: 'h3', layer: 'l3', jump: { to: 's2' } }]);
    });

    it('names the layer also when the shape is visible at first (it can be hidden again), and none for the slide itself', async () => {
        const run = await runBuild({
            shapes: [
                { id: '9', text: 'ক', filled: true, shapeLink: LINK },
                { id: '10', text: 'খ', filled: true, rect: [500, 100, 100, 80], shapeLink: LINK },
            ],
            timing: withSlide(emph(animScale('9'))),
        });
        const byKey = Object.fromEntries(run.slide.hotspots.map((hotspot) => [hotspot.key, hotspot]));

        expect(byKey.h9!.layer).toBe('l9');
        expect(byKey.h10!.layer).toBeNull();
    });
});

describe('a shape drawn above an animated one stays above it', () => {
    const background: ShapeSpec = { id: '1', rect: [0, 0, 1280, 720], filled: true };
    const picture: ShapeSpec = { id: '9', rect: [100, 100, 300, 300], filled: true };

    it('becomes a layer too, always visible and without a label, while a shape it does not touch stays in the base', async () => {
        const run = await runBuild({
            shapes: [
                background,
                picture,
                { id: '12', text: 'ক', rect: [150, 150, 100, 40] },
                { id: '13', text: 'খ', rect: [800, 100, 100, 40] },
                { id: '14', rect: [120, 120, 100, 100] },
            ],
            timing: withSlide(emph(animScale('9'))),
        });

        expect(run.slide.layers.map((layer) => [layer.key, layer.hidden, layer.label])).toEqual([
            ['l9', false, null],
            ['l12', false, null],
        ]);
        // The base lacks both; the background (below), the far caption and the empty frame stay in it.
        expect(run.baseCalls).toEqual([[1, 2]]);
        expect(run.slide.animations.map((animation) => animation.layer)).toEqual(['l9']);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('follows the chain: a shape over a shape that had to become a layer is one too', async () => {
        const run = await runBuild({
            shapes: [
                { id: '9', rect: [100, 100, 200, 200], filled: true },
                { id: '12', rect: [250, 250, 100, 100], filled: true },
                { id: '13', rect: [340, 340, 100, 100], filled: true },
                { id: '14', rect: [600, 600, 50, 50], filled: true },
            ],
            timing: withSlide(emph(animScale('9'))),
        });

        expect(run.slide.layers.map((layer) => layer.key)).toEqual(['l9', 'l12', 'l13']);
        expect(run.baseCalls).toEqual([[0, 1, 2]]);
    });

    it('leaves a shape drawn below the animated one where it is', async () => {
        const run = await runBuild({
            shapes: [
                { id: '12', rect: [150, 150, 100, 100], filled: true },
                { id: '9', rect: [100, 100, 200, 200], filled: true },
            ],
            timing: withSlide(emph(animScale('9'))),
        });

        expect(run.slide.layers.map((layer) => layer.key)).toEqual(['l9']);
    });

    it('does the same for a layer that starts hidden', async () => {
        const run = await runBuild({
            shapes: [
                { id: '9', text: 'আবার', rect: [100, 400, 300, 60], filled: true },
                { id: '12', text: 'ক', rect: [120, 410, 100, 40], filled: true },
                { id: '20', text: '৭৬৮', rect: [600, 100, 160, 55], filled: true },
            ],
            timing: clickToReveal('20', '9'),
        });

        expect(run.slide.layers.map((layer) => [layer.key, layer.hidden])).toEqual([
            ['l9', true],
            ['l12', false],
        ]);
    });

    it('tells the author when the 12 layers are used up and a shape cannot be kept above', async () => {
        const run = await runBuild({
            shapes: [
                ...ids(12).map((id, index): ShapeSpec => ({ id, rect: [index * 100, 0, 90, 90], filled: true })),
                { id: '99', name: 'Caption', rect: [10, 10, 50, 30], filled: true },
            ],
            timing: withSlide(
                ids(12)
                    .map((id) => emph(animScale(id)))
                    .join(''),
            ),
        });

        expect(run.slide.layers).toHaveLength(SCENE_LIMITS.layersPerSlide);
        expect(run.notes.filter((note) => note.code === 'layer_order')).toMatchObject([
            { level: 'warning', slide: 1, subject: 'Caption' },
        ]);
    });
});

describe('text that does not fit its shape (converter-correctness-9)', () => {
    const overflow = (run: BuildRun) => run.notes.filter((note) => note.code === 'text_overflow');

    it('is reported for any shape, not only a tappable button: text sticking out of a plain text box, a word split over lines', async () => {
        const run = await runBuild({
            shapes: [
                {
                    id: '2',
                    name: 'Question',
                    text: 'অনেক লম্বা প্রশ্ন',
                    rect: [100, 100, 100, 50],
                    textRect: [60, 100, 300, 30],
                },
                {
                    id: '3',
                    name: 'Answer',
                    text: '৩৫৭',
                    rect: [100, 300, 60, 60],
                    textRect: [105, 305, 50, 100],
                    lines: 2,
                },
                { id: '4', name: 'Fits', text: 'ঠিক আছে', rect: [100, 500, 300, 60], textRect: [105, 505, 100, 30] },
                {
                    id: '5',
                    name: 'Two lines',
                    text: 'দুই লাইনের লেখা',
                    rect: [600, 500, 300, 80],
                    textRect: [605, 505, 280, 60],
                    lines: 2,
                },
            ],
        });

        expect(
            overflow(run).map((note) => [
                note.subject,
                note.level,
                note.detail.includes('split') ? 'split' : 'outside',
            ]),
        ).toEqual([
            ['Question', 'info', 'outside'],
            ['Answer', 'info', 'split'],
        ]);
    });
});

describe('shapes that are not drawn', () => {
    it('leaves out a shape hidden in the Selection Pane: not in the picture, no button, no words in the description', async () => {
        const run = await runBuild({
            shapes: [
                { id: '2', text: 'প্রশ্ন' },
                { id: '30', name: 'Secret', text: 'গোপন উত্তর', filled: true, hidden: true, shapeLink: LINK },
            ],
        });

        expect(run.baseCalls).toEqual([[1]]);
        // The hidden button does not count as a way forward, and it is not a button.
        expect(run.slide.hotspots.map((hotspot) => hotspot.key)).toEqual([NEXT_HOTSPOT_KEY]);
        expect(run.slide.alt).toBe('প্রশ্ন');
        expect(run.notes).toEqual([]);
    });

    it('says nothing about the links of a hidden shape either', async () => {
        const run = await runBuild({
            shapes: [
                { id: '2', text: 'ক' },
                { id: '30', hidden: true, filled: true, shapeLink: LINK },
            ],
            resolve: () => ({ kind: 'program' }),
        });

        expect(run.notes).toEqual([]);
    });

    it('makes no layer or step of a hidden shape that has animations', async () => {
        const run = await runBuild({
            shapes: [
                { id: '9', hidden: true, filled: true },
                { id: '2', text: 'ক' },
            ],
            timing: withSlide(emph(animScale('9'))),
        });

        expect(run.slide.layers).toEqual([]);
        expect(run.slide.animations).toEqual([]);
        expect(run.baseCalls).toEqual([[0]]);
        expect(run.notes).toEqual([]);
    });

    it("leaves out a shape the renderer could only draw as its error box, and says so (never baked into a child's picture)", async () => {
        const unreadable = await runBuild({
            shapes: [
                { id: '2', text: 'ক' },
                { id: '5', name: 'Picture 4', picture: true, placeholder: true, shapeLink: LINK },
            ],
        });
        const failed = await runBuild({ shapes: [{ id: '7', name: 'Chart 6', failed: true }] });

        expect(unreadable.baseCalls).toEqual([[1]]);
        expect(unreadable.slide.hotspots.map((hotspot) => hotspot.key)).toEqual([NEXT_HOTSPOT_KEY]);
        expect(unreadable.notes.filter((note) => note.code === 'shape_placeholder')).toMatchObject([
            { level: 'warning', slide: 1, subject: 'Picture 4' },
        ]);
        expect(failed.baseCalls).toEqual([[0]]);
        expect(codes(failed)).toContain('shape_placeholder');
    });
});

describe('Teeter and other turns are one cycle (security-player-2)', () => {
    const turns = (strokes: readonly (readonly [number, number, number])[], attrs = '') =>
        runBuild({
            shapes: [{ id: '13' }],
            timing: withSlide(emph(strokes.map(([by, dur, delay]) => animRot('13', by, dur, delay)).join(''), attrs)),
        });
    const only = (run: BuildRun) => run.slide.animations.map((animation) => animation.effect);

    it("takes the cycle length from the strokes, so the owner's 500 ms Teeter keeps its 500 ms", async () => {
        const run = await turns(
            [
                [120_000, 50, 0],
                [-240_000, 100, 100],
                [240_000, 100, 200],
                [-240_000, 100, 300],
                [120_000, 100, 400],
            ],
            'repeatCount="indefinite"',
        );

        expect(only(run)).toEqual([
            {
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
                dur: 500,
                repeat: 'indefinite',
                delay: 0,
            },
        ]);
    });

    it('slows a repeating cycle that is faster than 400 ms, to 400 ms, with fewer cycles', async () => {
        const quick = [
            [120_000, 50, 0],
            [-120_000, 50, 100],
        ] as const;

        expect(only(await turns(quick, 'repeatCount="indefinite"'))[0]).toMatchObject({
            dur: 400,
            repeat: 'indefinite',
        });
        // 10 cycles of 150 ms are 1.5 s: 4 cycles of 400 ms.
        expect(only(await turns(quick, 'repeatCount="10000"'))[0]).toMatchObject({ dur: 400, repeat: 4 });
        // Once, it is not a repeating cycle: left as it is.
        expect(only(await turns(quick))[0]).toMatchObject({ dur: 150, repeat: 1 });
    });

    it('lets a single turn stay turned, and a full turn repeat without a jump', async () => {
        const quarter = await turns([[5_400_000, 1000, 0]]);
        const full = await turns([[21_600_000, 2000, 0]], 'repeatCount="indefinite"');

        expect(only(quarter)).toEqual([
            {
                kind: 'rotate',
                keyframes: [
                    [0, 0],
                    [1, 90],
                ],
                dur: 1000,
                repeat: 1,
                delay: 0,
            },
        ]);
        expect(only(full)[0]).toMatchObject({
            keyframes: [
                [0, 0],
                [1, 360],
            ],
            repeat: 'indefinite',
        });
    });

    it('refuses a repeat of turns that end elsewhere than they began, and leaves the shape alone', async () => {
        const run = await turns([[5_400_000, 1000, 0]], 'repeatCount="3000"');

        expect(run.slide.animations).toEqual([]);
        expect(run.slide.layers).toEqual([]);
        expect(details(run, 'animation_unsupported')).toEqual([expect.stringContaining('cannot repeat')]);
    });

    it('refuses a turn beyond -360 to 360 degrees, a start beyond 60 s, a stroke with no time, and too many steps', async () => {
        expect(details(await turns([[25_200_000, 1000, 0]]), 'animation_unsupported')).toEqual([
            expect.stringContaining('outside -360 to 360 degrees'),
        ]);
        expect(details(await turns([[60_000, 1000, 59_500]]), 'animation_unsupported')).toEqual([
            expect.stringContaining('longer than 60 seconds'),
        ]);
        // One stroke that is no good spoils the whole turn: half a wobble would be worse than none.
        const spoiled = await turns([
            [120_000, 100, 0],
            [-120_000, 0, 200],
        ]);

        expect(spoiled.slide.animations).toEqual([]);
        expect(details(spoiled, 'animation_unsupported')).toEqual([expect.stringContaining('duration is outside')]);

        // Five strokes with a pause between each need 11 points; a scene holds 8.
        const gaps = await turns(
            [
                [60_000, 100, 0],
                [-60_000, 100, 300],
                [60_000, 100, 600],
                [-60_000, 100, 900],
                [60_000, 100, 1200],
                [-60_000, 100, 1500],
            ],
            'repeatCount="indefinite"',
        );

        expect(gaps.slide.animations).toEqual([]);
        expect(details(gaps, 'animation_unsupported')).toEqual([expect.stringContaining('more than 8 steps')]);
    });

    it('adds up strokes that overlap, and drops the points that lie on a line', async () => {
        const run = await turns([
            [600_000, 400, 0],
            [-600_000, 400, 0],
        ]);

        expect(only(run)).toEqual([
            {
                kind: 'rotate',
                keyframes: [
                    [0, 0],
                    [1, 0],
                ],
                dur: 400,
                repeat: 1,
                delay: 0,
            },
        ]);
    });
});

describe('effects that repeat have a floor, a ceiling and a shape (security-player-1, security-input-6)', () => {
    it('slows a Pulse that is faster than 400 ms, keeping a whole number of cycles, and "for ever" for ever', async () => {
        const run = (dur: number, repeat: string) =>
            runBuild({
                shapes: [{ id: '9' }],
                timing: withSlide(emph(animScale('9', 105_000, dur), `repeatCount="${repeat}"`)),
            });
        const effectOf = async (dur: number, repeat: string) => (await run(dur, repeat)).slide.animations[0]!.effect;

        expect(await effectOf(100, 'indefinite')).toMatchObject({ dur: 400, repeat: 'indefinite' });
        expect(await effectOf(100, '10000')).toMatchObject({ dur: 400, repeat: 3 });
        expect(await effectOf(100, '1000')).toMatchObject({ dur: 100, repeat: 1 });
        expect(await effectOf(399, '2000')).toMatchObject({ dur: 400, repeat: 2 });
        expect(await effectOf(400, '2000')).toMatchObject({ dur: 400, repeat: 2 });
        expect(await effectOf(500, 'indefinite')).toMatchObject({ dur: 500, repeat: 'indefinite' });
    });

    it('slows a fast fade the same way', async () => {
        const run = await runBuild({
            shapes: [{ id: '9' }],
            timing: withSlide(
                emph(
                    `<p:animEffect transition="out" filter="fade"><p:cBhvr><p:cTn id="6" dur="50" tmFilter="0, 0; 1, 1"/>${target('9')}</p:cBhvr></p:animEffect>`,
                    'repeatCount="indefinite"',
                ),
            ),
        });

        expect(run.slide.animations[0]!.effect).toMatchObject({ kind: 'fade', dur: 400, repeat: 'indefinite' });
    });

    it('clamps a repeat to a whole number of 1 to 1000', async () => {
        const repeatOf = async (count: string) =>
            (
                await runBuild({
                    shapes: [{ id: '9' }],
                    timing: withSlide(emph(animScale('9'), `repeatCount="${count}"`)),
                })
            ).slide.animations[0]!.effect;

        expect(await repeatOf('2000000')).toMatchObject({ repeat: 1000 });
        expect(await repeatOf('1000000')).toMatchObject({ repeat: 1000 });
        expect(await repeatOf('2500')).toMatchObject({ repeat: 3 });
        expect(await repeatOf('0')).toMatchObject({ repeat: 1 });
    });

    it('keeps offsets strictly ascending after rounding them, dropping a frame that rounds onto the one before', async () => {
        const fade = (tmFilter: string) =>
            runBuild({
                shapes: [{ id: '9' }],
                timing: withSlide(emph(animFade('9', 'in', 'fade', tmFilter))),
            });
        const crowded = await fade('0, 0; 0.00004, 1; 0.00009, 0.5; 1, 1');

        expect(crowded.slide.animations[0]!.effect).toMatchObject({
            keyframes: [
                [0, 0],
                [0.0001, 0.5],
                [1, 1],
            ],
        });
        expect(sceneInvariants(asScene(crowded))).toEqual([]);
    });

    it('refuses a time function that does not run from 0 to 1, goes backwards, or has too few or too many frames', async () => {
        const refused = async (tmFilter: string) => {
            const run = await runBuild({
                shapes: [{ id: '9' }],
                timing: withSlide(emph(animFade('9', 'in', 'fade', tmFilter))),
            });

            return [run.slide.animations.length, details(run, 'animation_unsupported').join()] as const;
        };
        const frames = (count: number) =>
            Array.from({ length: count }, (_, n) => `${n / (count - 1)}, ${n % 2}`).join('; ');

        expect(await refused('0.1, 0; 1, 1')).toEqual([0, expect.stringContaining('no usable time function')]);
        expect(await refused('0, 0; 0.9, 1')).toEqual([0, expect.stringContaining('no usable time function')]);
        expect(await refused('0, 0; 0.8, 1; 0.5, 0; 1, 1')).toEqual([
            0,
            expect.stringContaining('no usable time function'),
        ]);
        expect(await refused('0, 0')).toEqual([0, expect.stringContaining('no usable time function')]);
        expect(await refused('0, 0; 1, 2')).toEqual([0, expect.stringContaining('no usable time function')]);
        expect(await refused(frames(9))).toEqual([0, expect.stringContaining('no usable time function')]);
        // 8 is the most.
        expect((await refused(frames(8)))[0]).toBe(1);
        expect((await refused(frames(2)))[0]).toBe(1);
    });

    it('holds the limits of times, scales and turns to the exact edge', async () => {
        const scale = async (inner: string, delay = 0) =>
            runBuild({
                shapes: [{ id: '9' }],
                timing: withSlide(effect('presetID="26" presetClass="emph" nodeType="withEffect"', inner, delay)),
            });
        const kept = async (run: Promise<BuildRun>) => (await run).slide.animations.length;

        expect(await kept(scale(animScale('9', 105_000, 60_000)))).toBe(1);
        expect(await kept(scale(animScale('9', 105_000, 60_001)))).toBe(0);
        expect(await kept(scale(animScale('9'), 60_000))).toBe(1);
        expect(await kept(scale(animScale('9'), 60_001))).toBe(0);
        expect(await kept(scale(animScale('9', 10_000)))).toBe(1);
        expect(await kept(scale(animScale('9', 9_000)))).toBe(0);
        expect(await kept(scale(animScale('9', 400_000)))).toBe(1);
        expect(await kept(scale(animScale('9', 401_000)))).toBe(0);
        expect(await kept(scale(animRot('9', 21_600_000, 1000, 0)))).toBe(1);
        expect(await kept(scale(animRot('9', 21_660_000, 1000, 0)))).toBe(0);
        expect(await kept(scale(animRot('9', -21_600_000, 1000, 0)))).toBe(1);

        const step = async (at: number) =>
            (
                await runBuild({
                    shapes: [{ id: '3' }],
                    timing: withSlide(
                        effect(
                            'presetID="1" presetClass="entr" nodeType="withEffect"',
                            setVisibility('3', 'visible'),
                            at,
                        ),
                    ),
                })
            ).slide.onEnter.length;

        expect(await step(60_000)).toBe(1);
        expect(await step(60_001)).toBe(0);
    });
});

describe('a second click on a shape is not a timed step (converter-correctness-4)', () => {
    it('keeps the show of the first click and reports the hide that waits for another click', async () => {
        const timing =
            '<p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>' +
            `<p:seq><p:cTn id="2" nodeType="interactiveSeq" fill="hold"><p:stCondLst><p:cond evt="onClick" delay="0">${target('20')}</p:cond></p:stCondLst><p:childTnLst>` +
            `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effect('presetID="1" presetClass="entr" nodeType="clickEffect"', setVisibility('15', 'visible'))}</p:childTnLst></p:cTn></p:par>` +
            `<p:par><p:cTn id="4" fill="hold"><p:stCondLst><p:cond delay="indefinite"/></p:stCondLst><p:childTnLst>${effect('presetID="1" presetClass="exit" nodeType="clickEffect"', setVisibility('15', 'hidden'), 1500)}</p:childTnLst></p:cTn></p:par>` +
            '</p:childTnLst></p:cTn></p:seq></p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>';
        const run = await runBuild({
            shapes: [
                { id: '15', filled: true },
                { id: '20', name: 'Answer', text: '৭২৪', filled: true, rect: [500, 300, 100, 60] },
            ],
            timing,
        });

        expect(buttons(run)).toMatchObject([{ key: 'h20', steps: [{ at: 0, op: 'show', layer: 'l15' }] }]);
        expect(run.notes.filter((note) => note.code === 'animation_unsupported')).toMatchObject([
            { level: 'unsupported', subject: 'Answer', detail: expect.stringContaining('second click') },
        ]);
    });
});

describe('links, worded by what they are, with the name of the shape (owner-asks-9)', () => {
    it('tells a link to a program, a file or a macro from an action the player does not know, from a slide that is missing', async () => {
        const outcome = (kind: string) =>
            kind === 'program'
                ? ({ kind: 'program' } as const)
                : kind === 'unknown'
                  ? ({ kind: 'unknown', action: 'customshow' } as const)
                  : kind === 'external'
                    ? ({ kind: 'external' } as const)
                    : ({ kind: 'unresolved', why: 'the slide it links to is not in the file' } as const);
        const run = await runBuild({
            shapes: [
                { id: '1', name: 'Run', text: 'ক', filled: true, shapeLink: ['ppaction://program', ''] },
                { id: '2', name: 'Show', text: 'খ', filled: true, shapeLink: ['ppaction://customshow?id=0', ''] },
                { id: '3', name: 'Web', text: 'গ', filled: true, shapeLink: ['', 'rId5'] },
                { id: '4', name: 'Lost', text: 'ঘ', filled: true, shapeLink: LINK },
            ],
            resolve: (link) =>
                outcome(
                    link.action.includes('program')
                        ? 'program'
                        : link.action.includes('customshow')
                          ? 'unknown'
                          : link.rId === 'rId5'
                            ? 'external'
                            : 'unresolved',
                ),
        });

        expect(run.notes.map((note) => [note.code, note.level, note.subject])).toEqual([
            ['link_program_ignored', 'unsupported', 'Run'],
            ['link_action_unknown', 'unsupported', 'Show'],
            ['link_external_ignored', 'warning', 'Web'],
            ['link_unresolved', 'unsupported', 'Lost'],
        ]);
        expect(run.notes.every((note) => note.detail !== '' && note.slide === 1)).toBe(true);
    });

    it('says null for the subject of a shape that has no name', async () => {
        const run = await runBuild({
            shapes: [{ id: '1', name: '', text: 'ক', filled: true, shapeLink: LINK }],
            resolve: () => ({ kind: 'program' }),
        });

        expect(run.notes[0]).toMatchObject({ code: 'link_program_ignored', subject: null });
    });

    it('words the effect it cannot carry by the shape it acts on', async () => {
        const run = await runBuild({
            shapes: [{ id: '9', name: 'Star 8' }],
            timing: withSlide(emph(animScale('9', 900_000))),
        });

        expect(run.notes.filter((note) => note.code === 'animation_unsupported')).toMatchObject([
            { subject: 'Star 8' },
        ]);
    });
});

describe('plain words in every text (contract item 5)', () => {
    it('removes a web address from the slide description, and says so', async () => {
        const run = await runBuild({ shapes: [{ id: '2', text: 'দেখো: https://nctb.gov.bd/book এবং পড়ো' }] });

        expect(run.slide.alt).toBe('দেখো: এবং পড়ো');
        expect(run.notes.filter((note) => note.code === 'text_cleaned')).toMatchObject([
            { level: 'info', slide: 1, subject: null },
        ]);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('cleans a hotspot name and a layer name, and writes the full-width brackets for a maths slide', async () => {
        const run = await runBuild({
            shapes: [
                { id: '5', name: 'Go', text: 'Go to https://example.com', filled: true, shapeLink: LINK },
                { id: '6', text: '৩ < ৫ এবং ৯ > ৭', filled: true, rect: [500, 100, 300, 60], shapeLink: LINK },
                { id: '9', text: 'ঠিক <b>উত্তর</b>', rect: [100, 400, 300, 60], filled: true },
            ],
            timing: withSlide(emph(animScale('9'))),
        });

        expect(run.slide.hotspots.map((hotspot) => hotspot.label)).toEqual(['Go to', '৩ ＜ ৫ এবং ৯ ＞ ৭']);
        expect(run.slide.layers[0]!.label).toBe('ঠিক ＜b＞উত্তর＜/b＞');
        // One for the name of the button, one for the slide description, which holds its text too.
        expect(run.notes.filter((note) => note.code === 'text_cleaned')).toMatchObject([
            { subject: 'Go' },
            { subject: null },
        ]);
        expect(sceneInvariants(asScene(run))).toEqual([]);
        expect(JSON.stringify(run.slide)).not.toMatch(/[<>]|https?:/);
    });

    it('falls back to the next words when a name is only an address, and never leaves a name empty', async () => {
        const run = await runBuild({
            shapes: [
                { id: '5', name: 'X', text: 'https://example.com', descr: 'সামনে যাও', filled: true, shapeLink: LINK },
                { id: '6', name: '', text: '​ ‍', filled: true, rect: [500, 100, 300, 60], shapeLink: LINK },
            ],
        });

        expect(run.slide.hotspots.map((hotspot) => hotspot.label)).toEqual(['সামনে যাও', 'স্লাইড 2']);
    });

    it('cuts a name at 200 characters and a slide description at 600, on a whole word', async () => {
        const run = await runBuild({
            shapes: [{ id: '5', text: 'শব্দ '.repeat(100), filled: true, shapeLink: LINK, rect: [0, 0, 300, 80] }],
        });

        expect([...run.slide.hotspots[0]!.label].length).toBeLessThanOrEqual(SCENE_LIMITS.labelChars);
        expect(run.slide.hotspots[0]!.label.endsWith('…')).toBe(true);
        expect([...run.slide.alt].length).toBeLessThanOrEqual(SCENE_LIMITS.altChars);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });
});

describe('words in the language of the deck (decision 7d)', () => {
    it('takes every fallback from the caller: English words for an English scene, nothing fixed in Bangla', async () => {
        const run = await runBuild({
            texts: TEXTS_EN,
            number: 3,
            shapes: [
                { id: '2' },
                {
                    id: '5',
                    picture: true,
                    filled: true,
                    rect: [0, 0, 100, 80],
                    shapeLink: ['ppaction://hlinksldjump', 'rId5'],
                    name: '',
                },
                {
                    id: '6',
                    filled: true,
                    rect: [200, 0, 100, 80],
                    shapeLink: ['ppaction://hlinkshowjump?jump=previousslide', ''],
                    name: '',
                },
                {
                    id: '7',
                    filled: true,
                    rect: [400, 0, 100, 80],
                    shapeLink: ['ppaction://hlinkshowjump?jump=endshow', ''],
                    name: '',
                },
            ],
            resolve: (link) =>
                link.action.includes('previousslide')
                    ? { kind: 'jump', jump: { rel: 'previous' } }
                    : link.action.includes('endshow')
                      ? { kind: 'jump', jump: { end: true } }
                      : { kind: 'jump', jump: { to: 's4' } },
        });

        expect(run.slide.alt).toBe('Slide 3');
        expect(run.slide.hotspots.map((hotspot) => hotspot.label)).toEqual(['Slide 4', 'Previous slide', 'Finish']);
        expect(JSON.stringify(run.slide)).not.toMatch(/[ঀ-৿]/);
    });

    it('names the full-slide button, a picture button and a plain button from the caller too, with its digits', async () => {
        const run = await runBuild({
            texts: { ...TEXTS_EN, formatNumber: (n) => `#${n}` },
            number: 5,
            shapes: [
                {
                    id: '4',
                    picture: true,
                    filled: true,
                    rect: [0, 0, 100, 80],
                    shapeLink: ['ppaction://hlinkshowjump?jump=lastslide', ''],
                    name: '',
                },
            ],
            resolve: () => ({ kind: 'jump', jump: { rel: 'last' } }),
        });
        const plain = await runBuild({
            texts: TEXTS_EN,
            shapes: [
                {
                    id: '4',
                    filled: true,
                    rect: [0, 0, 100, 80],
                    shapeLink: ['ppaction://hlinkshowjump?jump=lastslide', ''],
                    name: '',
                },
            ],
            resolve: () => ({ kind: 'jump', jump: { rel: 'last' } }),
        });
        const empty = await runBuild({ texts: TEXTS_EN, shapes: [{ id: '2' }] });

        expect(run.slide.alt).toBe('Slide #5');
        expect(run.slide.hotspots[0]!.label).toBe('Picture #1');
        expect(plain.slide.hotspots[0]!.label).toBe('Button');
        expect(empty.slide.hotspots[0]!.label).toBe('Next slide');
    });

    it("names a revealed picture that has no words 'Picture N', and leaves a picture that is always there without a name", async () => {
        const run = await runBuild({
            shapes: [{ id: '9', rect: [100, 100, 100, 100], filled: true }],
            timing: withSlide(emph(animScale('9'))),
        });
        const revealed = await runBuild({
            shapes: [
                { id: '15', rect: [400, 100, 100, 100], filled: true },
                { id: '20', text: 'ক', filled: true, rect: [700, 100, 100, 60] },
            ],
            timing: clickToReveal('20', '15'),
        });

        expect(run.slide.layers.map((layer) => layer.label)).toEqual([null]);
        expect(revealed.slide.layers.map((layer) => [layer.hidden, layer.label])).toEqual([[true, 'ছবি 1']]);
    });
});

describe('a layer picture is large enough for the server (security-input-5)', () => {
    it('grows the box of a shape that lies almost wholly off the slide, inside the slide', async () => {
        const run = await runBuild({
            shapes: [{ id: '9', rect: [-80, 100, 76, 50], filled: true }],
            timing: withSlide(emph(animScale('9'))),
        });
        const layer = run.slide.layers[0]!;

        expect(layer.w).toBeGreaterThanOrEqual(14);
        expect(layer.h).toBeGreaterThanOrEqual(14);
        expect(layer.x).toBeGreaterThanOrEqual(0);
        expect(run.layerCalls[0]!.box).toEqual({ x: layer.x, y: layer.y, w: layer.w, h: layer.h });
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });
});
