/**
 * The converter end to end on what the review of the interactive slides asked it to survive (O-16): the edge-case deck
 * (tests/Fixtures/pptx/scene-edge-cases.pptx), a slide that fails, a picture that declares too much, the link colour,
 * the renderer's error boxes, the words of another language, and a layer too small for the server.
 */
import { afterEach, describe, expect, it } from 'vitest';

import { NEXT_HOTSPOT_KEY } from '@/components/authoring/slides/scene/build';
import { convertPptxToScene, type SceneConvertError } from '@/components/authoring/slides/scene/convert';
import { animScale, effect, mainSequence, TEXTS, TEXTS_EN } from './buildHarness';
import {
    deckOf,
    fakeSceneDeps,
    sceneEdgeFixtureBytes,
    sceneFixtureBytes,
    shapeOf,
    slideOf,
    type FakeOptions,
} from './fakeScene';
import { sceneInvariants } from './sceneInvariants';

afterEach(() => {
    document.body.innerHTML = '';
});

async function convert(bytes: ArrayBuffer, options: FakeOptions = {}, texts = TEXTS) {
    const fake = await fakeSceneDeps(bytes, options);
    const conversion = await convertPptxToScene(bytes, { texts }, fake.deps);

    return { fake, conversion };
}

const refusal = (promise: Promise<unknown>) =>
    promise.then(
        () => {
            throw new Error('expected a refusal');
        },
        (error: unknown) => error as SceneConvertError,
    );

/** A data: URL of a PNG whose header declares this size (the rest of the file does not matter to the check). */
function pngDeclaring(width: number, height: number): string {
    const bytes = new Uint8Array(33);
    const view = new DataView(bytes.buffer);
    bytes.set([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]);
    view.setUint32(8, 13);
    bytes.set([0x49, 0x48, 0x44, 0x52], 12);
    view.setUint32(16, width);
    view.setUint32(20, height);

    return `data:image/png;base64,${btoa(String.fromCharCode(...bytes))}`;
}

describe('the edge-case deck (O-16)', () => {
    it('keeps all nine slides and makes a scene the converter stands behind', async () => {
        const { conversion } = await convert(sceneEdgeFixtureBytes());

        expect(conversion.draft.slides.map((slide) => slide.key)).toEqual([
            's1',
            's2',
            's3',
            's4',
            's5',
            's6',
            's7',
            's8',
            's9',
        ]);
        expect(sceneInvariants(conversion.draft)).toEqual([]);
    });

    it('gives a click-through slide a way forward, and never reads the speaker notes into its description', async () => {
        const { draft } = (await convert(sceneEdgeFixtureBytes())).conversion;
        const [intro] = draft.slides;

        expect(intro!.hotspots).toMatchObject([
            { key: NEXT_HOTSPOT_KEY, x: 0, y: 0, w: 1280, h: 720, jump: { to: 's2' } },
        ]);
        expect(intro!.alt).toBe('পরিচিতি: আজ আমরা যোগ শিখব পরের পাতায় যেতে ক্লিক করো');
        expect(JSON.stringify(draft)).not.toContain('সাত');
        expect(JSON.stringify(draft)).not.toContain('গোপন উত্তর');
    });

    it('writes plain words: the address is removed and told, the less-than sign is full-width', async () => {
        const { conversion } = await convert(sceneEdgeFixtureBytes());
        const clean = conversion.draft.slides[1]!;

        expect(clean.alt).toBe('দেখো: এবং মনে রাখো ৩ ＜ ৫ শুরু');
        expect(clean.hotspots.map((hotspot) => hotspot.label)).toEqual(['শুরু']);
        expect(conversion.notes.filter((note) => note.slide === 2 && note.code === 'text_cleaned')).toHaveLength(2);
        expect(JSON.stringify(conversion.draft)).not.toMatch(/https?:|www\.|[<>]/);
    });

    it('makes one hotspot of each differently linked run of one text box, each at its own words', async () => {
        const { draft } = (await convert(sceneEdgeFixtureBytes())).conversion;
        const choose = draft.slides[2]!;

        expect(choose.hotspots.map((hotspot) => [hotspot.label, hotspot.jump])).toEqual([
            ['ক', { to: 's4' }],
            ['খ', { to: 's5' }],
            ['গ', { to: 's6' }],
        ]);
        expect(new Set(choose.hotspots.map((hotspot) => hotspot.x)).size).toBe(3);
        // No way forward is added: the slide leads on.
        expect(choose.hotspots.some((hotspot) => hotspot.key === NEXT_HOTSPOT_KEY)).toBe(false);
    });

    it('does not draw a shape hidden in the Selection Pane, and its button is not a way forward', async () => {
        const { conversion, fake } = await convert(sceneEdgeFixtureBytes());
        const hidden = conversion.draft.slides[3]!;

        expect(hidden.alt).toBe('২ + ৩ = কত?');
        expect(hidden.hotspots.map((hotspot) => hotspot.key)).toEqual([NEXT_HOTSPOT_KEY]);
        // The base picture was taken without it (the layout's shape and the question stay).
        expect(fake.rasterCalls.filter((call) => !call.transparent)[3]!.kept).toEqual(['decor', '2']);
    });

    it('tells the author about a slide a click cannot move on (advClick="0")', async () => {
        const { conversion } = await convert(sceneEdgeFixtureBytes());

        expect(conversion.draft.slides[4]!.hotspots).toEqual([]);
        expect(conversion.notes.filter((note) => note.slide === 5).map((note) => note.code)).toEqual([
            'transition_ignored',
            'slide_no_way_forward',
        ]);
    });

    it('keeps the "Next" arrow that appears after the answer inert until its layer is shown', async () => {
        const { draft } = (await convert(sceneEdgeFixtureBytes())).conversion;
        const arrow = draft.slides[5]!;

        expect(arrow.layers).toMatchObject([{ key: 'l30', hidden: true }]);
        expect(arrow.hotspots).toMatchObject([
            { key: 'h20', jump: null, steps: [{ at: 0, op: 'show', layer: 'l30' }], layer: null },
            { key: 'h30', jump: { rel: 'next' }, layer: 'l30' },
        ]);
    });

    it("makes the owner's Teeter one cycle that repeats for ever, and keeps the caption above the picture it wobbles", async () => {
        const { draft } = (await convert(sceneEdgeFixtureBytes())).conversion;
        const teeter = draft.slides[6]!;

        expect(teeter.animations).toEqual([
            {
                layer: 'l9',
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
                    dur: 500,
                    repeat: 'indefinite',
                    delay: 0,
                },
            },
        ]);
        // The caption is drawn above the picture, so it is a layer above it too (always there, no announcement).
        expect(teeter.layers.map((layer) => [layer.key, layer.hidden, layer.label])).toEqual([
            ['l9', false, null],
            ['l12', false, null],
        ]);
    });

    it('does not turn a second click into a timed step, and says so', async () => {
        const { conversion } = await convert(sceneEdgeFixtureBytes());
        const second = conversion.draft.slides[7]!;

        expect(second.hotspots.find((hotspot) => hotspot.key === 'h4')!.steps).toEqual([
            { at: 0, op: 'show', layer: 'l15' },
        ]);
        expect(conversion.notes.filter((note) => note.slide === 8)).toMatchObject([
            { code: 'animation_unsupported', level: 'unsupported', detail: expect.stringContaining('second click') },
        ]);
    });

    it('words links to a program, an unknown action and a web address each by what they are, with the shape', async () => {
        const { conversion } = await convert(sceneEdgeFixtureBytes());

        expect(conversion.notes.filter((note) => note.slide === 9).map((note) => [note.code, note.subject])).toEqual([
            ['link_program_ignored', 'Run program'],
            ['link_action_unknown', 'Custom show'],
            ['link_external_ignored', 'Web page'],
        ]);
        expect(conversion.draft.slides[8]!.hotspots.map((hotspot) => hotspot.jump)).toEqual([{ end: true }]);
    });
});

describe('the words of the scene come from the caller (decision 7d)', () => {
    it('writes English fallbacks for an English scene, from the first slide to the last', async () => {
        const { conversion } = await convert(sceneFixtureBytes(), {}, TEXTS_EN);
        const last = conversion.draft.slides.at(-1)!;

        expect(last.hotspots[0]).toMatchObject({ key: NEXT_HOTSPOT_KEY, label: 'Next slide' });
        expect(JSON.stringify(last.hotspots)).not.toMatch(/[ঀ-৿]/u);
    });

    it('needs no language of its own: a deck with no text gets the numbered words of the caller', async () => {
        const bytes = await deckOf([slideOf(''), slideOf('')]);
        const { conversion } = await convert(bytes, {}, TEXTS_EN);

        expect(conversion.draft.slides.map((slide) => slide.alt)).toEqual(['Slide 1', 'Slide 2']);
    });
});

describe('a slide that fails names itself (owner-asks-16)', () => {
    it('is refused as SceneSlideFailed with the slide number whatever went wrong in it', async () => {
        const bytes = sceneFixtureBytes();
        const fake = await fakeSceneDeps(bytes);
        // The layout measuring of the third slide breaks: not a refusal of the renderer, just an error.
        const real = fake.deps.measure;
        fake.deps.measure = (child, slide) => {
            if ((slide as HTMLElement).dataset.slide === '3') {
                throw new TypeError('layout');
            }

            return real(child, slide);
        };
        const error = await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps));

        expect(error).toMatchObject({ kind: 'SceneSlideFailed', slide: 3 });
        expect(fake.mounted()).toBe(0);
    });
});

describe('pictures inside the deck (security-input-8)', () => {
    const slideWithPicture = () => {
        const picture =
            '<p:pic><p:nvPicPr><p:cNvPr id="5" name="Picture 4"/></p:nvPicPr><p:blipFill/><p:spPr><a:xfrm><a:off x="952500" y="952500"/><a:ext cx="1905000" cy="1905000"/></a:xfrm></p:spPr></p:pic>';

        return deckOf([slideOf(shapeOf(2, [100, 100, 300, 80], 'ক')), slideOf(picture)]);
    };

    it('refuses a picture that declares more pixels than a browser should decode, naming the slide, before decoding it', async () => {
        const bytes = await slideWithPicture();
        const fake = await fakeSceneDeps(bytes, { pictureData: () => pngDeclaring(60_000, 60_000) });
        const error = await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps));

        expect(error).toMatchObject({ kind: 'SceneTooLarge', slide: 2 });
        expect(fake.deps.readPicture).toHaveBeenCalled();
        expect(fake.mounted()).toBe(0);
        // Nothing was photographed for the slide with the picture.
        expect(fake.rasterCalls.filter((call) => call.kept.includes('5'))).toEqual([]);
    });

    it('accepts a picture at the cap and refuses one pixel more', async () => {
        const bytes = await slideWithPicture();
        const atCap = await fakeSceneDeps(bytes, { pictureData: () => pngDeclaring(8000, 8000) });
        const over = await fakeSceneDeps(bytes, { pictureData: () => pngDeclaring(8001, 8000) });

        expect((await convertPptxToScene(bytes, { texts: TEXTS }, atCap.deps)).draft.slides).toHaveLength(2);
        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, over.deps))).toMatchObject({
            kind: 'SceneTooLarge',
            slide: 2,
        });
    });

    it('lets an ordinary picture through, also one whose data it cannot read a size from', async () => {
        const bytes = await slideWithPicture();
        const ordinary = await fakeSceneDeps(bytes, { pictureData: () => pngDeclaring(1600, 900) });
        const unknown = await fakeSceneDeps(bytes, { pictureData: () => 'data:image/svg+xml;base64,PHN2Zy8+' });

        expect((await convertPptxToScene(bytes, { texts: TEXTS }, ordinary.deps)).draft.slides).toHaveLength(2);
        expect((await convertPptxToScene(bytes, { texts: TEXTS }, unknown.deps)).draft.slides).toHaveLength(2);
    });
});

describe('links drawn in the text colour (converter-correctness-10)', () => {
    it('lets the renderer navigate (and colour links as links) only for slides whose links ask for the theme colour', async () => {
        const seen = new Map<number, boolean>();
        await convert(sceneFixtureBytes(), {
            onOptions: (slide, options) => seen.set(slide, options.onNavigate !== undefined),
        });

        // Slide 1: only a text link with hlinkClr "tx". Slide 3: a link on a shape, no colour extension.
        expect(seen.get(1)).toBe(false);
        expect(seen.get(3)).toBe(true);
        // A slide with no link at all is drawn as it always was.
        expect(seen.get(6)).toBe(true);
    });
});

describe("the renderer's error boxes (converter-correctness-7)", () => {
    it('leaves a shape the renderer failed on out of the pictures, with a note, instead of drawing its error box', async () => {
        const { conversion, fake } = await convert(sceneFixtureBytes(), { fail_nodes: ['11'] });
        const [start] = conversion.draft.slides;

        expect(start!.layers.map((layer) => layer.key)).toEqual(['l9', 'l13']);
        expect(start!.hotspots.map((hotspot) => hotspot.key)).toEqual([NEXT_HOTSPOT_KEY]);
        expect(conversion.notes.filter((note) => note.code === 'shape_placeholder' && note.slide === 1)).toMatchObject([
            { level: 'warning', subject: 'Rectangle: Rounded Corners 10' },
        ]);
        // It is in none of the photographs of slide 1.
        expect(fake.rasterCalls.slice(0, 3).every((call) => !call.kept.includes('11'))).toBe(true);
    });

    it('recognises the error box the renderer draws, by its words and its dashed outline', async () => {
        const { isPlaceholder } = await import('@/components/authoring/slides/scene/measure');
        const box = (text: string, style: string) => {
            const element = document.createElement('div');
            element.setAttribute('style', style);
            element.textContent = text;

            return element;
        };

        expect(isPlaceholder(box('Render Error', 'border: 2px dashed #ff4444'), 'Render Error')).toBe(true);
        expect(isPlaceholder(box('Image not found', 'border: 1px dashed #ccc'), 'Image not found')).toBe(true);
        expect(
            isPlaceholder(box('Unsupported format: WMF', 'border: 1px dashed #ddd'), 'Unsupported format: WMF'),
        ).toBe(true);
        expect(
            isPlaceholder(box('Missing image reference', 'border: 1px dashed #ccc'), 'Missing image reference'),
        ).toBe(true);
        // A teacher's own words are not an error box, also when they read the same without the outline.
        expect(isPlaceholder(box('Render Error', 'color: red'), 'Render Error')).toBe(false);
        expect(isPlaceholder(box('Image not found here', 'border: 1px dashed #ccc'), 'Image not found here')).toBe(
            false,
        );
    });
});

describe('shapes turned by 90 degrees keep their animation (converter-correctness-12)', () => {
    /** A battery 90 x 200 px, turned on its side: the file keeps the unturned box and `rot`. */
    const battery = (id: number, x: number, y: number) =>
        `<p:pic><p:nvPicPr><p:cNvPr id="${id}" name="Battery ${id}"/></p:nvPicPr><p:blipFill/><p:spPr>` +
        `<a:xfrm rot="5400000"><a:off x="${x * 9525}" y="${y * 9525}"/><a:ext cx="${90 * 9525}" cy="${200 * 9525}"/></a:xfrm></p:spPr></p:pic>`;

    it('finds both batteries, which the unturned box of the model could not match with the drawing', async () => {
        const background = shapeOf(2, [0, 0, 1280, 720], 'ক', undefined, { fill: true });
        const button = shapeOf(5, [800, 500, 200, 80], 'চলো', undefined, { fill: true });
        const bytes = await deckOf([
            slideOf(background + battery(3, 100, 100) + battery(4, 500, 100) + button, {
                timing: mainSequence([
                    {
                        auto: true,
                        effects:
                            effect('presetID="26" presetClass="emph" nodeType="withEffect"', animScale('3')) +
                            effect('presetID="26" presetClass="emph" nodeType="withEffect"', animScale('4')),
                    },
                ]),
            }),
        ]);
        const { conversion } = await convert(bytes);
        const [slide] = conversion.draft.slides;

        expect(slide!.layers.map((layer) => layer.key)).toEqual(['l3', 'l4']);
        expect(slide!.animations).toHaveLength(2);
        expect(conversion.notes.filter((note) => /could not be found|did not line up/.test(note.detail))).toEqual([]);
        // The layer lies around the turned battery (200 x 90 about the same centre), not around the unturned one.
        expect(slide!.layers[0]).toMatchObject({ x: 35, y: 145, w: 220, h: 110 });
    });
});

describe('a layer is large enough for the server (security-input-5)', () => {
    it('makes every layer picture at least 16 pixels on each side, also for a shape almost off the slide', async () => {
        const parked = shapeOf(9, [-70, 100, 66, 40], 'ক', undefined, { fill: true });
        const bytes = await deckOf([
            slideOf(parked, {
                timing: mainSequence([
                    {
                        auto: true,
                        effects: effect('presetID="26" presetClass="emph" nodeType="withEffect"', animScale('9')),
                    },
                ]),
            }),
        ]);
        const { conversion } = await convert(bytes);
        const sizes = conversion.images.map((image) => [image.width, image.height]);

        expect(conversion.draft.slides[0]!.layers).toHaveLength(1);
        expect(sizes.length).toBeGreaterThan(1);
        expect(sizes.every(([width, height]) => width! >= 16 && height! >= 16)).toBe(true);
    });
});
