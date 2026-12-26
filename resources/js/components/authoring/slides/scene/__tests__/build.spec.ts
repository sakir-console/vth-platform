import { describe, expect, it } from 'vitest';

import { NEXT_HOTSPOT_KEY, NoteSink, PictureStore } from '@/components/authoring/slides/scene/build';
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
    type BuildRun,
    type ShapeSpec,
} from './buildHarness';
import { sceneInvariants } from './sceneInvariants';

const SLIDE_LINK: [string, string] = ['ppaction://hlinksldjump', 'rId4'];
const emph = (inner: string, attrs = '') =>
    effect(`presetID="26" presetClass="emph" nodeType="withEffect" ${attrs}`, inner);
const withSlide = (effects: string) => mainSequence([{ auto: true, effects }]);

/** The built slide inside a three-slide scene, so a jump to s2 or s3 has somewhere to go, for the validator. */
function asScene(run: BuildRun): Scene {
    const other = { ...run.slide, key: 's2', alt: 'অন্য', layers: [], hotspots: [], animations: [], onEnter: [] };

    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: run.slide.key,
        slides: [run.slide, other, { ...other, key: 's3' }],
    };
}

/** The slide's own buttons: the full-slide "next" hotspot that a slide without a way forward gets is left out. */
const buttons = (run: BuildRun) => run.slide.hotspots.filter((hotspot) => hotspot.key !== NEXT_HOTSPOT_KEY);

const codes = (run: BuildRun) => run.notes.map((note) => note.code);
const details = (run: BuildRun, code: string) =>
    run.notes.filter((note) => note.code === code).map((note) => note.detail);

describe('layers and the base picture (O-16)', () => {
    it('takes a base picture without the shapes the timing tree touches, and a layer of each, cropped to the box plus 10 px', async () => {
        const run = await runBuild({
            shapes: [
                { id: '2', text: 'শিরোনাম', rect: [280, 190, 520, 90] },
                { id: '9', rect: [849, 290, 320, 300], filled: true },
                { id: '11', text: 'Start', rect: [508, 415, 211, 137], filled: true },
            ],
            timing: withSlide(emph(animScale('9')) + emph(animScale('11'))),
        });

        expect(run.baseCalls).toEqual([[1, 2]]);
        expect(run.layerCalls).toEqual([
            { index: 1, box: { x: 839, y: 280, w: 340, h: 320 } },
            { index: 2, box: { x: 498, y: 405, w: 231, h: 157 } },
        ]);
        expect(run.slide.layers.map((layer) => [layer.key, layer.x, layer.y, layer.w, layer.h, layer.hidden])).toEqual([
            ['l9', 839, 280, 340, 320, false],
            ['l11', 498, 405, 231, 157, false],
        ]);
        expect(run.slide.layers.map((layer) => layer.label)).toEqual([null, 'Start']);
        expect(run.cx.pictures.images.map((image) => image.id)).toEqual(['p1', 'p2', 'p3']);
        expect([run.slide.base, ...run.slide.layers.map((layer) => layer.media)]).toEqual(['p1', 'p2', 'p3']);
    });

    it('orders the layers by the shapes back to front, not by when the timing tree names them', async () => {
        const run = await runBuild({
            shapes: [{ id: '5' }, { id: '6' }, { id: '7' }],
            timing: withSlide(emph(animScale('7')) + emph(animScale('5'))),
        });

        expect(run.slide.layers.map((layer) => layer.key)).toEqual(['l5', 'l7']);
    });

    it('starts an entrance-first shape hidden, and leaves an exit-first or emphasis-only shape showing', async () => {
        const run = await runBuild({
            shapes: [{ id: '3', text: 'দেখাও' }, { id: '4' }, { id: '5' }],
            timing: mainSequence([
                {
                    auto: true,
                    effects:
                        effect(
                            'presetID="1" presetClass="entr" nodeType="withEffect"',
                            setVisibility('3', 'visible'),
                            500,
                        ) +
                        effect(
                            'presetID="1" presetClass="exit" nodeType="withEffect"',
                            setVisibility('4', 'hidden'),
                            2000,
                        ) +
                        emph(animScale('5')),
                },
            ]),
        });

        expect(Object.fromEntries(run.slide.layers.map((layer) => [layer.key, layer.hidden]))).toEqual({
            l3: true,
            l4: false,
            l5: false,
        });
        expect(run.slide.onEnter).toEqual([
            { at: 500, op: 'show', layer: 'l3' },
            { at: 2000, op: 'hide', layer: 'l4' },
        ]);
    });

    it('takes the label from the shape text, else its description, else none', async () => {
        const run = await runBuild({
            shapes: [{ id: '3', text: '  আবার  চেষ্টা  ' }, { id: '4', descr: 'একটি রোবট' }, { id: '5' }],
            timing: withSlide(emph(animScale('3')) + emph(animScale('4')) + emph(animScale('5'))),
        });

        expect(run.slide.layers.map((layer) => layer.label)).toEqual(['আবার চেষ্টা', 'একটি রোবট', null]);
    });

    it('makes identical pictures once and shares them, across layers and across slides', async () => {
        const same = { layerBytes: () => 'try again', baseBytes: () => 'same base' };
        const first = await runBuild({
            ...same,
            shapes: [
                { id: '15', text: 'আবার', rect: [412, 610, 409, 36] },
                { id: '23', text: 'আবার', rect: [412, 660, 409, 36] },
            ],
            timing: withSlide(emph(animScale('15')) + emph(animScale('23'))),
        });

        expect(first.slide.layers[0]!.media).toBe(first.slide.layers[1]!.media);
        expect(first.cx.pictures.images).toHaveLength(2);

        const second = await runBuild(
            {
                ...same,
                number: 2,
                shapes: [{ id: '15', text: 'আবার', rect: [412, 610, 409, 36] }],
                timing: withSlide(emph(animScale('15'))),
            },
            { cx: first.cx },
        );

        expect(second.slide.base).toBe(first.slide.base);
        expect(second.slide.layers[0]!.media).toBe(first.slide.layers[0]!.media);
        expect(second.cx.pictures.images).toHaveLength(2);
    });

    it('gives a shape id that is not a plain number a valid, unique key', async () => {
        const run = await runBuild({
            shapes: [{ id: 'abc' }, { id: 'a-b' }, { id: '12345678901234567890' }],
            timing: withSlide(
                emph(animScale('abc')) + emph(animScale('a-b')) + emph(animScale('12345678901234567890')),
            ),
        });
        const keys = run.slide.layers.map((layer) => layer.key);

        expect(new Set(keys).size).toBe(3);
        expect(keys.every((key) => SCENE_LIMITS.keyPattern.test(key))).toBe(true);
    });
});

describe('hotspots (O-16)', () => {
    it('makes one hotspot of a shape with a shape link and a text link, and the text link wins', async () => {
        const run = await runBuild({
            shapes: [
                {
                    id: '18',
                    text: '৭৭৮',
                    shapeLink: ['ppaction://hlinksldjump', 'rId9'],
                    textLink: SLIDE_LINK,
                    rect: [273, 330, 107, 42],
                },
            ],
            resolve: (link) => ({ kind: 'jump', jump: { to: link.level === 'text' ? 's2' : 's3' } }),
        });

        expect(buttons(run)).toHaveLength(1);
        expect(buttons(run)[0]).toMatchObject({ key: 'h18', label: '৭৭৮', jump: { to: 's2' }, steps: [] });
        expect(details(run, 'link_unresolved').join()).toContain("the shape's own link differs");
    });

    it('uses the whole box of a shape that paints something, and the widened text of one that does not', async () => {
        const run = await runBuild({
            shapes: [
                { id: '11', text: 'Start', filled: true, rect: [508, 415, 211, 137], textLink: SLIDE_LINK },
                {
                    id: '20',
                    text: '৭৬৮',
                    rect: [529, 320, 640, 55],
                    textRect: [536, 324, 60, 36],
                    textLink: SLIDE_LINK,
                },
            ],
        });
        const byKey = Object.fromEntries(buttons(run).map((hotspot) => [hotspot.key, hotspot]));

        expect(byKey.h11).toMatchObject({ x: 508, y: 415, w: 211, h: 137 });
        expect(byKey.h20!.w).toBe(96);
        expect(byKey.h20!.h).toBe(64);
        // Centred on the text (536 + 30 = 566), not spread over the whole 640 px wide text box.
        expect(byKey.h20!.x).toBe(518);
        expect(byKey.h20!.y).toBe(310);
    });

    it('lists hotspots in reading order, rows from the top and left to right', async () => {
        const run = await runBuild({
            shapes: [
                { id: '1', text: 'গ', rect: [700, 300, 100, 80], filled: true, shapeLink: SLIDE_LINK },
                { id: '2', text: 'ক', rect: [100, 100, 100, 80], filled: true, shapeLink: SLIDE_LINK },
                { id: '3', text: 'খ', rect: [500, 110, 100, 80], filled: true, shapeLink: SLIDE_LINK },
            ],
        });

        expect(buttons(run).map((hotspot) => hotspot.label)).toEqual(['ক', 'খ', 'গ']);
    });

    it('turns a click sequence into steps with their delays, with a hotspot of its own when the shape has no link', async () => {
        const run = await runBuild({
            shapes: [
                { id: '15', text: 'আবার চেষ্টা করো', rect: [412, 610, 409, 36], filled: true },
                { id: '20', text: '৭৬৮', rect: [529, 320, 160, 55], textRect: [536, 324, 60, 36] },
            ],
            timing: clickToReveal('20', '15'),
        });

        expect(buttons(run)).toHaveLength(1);
        expect(buttons(run)[0]).toMatchObject({
            key: 'h20',
            label: '৭৬৮',
            jump: null,
            steps: [
                { at: 0, op: 'show', layer: 'l15' },
                { at: 1500, op: 'hide', layer: 'l15' },
            ],
        });
        expect(run.slide.layers).toMatchObject([{ key: 'l15', hidden: true, label: 'আবার চেষ্টা করো' }]);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it("names a button without words by the author's own name, never by PowerPoint's default English one", async () => {
        const named = await runBuild({
            shapes: [{ id: '20', name: 'উত্তর বোতাম', filled: true }, { id: '15' }],
            timing: clickToReveal('20', '15'),
        });
        const defaulted = await runBuild({
            shapes: [{ id: '20', name: 'Rectangle: Rounded Corners 10', filled: true }, { id: '15' }],
            timing: clickToReveal('20', '15'),
        });

        expect(buttons(named)[0]!.label).toBe('উত্তর বোতাম');
        expect(buttons(defaulted)[0]!.label).toBe(defaulted.cx.texts.button);
    });

    it('gives a shape that has both a link and a click sequence its jump and its steps', async () => {
        const run = await runBuild({
            shapes: [{ id: '20', text: 'ক', filled: true, shapeLink: SLIDE_LINK }, { id: '15' }],
            timing: clickToReveal('20', '15', 800),
        });

        expect(buttons(run)[0]).toMatchObject({
            jump: { to: 's2' },
            steps: [
                { at: 0, op: 'show', layer: 'l15' },
                { at: 800, op: 'hide', layer: 'l15' },
            ],
        });
    });

    it('adds the delay of the effect and of its behaviour, and sorts the steps by time', async () => {
        const run = await runBuild({
            shapes: [{ id: '20', text: 'ক', filled: true }, { id: '15' }, { id: '16' }],
            timing: interactiveSequence(
                '20',
                effect(
                    'presetID="1" presetClass="exit" nodeType="afterEffect"',
                    setVisibility('16', 'hidden', 300),
                    1000,
                ) +
                    effect(
                        'presetID="1" presetClass="entr" nodeType="clickEffect"',
                        setVisibility('15', 'visible', 50),
                        200,
                    ),
            ),
        });

        expect(buttons(run)[0]!.steps).toEqual([
            { at: 250, op: 'show', layer: 'l15' },
            { at: 1300, op: 'hide', layer: 'l16' },
        ]);
    });

    it('names a button that has no text of its own from its tooltip, where it leads, its name, or "বোতাম"', async () => {
        const run = await runBuild({
            shapes: [
                {
                    id: '1',
                    rect: [0, 0, 100, 80],
                    filled: true,
                    shapeLink: ['ppaction://hlinksldjump', 'rId5'],
                    tooltip: 'সামনে',
                    descr: '',
                },
                {
                    id: '2',
                    rect: [200, 0, 100, 80],
                    filled: true,
                    shapeLink: ['ppaction://hlinksldjump', 'rId4'],
                    name: '',
                },
                {
                    id: '3',
                    rect: [400, 0, 100, 80],
                    filled: true,
                    shapeLink: ['ppaction://hlinkshowjump?jump=nextslide', ''],
                    name: 'X',
                },
                {
                    id: '4',
                    rect: [600, 0, 100, 80],
                    filled: true,
                    shapeLink: ['ppaction://hlinkshowjump?jump=endshow', ''],
                    name: 'Y',
                },
                {
                    id: '5',
                    rect: [800, 0, 100, 80],
                    filled: true,
                    shapeLink: ['ppaction://hlinksldjump', 'rId4'],
                    descr: 'ছবির বোতাম',
                },
            ],
            resolve: (link) =>
                link.action.includes('endshow')
                    ? { kind: 'jump', jump: { end: true } }
                    : link.action.includes('showjump')
                      ? { kind: 'jump', jump: { rel: 'next' } }
                      : { kind: 'jump', jump: { to: link.rId === 'rId5' ? 's3' : 's2' } },
        });

        expect(buttons(run).map((hotspot) => hotspot.label)).toEqual([
            'সামনে',
            'স্লাইড 2',
            'পরের স্লাইড',
            'শেষ',
            'ছবির বোতাম',
        ]);
    });
});

describe('animations (O-16)', () => {
    it('carries Pulse over exactly: a fade through the time function and a scale that goes back', async () => {
        const run = await runBuild({
            shapes: [{ id: '9' }],
            timing: withSlide(emph(animFade('9', 'out') + animScale('9'), 'repeatCount="4000"')),
        });

        expect(run.slide.animations).toEqual([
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
            {
                layer: 'l9',
                effect: { kind: 'scale', by: [1.05, 1.05], dur: 500, autoRev: true, repeat: 4, delay: 0 },
            },
        ]);
    });

    it('reads the fade of an "in" transition as it is, and repeats for ever when told to', async () => {
        const run = await runBuild({
            shapes: [{ id: '9' }],
            timing: withSlide(
                emph(animFade('9', 'in', 'fade', '0, 0; 1, 1') + animScale('9'), 'repeatCount="indefinite"'),
            ),
        });

        expect(run.slide.animations[0]!.effect).toMatchObject({
            kind: 'fade',
            keyframes: [
                [0, 0],
                [1, 1],
            ],
            repeat: 'indefinite',
        });
        expect(run.slide.animations[1]!.effect).toMatchObject({ kind: 'scale', repeat: 'indefinite' });
    });

    it('carries Teeter over as ONE rotate cycle through all its strokes, repeated as a whole', async () => {
        // PowerPoint's Teeter: +2, -4, +4, -4, +2 degrees, a stroke each 200 ms, a 1 s wobble that ends where it began.
        const strokes = [
            [120_000, 100, 0],
            [-240_000, 200, 200],
            [240_000, 200, 400],
            [-240_000, 200, 600],
            [120_000, 200, 800],
        ] as const;
        const teeter = (repeat: string) =>
            runBuild({
                shapes: [{ id: '13' }],
                timing: withSlide(
                    emph(strokes.map(([by, dur, delay]) => animRot('13', by, dur, delay)).join(''), repeat),
                ),
            });
        const forEver = await teeter('repeatCount="indefinite"');
        const tenTimes = await teeter('repeatCount="10000"');
        const once = await teeter('');

        expect(forEver.slide.animations).toHaveLength(1);
        expect(forEver.slide.animations[0]!.effect).toEqual({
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
            repeat: 'indefinite',
            delay: 0,
        });
        expect(tenTimes.slide.animations).toHaveLength(1);
        expect(tenTimes.slide.animations[0]!.effect).toMatchObject({ kind: 'rotate', dur: 1000, repeat: 10 });
        expect(once.slide.animations[0]!.effect).toMatchObject({ kind: 'rotate', dur: 1000, repeat: 1 });
        expect(sceneInvariants(asScene(forEver))).toEqual([]);
    });

    it('adds the start of the effect to the start of the turn, and puts the strokes inside the cycle', async () => {
        const run = await runBuild({
            shapes: [{ id: '13' }],
            timing: withSlide(
                effect('presetID="32" presetClass="emph" nodeType="withEffect"', animRot('13', 60_000, 100, 40), 500),
            ),
        });

        // One turn of 1 degree after 40 ms of the cycle: the effect starts at 500 ms, the turn 40 ms into it.
        expect(run.slide.animations[0]!.effect).toEqual({
            kind: 'rotate',
            keyframes: [
                [0, 0],
                [0.2857, 0],
                [1, 1],
            ],
            dur: 140,
            repeat: 1,
            delay: 500,
        });
    });

    it('reports an animation it cannot express, and leaves that shape alone in the base picture', async () => {
        const run = await runBuild({
            shapes: [{ id: '9' }, { id: '10' }, { id: '11' }],
            timing: withSlide(
                emph(animScale('9', 900_000)) +
                    emph(animFade('10', 'out', 'wipe(left)')) +
                    emph(animScale('11', 105_000, 0)),
            ),
        });

        expect(run.slide.layers).toEqual([]);
        expect(run.slide.animations).toEqual([]);
        expect(run.baseCalls).toEqual([[]]);
        expect(details(run, 'animation_unsupported')).toEqual([
            expect.stringContaining('its scale is outside 0.1 to 4 times'),
            expect.stringContaining('only fade is carried over'),
            expect.stringContaining('its duration is outside'),
        ]);
        const animationNotes = run.notes.filter((note) => note.code === 'animation_unsupported');
        expect(animationNotes.every((note) => note.level === 'unsupported' && note.slide === 1)).toBe(true);
    });
});

describe('what a scene cannot carry is reported, never dropped silently or guessed (O-16)', () => {
    it('reports effects that wait for a click on the slide, hover triggers, paths, and emphasis on a click', async () => {
        const run = await runBuild({
            shapes: [{ id: '3', text: 'ক' }, { id: '4' }, { id: '5' }, { id: '6' }],
            timing: mainSequence([
                {
                    auto: false,
                    effects: effect(
                        'presetID="10" presetClass="entr" nodeType="clickEffect"',
                        setVisibility('3', 'visible'),
                    ),
                },
                {
                    auto: true,
                    effects: effect('presetID="42" presetClass="path" nodeType="withEffect"', animScale('4')),
                },
            ]),
        });

        expect(run.slide.layers).toEqual([]);
        expect(details(run, 'animation_unsupported')).toEqual([
            expect.stringContaining('waits for a click on the slide'),
            expect.stringContaining('is a "path" effect'),
        ]);

        const other = await runBuild({
            shapes: [{ id: '3' }, { id: '4', text: 'খ', filled: true }],
            timing: interactiveSequence(
                '4',
                effect('presetID="1" presetClass="entr" nodeType="clickEffect"', setVisibility('3', 'visible')),
                'onMouseOver',
            ),
        });
        expect(details(other, 'animation_unsupported')).toEqual([expect.stringContaining('starts with "onMouseOver"')]);
        expect(buttons(other)).toEqual([]);

        const clicked = await runBuild({
            shapes: [{ id: '3' }, { id: '4', text: 'খ', filled: true }],
            timing: interactiveSequence(
                '4',
                effect('presetID="26" presetClass="emph" nodeType="clickEffect"', animScale('3')),
            ),
        });
        expect(details(clicked, 'animation_unsupported')).toEqual([
            expect.stringContaining('only show and hide are carried over'),
        ]);
    });

    it('keeps the show or hide of an entrance with a style the scene does not play, with a warning', async () => {
        const run = await runBuild({
            shapes: [{ id: '3', text: 'ক' }],
            timing: withSlide(
                effect(
                    'presetID="10" presetClass="entr" nodeType="withEffect"',
                    setVisibility('3', 'visible') + animFade('3', 'in', 'fade', '0, 0; 1, 1'),
                ) + effect('presetID="22" presetClass="entr" nodeType="withEffect"', animFade('3', 'in', 'wipe(left)')),
            ),
        });

        expect(run.slide.onEnter).toEqual([{ at: 0, op: 'show', layer: 'l3' }]);
        expect(
            run.notes
                .filter((note) => note.level === 'warning' && note.code !== 'alt_missing')
                .map((note) => note.code),
        ).toEqual(['animation_unsupported', 'animation_unsupported']);
        expect(details(run, 'animation_unsupported').join()).toContain('the shape appears at once');
    });

    it('reports a shape inside a group (it stays drawn as it is) and a shape the drawing could not find', async () => {
        const run = await runBuild({
            shapes: [
                { id: '3', inGroup: true, located: false },
                { id: '4', located: false },
                { id: '5', text: 'ক', located: false, shapeLink: SLIDE_LINK },
            ],
            timing: withSlide(emph(animScale('3')) + emph(animScale('4'))),
            info: { text: 'লেখা' },
        });

        expect(run.slide.layers).toEqual([]);
        expect(buttons(run)).toEqual([]);
        expect(codes(run).sort()).toEqual(['animation_unsupported', 'animation_unsupported', 'shape_in_group']);
        expect(details(run, 'animation_unsupported').join()).toContain('could not be found on the drawn slide');
    });

    it('reports links that lead outside the file, links that do not resolve, and keeps the ones that do', async () => {
        const run = await runBuild({
            shapes: [
                { id: '1', text: 'ক', filled: true, shapeLink: ['', 'rId5'] },
                { id: '2', text: 'খ', filled: true, shapeLink: ['ppaction://hlinksldjump', 'rId8'] },
                { id: '3', text: 'গ', filled: true, shapeLink: ['ppaction://noaction', ''] },
                { id: '4', text: 'ঘ', filled: true, shapeLink: SLIDE_LINK },
            ],
            info: { text: 'লেখা' },
            resolve: (link) =>
                link.rId === 'rId5'
                    ? { kind: 'external' }
                    : link.rId === 'rId8'
                      ? { kind: 'unresolved', why: 'the slide it links to is not in the file' }
                      : link.action.includes('noaction')
                        ? { kind: 'none' }
                        : { kind: 'jump', jump: { to: 's2' } },
        });

        expect(buttons(run).map((hotspot) => hotspot.key)).toEqual(['h4']);
        expect(run.notes.map((note) => [note.code, note.level])).toEqual([
            ['link_external_ignored', 'warning'],
            ['link_unresolved', 'unsupported'],
        ]);
    });

    it('makes a hotspot of each linked run when a text has several different links, each at its own words', async () => {
        const run = await runBuild({
            shapes: [
                {
                    id: '1',
                    text: 'ক',
                    rect: [100, 200, 400, 40],
                    textLink: SLIDE_LINK,
                    moreTextLinks: [SLIDE_LINK, SLIDE_LINK],
                },
            ],
            resolve: (() => {
                let n = 0;

                return () => ({ kind: 'jump', jump: { to: `s${2 + n++}` } }) as const;
            })(),
            runBoxes: (_index, runs) => runs.map((_, n) => ({ x: 100 + n * 150, y: 200, w: 60, h: 30 })),
        });

        expect(buttons(run).map((hotspot) => [hotspot.label, hotspot.jump])).toEqual([
            ['ক', { to: 's2' }],
            ['ক 1', { to: 's3' }],
            ['ক 2', { to: 's4' }],
        ]);
        // Each is centred on its own words, widened to the tap minimum, not spread over the whole text box.
        expect(buttons(run).map((hotspot) => Math.round(hotspot.x + hotspot.w / 2))).toEqual([130, 280, 430]);
        expect(details(run, 'link_unresolved')).toEqual([]);
    });

    it('keeps one hotspot, with the first link, when the words of several links cannot be placed', async () => {
        const run = await runBuild({
            shapes: [{ id: '1', text: 'ক খ', filled: true, textLink: SLIDE_LINK, moreTextLinks: [SLIDE_LINK] }],
            resolve: (() => {
                let n = 0;

                return () => ({ kind: 'jump', jump: { to: n++ === 0 ? 's2' : 's3' } }) as const;
            })(),
            runBoxes: (_index, runs) => runs.map((_, n) => (n === 0 ? { x: 0, y: 0, w: 10, h: 10 } : null)),
        });

        expect(buttons(run)).toHaveLength(1);
        expect(buttons(run)[0]!.jump).toEqual({ to: 's2' });
        expect(details(run, 'link_unresolved')).toEqual([expect.stringContaining('could not be placed')]);
    });

    it('makes one hotspot when the links of a text all go the same way', async () => {
        const run = await runBuild({
            shapes: [{ id: '1', text: 'ক', filled: true, textLink: SLIDE_LINK, moreTextLinks: [SLIDE_LINK] }],
        });

        expect(buttons(run)).toHaveLength(1);
    });

    it('reports transitions, automatic advance, sound and video, once per slide', async () => {
        const run = await runBuild({
            shapes: [{ id: '1' }],
            transition: '<p:transition spd="med" advTm="3000"><p:push/></p:transition>',
            audio: true,
            video: true,
        });

        expect(run.notes).toEqual([
            {
                slide: 1,
                level: 'info',
                code: 'transition_ignored',
                detail: 'transition: push; moves on by itself after 3 s',
                subject: null,
            },
            { slide: 1, level: 'unsupported', code: 'narration_ignored', detail: expect.any(String), subject: null },
            { slide: 1, level: 'unsupported', code: 'video_ignored', detail: expect.any(String), subject: null },
            { slide: 1, level: 'warning', code: 'alt_missing', detail: expect.any(String), subject: null },
        ]);
    });

    it('says when the drawn shapes had to be looked up by their boxes, and when a text does not fit its button', async () => {
        const run = await runBuild({
            mappingRepaired: true,
            shapes: [
                // The slide's own words, so the button's text is not all the slide has to say.
                { id: '2', name: 'Heading', text: 'শিরোনাম', rect: [100, 400, 300, 60] },
                {
                    id: '1',
                    name: 'Wide',
                    text: 'অনেক লম্বা লেখা',
                    filled: true,
                    rect: [100, 100, 100, 50],
                    textRect: [60, 100, 300, 30],
                    shapeLink: SLIDE_LINK,
                },
            ],
        });

        expect(codes(run)).toEqual(['animation_unsupported', 'text_overflow']);
        expect(run.notes.find((note) => note.code === 'text_overflow')!.subject).toBe('Wide');
    });
});

describe('the alt text of a slide (O-16)', () => {
    it("is what the slide shows when it appears: PowerPoint's descriptions and the text, else the slide number, always marked as derived", async () => {
        const described = await runBuild({ shapes: [{ id: '1', descr: 'সবুজ রোবট' }] });
        const texted = await runBuild({ shapes: [{ id: '1', text: 'শিরোনাম লেখা' }] });
        const both = await runBuild({
            shapes: [
                { id: '1', descr: 'সবুজ রোবট' },
                { id: '2', text: 'শিরোনাম লেখা' },
            ],
        });
        const numbered = await runBuild({ shapes: [{ id: '1' }], number: 7 });

        expect([described.slide.alt, texted.slide.alt, both.slide.alt, numbered.slide.alt]).toEqual([
            'সবুজ রোবট',
            'শিরোনাম লেখা',
            'সবুজ রোবট শিরোনাম লেখা',
            'স্লাইড 7',
        ]);
        expect([described, texted, both, numbered].every((run) => run.slide.altAuto)).toBe(true);
        expect(codes(numbered)).toEqual(['alt_missing']);
        expect(codes(described)).toEqual([]);
    });

    it('never uses the speaker notes, which are for the teacher and may hold the answers', async () => {
        const run = await runBuild({
            shapes: [{ id: '1' }],
            info: { notes: 'উত্তর: ৭৭৮। ছাত্রদের আগে ভাবতে দাও।', text: 'উত্তর: ৭৭৮' },
        });

        expect(run.slide.alt).toBe('স্লাইড 1');
        expect(run.slide.alt).not.toContain('৭৭৮');
        expect(codes(run)).toEqual(['alt_missing']);
    });

    it('leaves out the text of a shape that starts hidden and of one hidden in the Selection Pane', async () => {
        const run = await runBuild({
            shapes: [
                { id: '2', text: '২৫৩ + ৫২৫ = কত?' },
                { id: '15', text: 'আবার চেস্টা করো', filled: true },
                { id: '16', text: 'ঠিক উত্তর: ৭৭৮', hidden: true },
                { id: '20', text: '৭৬৮', rect: [529, 320, 160, 55] },
            ],
            timing: clickToReveal('20', '15'),
        });

        expect(run.slide.alt).toBe('২৫৩ + ৫২৫ = কত? ৭৬৮');
    });

    it('never uses a text in an old Bijoy font (it would be read out as gibberish) for alt or labels', async () => {
        const run = await runBuild({
            shapes: [{ id: '1', text: 'wvgvb', filled: true, shapeLink: SLIDE_LINK, name: 'Button' }],
            info: { text: 'wvgvb', legacyFonts: ['SutonnyMJ'] },
            number: 3,
        });

        expect(run.slide.alt).toBe('স্লাইড 3');
        expect(buttons(run)[0]!.label).toBe('স্লাইড 2');
        // The author is told about the old font; the slide is not "empty" (its text exists, it is just not usable).
        expect(details(run, 'legacy_font')).toEqual([expect.stringContaining('SutonnyMJ')]);
        expect(codes(run)).toEqual(['legacy_font']);
    });

    it('tells the author about an old Bijoy font on every slide that has one, also when the slide is described otherwise', async () => {
        const described = await runBuild({
            shapes: [
                { id: '1', text: 'wvgvb' },
                { id: '2', descr: 'একটি সবুজ রোবট', picture: true },
            ],
            info: { text: 'wvgvb', legacyFonts: ['SutonnyMJ', 'Bijoy'] },
        });
        const clean = await runBuild({ shapes: [{ id: '1', text: 'শিরোনাম' }], info: { legacyFonts: [] } });

        // The picture's own description is used; the Bijoy text is not. The note is there all the same.
        expect(described.slide.alt).toBe('একটি সবুজ রোবট');
        expect(codes(described)).toEqual(['legacy_font']);
        expect(details(described, 'legacy_font')).toEqual([expect.stringContaining('SutonnyMJ, Bijoy')]);
        expect(described.notes[0]).toMatchObject({ level: 'warning', slide: 1 });
        expect(codes(clean)).toEqual([]);
    });

    it('keeps alt_missing for the slide that has nothing to say about itself, and says so when only its buttons have words', async () => {
        const empty = await runBuild({ shapes: [{ id: '1', filled: true }] });
        const buttonsOnly = await runBuild({
            shapes: [
                {
                    id: '1',
                    name: 'Next',
                    text: 'Next',
                    filled: true,
                    shapeLink: SLIDE_LINK,
                    rect: [800, 500, 300, 100],
                },
                {
                    id: '2',
                    name: 'Back',
                    text: 'Back',
                    filled: true,
                    shapeLink: SLIDE_LINK,
                    rect: [100, 500, 300, 100],
                },
            ],
            number: 4,
        });

        expect(codes(empty)).toEqual(['alt_missing']);
        expect(buttonsOnly.slide.alt).toBe('স্লাইড 4');
        expect(codes(buttonsOnly)).toEqual(['alt_missing']);
        expect(details(buttonsOnly, 'alt_missing')).toEqual([expect.stringContaining('only text is on its own')]);
        // The buttons are still named by their words.
        expect(buttons(buttonsOnly).map((button) => button.label)).toEqual(['Back', 'Next']);
    });

    it('keeps the words of a button that also shows something (an answer) in the slide’s text, and a description on a button', async () => {
        const answers = await runBuild({
            shapes: [
                { id: '20', text: '৭৬৮', rect: [529, 320, 160, 55] },
                { id: '15', text: 'আবার চেস্টা করো', filled: true },
                { id: '30', text: '৭৭৮', rect: [273, 330, 107, 42], shapeLink: SLIDE_LINK },
            ],
            timing: clickToReveal('20', '15'),
        });
        const described = await runBuild({
            shapes: [
                { id: '1', name: 'Next', text: 'Next', descr: 'পরের পাতায় যাও', filled: true, shapeLink: SLIDE_LINK },
            ],
        });
        const withQuestion = await runBuild({
            shapes: [
                { id: '2', text: '২ + ২ = কত?', rect: [180, 100, 600, 80] },
                {
                    id: '1',
                    name: 'Next',
                    text: 'Next',
                    filled: true,
                    shapeLink: SLIDE_LINK,
                    rect: [800, 500, 300, 100],
                },
            ],
        });

        // An answer tile that carries steps is text of the slide (the correct one leads on, the wrong one shows a message).
        expect(answers.slide.alt).toBe('৭৬৮ ৭৭৮');
        expect(codes(answers)).toEqual([]);
        expect(described.slide.alt).toBe('পরের পাতায় যাও');
        expect(codes(described)).toEqual([]);
        // A real question beside the button: the button's word stays in the text, as before.
        expect(withQuestion.slide.alt).toBe('২ + ২ = কত? Next');
    });

    it('holds at 600 characters', async () => {
        const run = await runBuild({ shapes: [{ id: '1', text: 'শব্দ '.repeat(400) }] });

        expect([...run.slide.alt].length).toBeLessThanOrEqual(600);
    });
});

describe('the limits of a scene (O-16)', () => {
    const ids = (count: number, from = 1) => Array.from({ length: count }, (_, index) => String(from + index));

    it('keeps 12 layers a slide and reports the rest (they stay in the base picture)', async () => {
        const run = await runBuild({
            shapes: ids(15).map((id): ShapeSpec => ({ id })),
            timing: withSlide(
                ids(15)
                    .map((id) => emph(animScale(id)))
                    .join(''),
            ),
        });

        expect(run.slide.layers).toHaveLength(SCENE_LIMITS.layersPerSlide);
        expect(run.baseCalls[0]).toHaveLength(12);
        expect(
            details(run, 'animation_unsupported').filter((text) => text.includes('a slide may have 12')),
        ).toHaveLength(3);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('keeps 24 hotspots a slide and reports the rest', async () => {
        const run = await runBuild({
            shapes: ids(26).map((id, index): ShapeSpec => ({
                id,
                text: `বোতাম ${id}`,
                filled: true,
                rect: [(index % 13) * 95, Math.floor(index / 13) * 90, 90, 80],
                shapeLink: SLIDE_LINK,
            })),
        });

        expect(buttons(run)).toHaveLength(SCENE_LIMITS.hotspotsPerSlide);
        expect(details(run, 'link_unresolved')).toEqual([expect.stringContaining('2 were left out')]);
    });

    it('keeps 16 steps a click and 32 when the slide appears, and 24 animations', async () => {
        const reveal = Array.from({ length: 18 }, (_, n) =>
            effect(
                'presetID="1" presetClass="entr" nodeType="clickEffect"',
                setVisibility(String(100 + (n % 9)), n % 2 === 0 ? 'visible' : 'hidden', 100 * n),
            ),
        ).join('');
        const run = await runBuild({
            shapes: [{ id: '1', text: 'ক', filled: true }, ...ids(9, 100).map((id): ShapeSpec => ({ id }))],
            timing: interactiveSequence('1', reveal),
        });

        expect(buttons(run)[0]!.steps).toHaveLength(SCENE_LIMITS.stepsPerHotspot);
        expect(details(run, 'animation_unsupported').join()).toContain('more than 16 steps on one click');

        const enter = await runBuild({
            shapes: ids(12, 100).map((id): ShapeSpec => ({ id })),
            timing: withSlide(
                Array.from({ length: SCENE_LIMITS.onEnterSteps + 4 }, (_, n) =>
                    effect(
                        'presetID="1" presetClass="entr" nodeType="withEffect"',
                        setVisibility(String(100 + (n % 12)), n < 12 ? 'visible' : n % 2 === 0 ? 'hidden' : 'visible'),
                        100 * (n + 1),
                    ),
                ).join(''),
            ),
        });
        expect(enter.slide.onEnter).toHaveLength(SCENE_LIMITS.onEnterSteps);
        expect(details(enter, 'animation_unsupported').join()).toContain('when the slide appears');

        const spin = await runBuild({
            shapes: ids(12, 13).map((id): ShapeSpec => ({ id })),
            timing: withSlide(
                ids(12, 13)
                    .map((id) => emph(animScale(id) + animFade(id, 'out') + animRot(id, 60_000, 500, 0)))
                    .join(''),
            ),
        });
        expect(spin.slide.animations).toHaveLength(SCENE_LIMITS.animationsPerSlide);
        expect(details(spin, 'animation_unsupported').join()).toContain(
            'a slide may have 24 animations; 12 were left out',
        );
    });
});

describe('PictureStore and NoteSink (O-16)', () => {
    it('gives the same bytes the same local id and new bytes the next one', async () => {
        const store = new PictureStore(async (blob) => blob.text());
        const picture = (bytes: string) => ({
            blob: new Blob([bytes]),
            mime: 'image/png' as const,
            width: 4,
            height: 4,
        });

        expect(await store.add(picture('a'))).toBe('p1');
        expect(await store.add(picture('b'))).toBe('p2');
        expect(await store.add(picture('a'))).toBe('p1');
        expect(store.images.map((image) => image.id)).toEqual(['p1', 'p2']);
    });

    it('records a note once for the same slide, code and detail', () => {
        const sink = new NoteSink();

        sink.add(2, 'info', 'hidden_slide_kept', 'x');
        sink.add(2, 'info', 'hidden_slide_kept', 'x');
        sink.add(3, 'info', 'hidden_slide_kept', 'x');
        sink.add(null, 'warning', 'alt_missing', 'y');

        expect(sink.list).toHaveLength(3);
    });
});
