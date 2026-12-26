/**
 * The builder after the second review of the interactive-slides feature (O-16): what is kept when a board has too
 * many tap areas, a Next arrow whose reveal was lost, a turn or a fade that plays back, a layer that holds the text
 * sticking out of its shape, text held against the box the file gives, and words in two places of one text.
 */
import { describe, expect, it } from 'vitest';

import { NEXT_HOTSPOT_KEY } from '@/components/authoring/slides/scene/build';
import { SCENE_LIMITS, type Scene } from '@/components/slides/scene/types';

import {
    animFade,
    animRot,
    animScale,
    effect,
    mainSequence,
    runBuild,
    setVisibility,
    target,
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
const ids = (count: number, from = 1) => Array.from({ length: count }, (_, index) => String(from + index));

/** A click on `spid` shows `shown`: one interactive sequence, as PowerPoint writes a Trigger. */
const showOnClick = (spid: string, shown: string) =>
    `<p:seq><p:cTn id="2" nodeType="interactiveSeq" fill="hold"><p:stCondLst><p:cond evt="onClick" delay="0">${target(spid)}</p:cond></p:stCondLst><p:childTnLst>` +
    `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effect('presetID="1" presetClass="entr" nodeType="clickEffect"', setVisibility(shown, 'visible'))}</p:childTnLst></p:cTn></p:par>` +
    '</p:childTnLst></p:cTn></p:seq>';
/** The sequence inside a timing the harness made, to put beside another in one timing. */
const seqOf = (timing: string) =>
    timing.slice(timing.indexOf('<p:seq>'), timing.lastIndexOf('</p:seq>') + '</p:seq>'.length);
const timingOf = (sequences: string[]) =>
    `<p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>${sequences.join('')}</p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>`;

function asScene(run: BuildRun): Scene {
    const other = { ...run.slide, key: 's2', alt: 'অন্য', layers: [], hotspots: [], animations: [], onEnter: [] };

    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: run.slide.key,
        slides: [run.slide, other, { ...other, key: 's3' }],
    };
}

describe('a crowded board keeps what leads on (conv-1)', () => {
    const cells = (count: number): ShapeSpec[] =>
        ids(count).map((id, index) => ({
            id,
            text: `ক${id}`,
            filled: true,
            rect: [(index % 12) * 100, 200 + Math.floor(index / 12) * 100, 90, 80],
        }));
    const arrow: ShapeSpec = {
        id: '200',
        name: 'Arrow',
        text: 'Next',
        filled: true,
        shapeLink: LINK,
        rect: [1000, 640, 220, 60],
    };

    it('leaves out buttons that only show something, not the arrow that is last in reading order', async () => {
        const run = await runBuild({
            shapes: [{ id: '100' }, ...cells(25), arrow],
            timing: timingOf(ids(25).map((id) => showOnClick(id, '100'))),
        });
        const keys = run.slide.hotspots.map((hotspot) => hotspot.key);

        expect(keys).toHaveLength(SCENE_LIMITS.hotspotsPerSlide);
        // The first 23 cells in reading order and the arrow, which keeps its place at the end.
        expect(keys).toEqual([...ids(23).map((id) => `h${id}`), 'h200']);
        expect(run.slide.hotspots.at(-1)).toMatchObject({ jump: { to: 's2' }, label: 'Next' });
        expect(run.slide.hotspots.some((hotspot) => hotspot.key === NEXT_HOTSPOT_KEY)).toBe(false);
        expect(codes(run)).not.toContain('slide_no_way_forward');
        // The note says how many and which were left out.
        expect(details(run, 'link_unresolved')).toEqual([
            expect.stringMatching(/24 clickable areas; 2 were left out \("Shape 24", "Shape 25"\)/),
        ]);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('keeps every jump first, however many there are, and fills the rest with the other buttons in reading order', async () => {
        const links: ShapeSpec[] = ids(26, 301).map((id, index) => ({
            id,
            text: `ল${id}`,
            filled: true,
            shapeLink: LINK,
            rect: [(index % 12) * 100, 500 + Math.floor(index / 12) * 70, 90, 60],
        }));
        const run = await runBuild({ shapes: links });

        // Only links: the first 24 in reading order, as before.
        expect(run.slide.hotspots.map((hotspot) => hotspot.key)).toEqual(ids(24, 301).map((id) => `h${id}`));
        expect(details(run, 'link_unresolved')).toEqual([expect.stringContaining('2 were left out')]);
    });

    it('still warns, and adds nothing, when no button on a slide leads on and there is no room (exactly the old rule)', async () => {
        const run = await runBuild({
            shapes: [{ id: '100' }, ...cells(24)],
            timing: timingOf(ids(24).map((id) => showOnClick(id, '100'))),
        });

        expect(run.slide.hotspots).toHaveLength(24);
        expect(run.slide.hotspots.some((hotspot) => hotspot.key === NEXT_HOTSPOT_KEY)).toBe(false);
        expect(details(run, 'slide_no_way_forward')).toEqual([expect.stringContaining('most clickable areas')]);
    });
});

describe('a reveal whose click was lost does not count as a way forward (conv-2)', () => {
    /** A "Next" arrow that appears when `trigger` is clicked. */
    const arrow = (id: string): ShapeSpec => ({
        id,
        name: 'Arrow',
        text: 'Next',
        filled: true,
        shapeLink: LINK,
        rect: [900, 500, 200, 80],
    });

    it('adds the click-anywhere hotspot when the click that shows the arrow sits on a shape in a group', async () => {
        const run = await runBuild({
            shapes: [{ id: '3', text: '৮', inGroup: true, located: false }, arrow('5')],
            timing: timingOf([showOnClick('3', '5')]),
        });

        expect(run.slide.layers).toMatchObject([{ key: 'l5', hidden: true }]);
        expect(run.slide.hotspots.map((hotspot) => [hotspot.key, hotspot.layer])).toEqual([
            [NEXT_HOTSPOT_KEY, null],
            ['h5', 'l5'],
        ]);
        expect(codes(run)).toContain('shape_in_group');
        // The author is told about the arrow too, not only about the click.
        expect(run.notes.filter((note) => note.code === 'reveal_lost')).toMatchObject([
            { level: 'warning', slide: 1, subject: 'Arrow' },
        ]);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('does not make the hidden part visible: that would give the answer away', async () => {
        const run = await runBuild({
            shapes: [
                { id: '3', text: '৮', inGroup: true, located: false },
                { id: '5', text: 'ঠিক!', filled: true, rect: [100, 500, 200, 80] },
            ],
            timing: timingOf([showOnClick('3', '5')]),
        });

        expect(run.slide.layers).toMatchObject([{ key: 'l5', hidden: true }]);
        expect(run.slide.alt).not.toContain('ঠিক!');
    });

    it('follows a chain: a button that appears after a lost click cannot show the arrow either', async () => {
        const run = await runBuild({
            shapes: [
                { id: '3', text: '৮', inGroup: true, located: false },
                { id: '4', text: 'দেখো', filled: true, rect: [300, 500, 200, 80] },
                arrow('5'),
            ],
            timing: timingOf([showOnClick('3', '4'), showOnClick('4', '5')]),
        });

        expect(run.slide.hotspots[0]!.key).toBe(NEXT_HOTSPOT_KEY);
        expect(run.notes.filter((note) => note.code === 'reveal_lost').map((note) => note.subject)).toEqual([
            'Shape 4',
            'Arrow',
        ]);
    });

    it('adds no click-anywhere hotspot when the click is there: the arrow can appear', async () => {
        const run = await runBuild({
            shapes: [{ id: '3', text: '৮', filled: true, rect: [300, 300, 160, 70] }, arrow('5')],
            timing: timingOf([showOnClick('3', '5')]),
        });

        expect(run.slide.hotspots.map((hotspot) => hotspot.key)).toEqual(['h3', 'h5']);
        expect(codes(run)).not.toContain('reveal_lost');
    });

    it('counts a reveal at the start of the slide, and a chain that begins there', async () => {
        const run = await runBuild({
            shapes: [{ id: '4', text: 'দেখো', filled: true, rect: [300, 500, 200, 80] }, arrow('5')],
            timing: timingOf([
                // The button shows itself with the slide; a click on it shows the arrow.
                seqOf(
                    withSlide(
                        effect('presetID="1" presetClass="entr" nodeType="withEffect"', setVisibility('4', 'visible')),
                    ),
                ),
                showOnClick('4', '5'),
            ]),
        });

        expect(run.slide.hotspots.map((hotspot) => hotspot.key)).toEqual(['h4', 'h5']);
        expect(codes(run)).not.toContain('reveal_lost');
    });

    it('makes room for the click anywhere by dropping a button that can never be tapped', async () => {
        const run = await runBuild({
            shapes: [
                { id: '100' },
                { id: '3', text: '৮', inGroup: true, located: false },
                ...ids(23, 10).map((id, index): ShapeSpec => ({
                    id,
                    text: `ক${id}`,
                    filled: true,
                    rect: [(index % 12) * 100, 200 + Math.floor(index / 12) * 100, 90, 80],
                })),
                arrow('5'),
            ],
            timing: timingOf([...ids(23, 10).map((id) => showOnClick(id, '100')), showOnClick('3', '5')]),
        });

        expect(run.slide.hotspots).toHaveLength(SCENE_LIMITS.hotspotsPerSlide);
        expect(run.slide.hotspots[0]!.key).toBe(NEXT_HOTSPOT_KEY);
        expect(run.slide.hotspots.some((hotspot) => hotspot.key === 'h5')).toBe(false);
        expect(codes(run)).not.toContain('slide_no_way_forward');
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });
});

describe('a turn or a fade that says "rewind when done playing" plays back (conv-6)', () => {
    const spin = (by: number, dur: number, extra = '', delay = 0) =>
        runBuild({
            shapes: [{ id: '9', filled: true }],
            timing: withSlide(emph(animRot('9', by, dur, delay, true), extra)),
        });

    it('turns a Spin of 90° there and back, as one cycle twice as long that ends where it began', async () => {
        const run = await spin(5_400_000, 2000);

        expect(run.slide.animations).toEqual([
            {
                layer: 'l9',
                effect: {
                    kind: 'rotate',
                    keyframes: [
                        [0, 0],
                        [0.5, 90],
                        [1, 0],
                    ],
                    dur: 4000,
                    repeat: 1,
                    delay: 0,
                },
            },
        ]);
        expect(codes(run)).not.toContain('animation_unsupported');
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('waits for the start of the turn first, and lets a spin that comes back repeat', async () => {
        const run = await spin(5_400_000, 1000, 'repeatCount="indefinite"', 500);

        expect(run.slide.animations[0]!.effect).toEqual({
            kind: 'rotate',
            // 0 until 500 ms, 90° at 1500 ms, back at 0 at 2500 ms.
            keyframes: [
                [0, 0],
                [0.2, 0],
                [0.6, 90],
                [1, 0],
            ],
            dur: 2500,
            repeat: 'indefinite',
            delay: 0,
        });
    });

    it('refuses several turns that rewind (what PowerPoint does with them is not guessed), and leaves the shape alone', async () => {
        const run = await runBuild({
            shapes: [{ id: '9', filled: true }],
            timing: withSlide(emph(animRot('9', 120_000, 100, 0, true) + animRot('9', -240_000, 100, 100, true))),
        });

        expect(run.slide.animations).toEqual([]);
        expect(run.slide.layers).toEqual([]);
        expect(details(run, 'animation_unsupported')).toEqual([
            expect.stringContaining('only carried over for a single turn'),
        ]);
    });

    it('plays a fade back as well: the same frames, then the same in reverse, twice as long', async () => {
        const run = await runBuild({
            shapes: [{ id: '9', filled: true }],
            timing: withSlide(emph(animFade('9', 'in', 'fade', '0, 0; 1, 1', true))),
        });

        expect(run.slide.animations[0]!.effect).toEqual({
            kind: 'fade',
            keyframes: [
                [0, 0],
                [0.5, 1],
                [1, 0],
            ],
            dur: 2000,
            repeat: 1,
            delay: 0,
        });
    });

    it('keeps the Pulse fade symmetric when it plays back, and refuses one that would need more than 8 frames', async () => {
        const pulse = await runBuild({
            shapes: [{ id: '9', filled: true }],
            timing: withSlide(emph(animFade('9', 'out', 'fade', '0, 0; .2, .5; .8, .5; 1, 0', true))),
        });
        const many = await runBuild({
            shapes: [{ id: '9', filled: true }],
            timing: withSlide(emph(animFade('9', 'out', 'fade', '0, 0; .25, .5; .5, 1; .75, .5; 1, 0', true))),
        });

        expect(pulse.slide.animations[0]!.effect).toMatchObject({
            kind: 'fade',
            keyframes: [
                [0, 1],
                [0.1, 0.5],
                [0.4, 0.5],
                [0.5, 1],
                [0.6, 0.5],
                [0.9, 0.5],
                [1, 1],
            ],
            dur: 2000,
        });
        expect(many.slide.animations).toEqual([]);
        expect(details(many, 'animation_unsupported')).toEqual([
            expect.stringContaining('fades back when done playing'),
        ]);
    });

    it('leaves the Pulse of the owner’s deck (no rewind on its fade) as it was', async () => {
        const run = await runBuild({
            shapes: [{ id: '9', filled: true }],
            timing: withSlide(emph(animFade('9', 'out'))),
        });

        expect(run.slide.animations[0]!.effect).toMatchObject({
            kind: 'fade',
            keyframes: [
                [0, 1],
                [0.2, 0.5],
                [0.8, 0.5],
                [1, 1],
            ],
            dur: 1000,
        });
    });
});

describe('a layer holds the text that sticks out of its shape (conv-8)', () => {
    it('widens the picture by how far the text reaches, the same on both sides, so it stays centred on the shape', async () => {
        const run = await runBuild({
            shapes: [
                {
                    id: '9',
                    text: 'অনেক লম্বা লেখা',
                    rect: [500, 300, 100, 50],
                    // 60 px past the left edge, 90 past the right, 25 above and below.
                    textRect: [440, 275, 250, 100],
                },
            ],
            timing: withSlide(emph(animScale('9'))),
        });

        expect(run.layerCalls).toEqual([{ index: 0, box: { x: 410, y: 275, w: 280, h: 100 } }]);
        // Centred on the shape (550, 325).
        expect(run.slide.layers[0]).toMatchObject({ x: 410, y: 275, w: 280, h: 100 });
        expect(410 + 280 / 2).toBe(550);
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('keeps the plain 10 px when the text is inside the shape', async () => {
        const run = await runBuild({
            shapes: [{ id: '9', text: 'ক', rect: [500, 300, 100, 50], textRect: [520, 310, 40, 30] }],
            timing: withSlide(emph(animScale('9'))),
        });

        expect(run.layerCalls[0]!.box).toEqual({ x: 490, y: 290, w: 120, h: 70 });
    });
});

describe('text is held against the box the file gives (e2e finding 1)', () => {
    const overflow = (run: BuildRun) => run.notes.filter((note) => note.code === 'text_overflow');

    it('flags a text box that grew with its text although the drawn box holds the text', async () => {
        const grown = await runBuild({
            shapes: [
                {
                    id: '2',
                    name: 'Question',
                    text: 'একটি লম্বা প্রশ্ন যা চার লাইন নেয়',
                    // Drawn 300 px tall (it grew); the file says 100.
                    rect: [100, 100, 600, 300],
                    textRect: [105, 105, 590, 280],
                    declared: [100, 100, 600, 100],
                    lines: 4,
                },
                {
                    id: '3',
                    name: 'Fits',
                    text: 'ঠিক আছে',
                    rect: [100, 500, 600, 100],
                    textRect: [105, 505, 100, 30],
                    declared: [100, 500, 600, 100],
                },
            ],
        });
        const nothingGiven = await runBuild({
            shapes: [
                {
                    id: '2',
                    name: 'Question',
                    text: 'একটি লম্বা প্রশ্ন যা চার লাইন নেয়',
                    rect: [100, 100, 600, 300],
                    textRect: [105, 105, 590, 280],
                    lines: 4,
                },
            ],
        });

        expect(overflow(grown).map((note) => [note.subject, note.level])).toEqual([['Question', 'info']]);
        // With no box from the file the drawn one is all there is, as before.
        expect(overflow(nothingGiven)).toEqual([]);
    });

    it('warns, not just informs, when the text that does not fit reaches past the edge of the slide', async () => {
        const run = await runBuild({
            shapes: [
                { id: '2', name: 'Edge', text: 'লম্বা', rect: [1100, 100, 100, 50], textRect: [1090, 100, 300, 40] },
                // A text box that PowerPoint itself puts half outside the slide is no difference from PowerPoint.
                {
                    id: '3',
                    name: 'Half outside',
                    text: 'লেখা',
                    rect: [1200, 300, 200, 50],
                    textRect: [1210, 305, 150, 30],
                    declared: [1200, 300, 200, 50],
                },
            ],
        });

        expect(overflow(run).map((note) => [note.subject, note.level, note.detail])).toEqual([
            ['Edge', 'warning', expect.stringContaining('outside the slide')],
        ]);
    });
});

describe('linked words that were not told apart (conv-5)', () => {
    it('keeps only the first link, with the note, when two linked words were placed over one another', async () => {
        const run = await runBuild({
            shapes: [
                {
                    id: '4',
                    text: '৭৭৮',
                    rect: [100, 300, 700, 80],
                    textLink: LINK,
                    moreTextLinks: [['ppaction://hlinksldjump', 'rId5']],
                },
            ],
            // The second word was found inside the first.
            runBoxes: () => [
                { x: 100, y: 300, w: 120, h: 40 },
                { x: 110, y: 300, w: 80, h: 40 },
            ],
        });
        const apart = await runBuild({
            shapes: [
                {
                    id: '4',
                    text: '৭৭৮',
                    rect: [100, 300, 700, 80],
                    textLink: LINK,
                    moreTextLinks: [['ppaction://hlinksldjump', 'rId5']],
                },
            ],
            runBoxes: () => [
                { x: 100, y: 300, w: 120, h: 40 },
                { x: 400, y: 300, w: 80, h: 40 },
            ],
        });

        expect(run.slide.hotspots.filter((hotspot) => hotspot.key !== NEXT_HOTSPOT_KEY)).toHaveLength(1);
        expect(details(run, 'link_unresolved')).toEqual([expect.stringContaining('only the first link is kept')]);
        expect(apart.slide.hotspots.filter((hotspot) => hotspot.key !== NEXT_HOTSPOT_KEY)).toHaveLength(2);
        expect(codes(apart)).not.toContain('link_unresolved');
    });
});
