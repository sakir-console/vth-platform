import { afterEach, describe, expect, it, vi } from 'vitest';

import { legacyPpt } from '@/components/authoring/__tests__/pptxFixtures';
import { browserSceneDeps, convertPptxToScene, SceneConvertError } from '@/components/authoring/slides/scene/convert';
import { loadPptxDeck } from '@/components/authoring/slides/scene/deck';
import { uploadSceneImages } from '@/components/authoring/slides/scene/upload';
import { resolveSceneMedia, sceneMediaRefs, SCENE_LIMITS, type SceneConversion } from '@/components/slides/scene/types';

import { NEXT_HOTSPOT_KEY } from '@/components/authoring/slides/scene/build';

import { animScale, effect, mainSequence, TEXTS } from './buildHarness';
import { sceneInvariants } from './sceneInvariants';
import { deckOf, fakeSceneDeps, sceneFixtureBytes, shapeOf, slideOf, type FakeOptions } from './fakeScene';

afterEach(() => {
    vi.useRealTimers();
    document.body.innerHTML = '';
});

const JUMP = 'ppaction://hlinkshowjump?jump=nextslide';
const ulid = (n: number) => `01H${String(n).padStart(23, '0')}`;

async function convert(bytes: ArrayBuffer, options: FakeOptions = {}, signal?: AbortSignal) {
    const fake = await fakeSceneDeps(bytes, options);
    const progress: { slide: number; total: number; step: string }[] = [];
    const conversion = await convertPptxToScene(
        bytes,
        { signal, texts: TEXTS, onProgress: (p) => progress.push(p) },
        fake.deps,
    );

    return { fake, progress, conversion };
}

const refusal = (promise: Promise<unknown>) =>
    promise.then(
        () => {
            throw new Error('expected a refusal');
        },
        (error: unknown) => error as SceneConvertError,
    );

describe('convertPptxToScene on the robot-mission fixture (O-16)', () => {
    it('keeps the slides in order and the hidden slide that something links to, and starts on the first', async () => {
        const { conversion } = await convert(sceneFixtureBytes());
        const { draft } = conversion;

        expect(draft.v).toBe(1);
        expect(draft.size).toEqual({ w: 1280, h: 720 });
        expect(draft.start).toBe('s1');
        expect(draft.slides.map((slide) => slide.key)).toEqual(['s1', 's2', 's3', 's4', 's5', 's6']);
        expect(conversion.notes).toContainEqual({
            slide: 4,
            level: 'info',
            code: 'hidden_slide_kept',
            detail: 'the slide is hidden, and slide 3 links to it',
            subject: null,
        });
    });

    it('makes the layers, hotspots, steps and animations of the deck, and the jump graph', async () => {
        const { draft } = (await convert(sceneFixtureBytes())).conversion;
        const [start, question, next, bonus, menu, last] = draft.slides;

        expect(start!.layers.map((layer) => [layer.key, layer.hidden, layer.label])).toEqual([
            ['l9', false, null],
            ['l11', false, 'Start'],
            ['l13', false, null],
        ]);
        // The Start button pulses, so the button sits on its layer; nothing else leads on.
        expect(start!.hotspots).toMatchObject([
            { key: 'h11', label: 'Start', jump: { to: 's2' }, steps: [], layer: 'l11' },
        ]);
        // Pulse is two effects on each of two pictures, Teeter ONE rotate cycle, three times.
        expect(start!.animations).toHaveLength(5);
        expect(start!.animations.filter((a) => a.effect.kind === 'rotate').map((a) => a.effect)).toEqual([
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
                dur: 1000,
                repeat: 3,
                delay: 0,
            },
        ]);
        expect(start!.animations.filter((a) => a.layer === 'l11').map((a) => a.effect)).toEqual([
            expect.objectContaining({ kind: 'fade', repeat: 'indefinite' }),
            expect.objectContaining({ kind: 'scale', repeat: 'indefinite', autoRev: true, by: [1.05, 1.05] }),
        ]);
        expect(
            start!.animations.filter((a) => a.layer === 'l9').map((a) => (a.effect as { repeat: unknown }).repeat),
        ).toEqual([4, 4]);

        // The correct answer has a link on the shape AND on its text: one hotspot. The wrong ones reveal and hide.
        expect(question!.hotspots.map((h) => [h.key, h.jump, h.steps])).toEqual([
            ['h18', { to: 's3' }, []],
            [
                'h20',
                null,
                [
                    { at: 0, op: 'show', layer: 'l15' },
                    { at: 1500, op: 'hide', layer: 'l15' },
                ],
            ],
            [
                'h22',
                null,
                [
                    { at: 0, op: 'show', layer: 'l23' },
                    { at: 1500, op: 'hide', layer: 'l23' },
                ],
            ],
        ]);
        expect(question!.layers.map((layer) => [layer.key, layer.hidden, layer.label])).toEqual([
            ['l15', true, 'আবার চেস্টা করো'],
            ['l23', true, 'আবার চেস্টা করো'],
        ]);
        expect(question!.hotspots.every((h) => h.w >= 96 && h.h >= 64)).toBe(true);

        // "Next" skips the hidden slide, as a slide show does; "Bonus" goes to it.
        expect(next!.hotspots.map((h) => [h.label, h.jump])).toEqual([
            ['Next', { to: 's5' }],
            ['বোনাস', { to: 's4' }],
        ]);
        expect(bonus!.hotspots.map((h) => [h.label, h.jump])).toEqual([
            ['ফিরে যাও', { rel: 'back' }],
            ['শেষ', { end: true }],
        ]);
        expect(menu!.hotspots.map((h) => [h.label, h.jump])).toEqual([
            ['প্রথম থেকে', { rel: 'first' }],
            ['শেষে যাও', { rel: 'last' }],
        ]);
        // The last slide has no link: a click anywhere ends the show, as PowerPoint's click does.
        expect(last!.hotspots).toMatchObject([{ key: NEXT_HOTSPOT_KEY, jump: { end: true }, layer: null }]);
        expect(last!.layers.map((layer) => [layer.key, layer.hidden])).toEqual([['l3', true]]);
        expect(last!.onEnter).toEqual([{ at: 500, op: 'show', layer: 'l3' }]);
    });

    it("derives each slide's alt text (what it shows: descriptions and text in order) and marks it as derived", async () => {
        const { draft } = (await convert(sceneFixtureBytes())).conversion;

        expect(draft.slides.every((slide) => slide.altAuto && slide.alt.trim() !== '')).toBe(true);
        expect(draft.slides[3]!.alt).toBe('বোনাস! আরও একটি রোবট একটি হাসিখুশি সবুজ রোবট হাত নাড়ছে ফিরে যাও শেষ');
        expect(draft.slides[1]!.alt).toContain('২৫৩ + ৫২৫ = কত?');
        expect(draft.slides.every((slide) => [...slide.alt].length <= SCENE_LIMITS.altChars)).toBe(true);
    });

    it('reports what it left out, in stable codes: the transition, the outside link, the click-for-the-slide effect', async () => {
        const { conversion } = await convert(sceneFixtureBytes());

        expect(conversion.notes.map((note) => [note.slide, note.level, note.code])).toEqual([
            [4, 'info', 'hidden_slide_kept'],
            [3, 'info', 'transition_ignored'],
            [5, 'warning', 'link_external_ignored'],
            [6, 'unsupported', 'animation_unsupported'],
        ]);
        expect(conversion.notes.find((note) => note.code === 'animation_unsupported')!.detail).toContain(
            'waits for a click on the slide',
        );
    });

    it('makes identical pictures once: the two "try again" rectangles are one picture, and nothing is left over', async () => {
        const { conversion } = await convert(sceneFixtureBytes());
        const { draft, images } = conversion;
        const question = draft.slides[1]!;

        expect(question.layers[0]!.media).toBe(question.layers[1]!.media);
        // 6 base pictures + 3 + 1 (shared) + 1 layers = 11.
        expect(images).toHaveLength(11);
        expect(new Set(images.map((image) => image.id)).size).toBe(11);
        expect(new Set(sceneMediaRefs(draft))).toEqual(new Set(images.map((image) => image.id)));
        expect(sceneMediaRefs(draft)[0]).toBe(draft.slides[0]!.base);
        expect(images.every((image) => image.mime === 'image/png' && image.width > 0 && image.height > 0)).toBe(true);
    });

    it('photographs the base without the animated shapes, and each layer alone on a transparent background', async () => {
        const { fake } = await convert(sceneFixtureBytes());
        const [firstBase, ...rest] = fake.rasterCalls;

        // Slide 1: the layout shape and the title stay; the three animated pictures and the button are taken out.
        expect(firstBase).toMatchObject({ kept: ['decor', '2'], transparent: false });
        expect(firstBase!.pixelRatio).toBeCloseTo(1.25);
        expect(rest.slice(0, 3).map((call) => [call.kept, call.transparent])).toEqual([
            [['9'], true],
            [['11'], true],
            [['13'], true],
        ]);
        expect(fake.rendered).toEqual([1, 2, 3, 4, 5, 6]);
    });

    it('lets go of every slide it drew: disposed, unmounted, nothing left in the page', async () => {
        const { fake } = await convert(sceneFixtureBytes());

        expect(fake.disposed).toEqual([1, 2, 3, 4, 5, 6]);
        expect(fake.unmounted).toEqual([1, 2, 3, 4, 5, 6]);
        expect(fake.mounted()).toBe(0);
        expect(document.body.children).toHaveLength(0);
    });

    it('reports progress: reading, then each slide of the total, then finishing', async () => {
        const { progress } = await convert(sceneFixtureBytes());

        expect(progress).toEqual([
            { slide: 0, total: 0, step: 'reading' },
            { slide: 0, total: 6, step: 'reading' },
            ...[1, 2, 3, 4, 5, 6].map((slide) => ({ slide, total: 6, step: 'drawing' })),
            { slide: 6, total: 6, step: 'finishing' },
        ]);
    });

    it('is deterministic: converting twice gives the same scene and the same pictures', async () => {
        const first = (await convert(sceneFixtureBytes())).conversion;
        const second = (await convert(sceneFixtureBytes())).conversion;

        expect(JSON.stringify(second.draft)).toBe(JSON.stringify(first.draft));
        expect(second.images.map((image) => [image.id, image.blob.size])).toEqual(
            first.images.map((image) => [image.id, image.blob.size]),
        );
        expect(second.notes).toEqual(first.notes);
    });

    it('makes a draft that satisfies the format and the limits', async () => {
        const { conversion } = await convert(sceneFixtureBytes());

        expect(sceneInvariants(conversion.draft)).toEqual([]);
    });

    it('is finished by uploading the pictures and resolving the draft: every local id becomes a media id', async () => {
        const { conversion } = await convert(sceneFixtureBytes());
        let n = 0;
        const uploaded = await uploadSceneImages(conversion.images, async () => ulid(++n));
        const scene = resolveSceneMedia(conversion.draft, uploaded);

        expect(uploaded.size).toBe(11);
        expect(sceneInvariants(scene)).toEqual([]);
        expect(sceneMediaRefs(scene).every((id) => /^01H\d{23}$/.test(id))).toBe(true);
        expect(sceneMediaRefs(scene)).toHaveLength(11);
        // The shared picture was uploaded once and both layers point at it.
        expect(scene.slides[1]!.layers[0]!.media).toBe(scene.slides[1]!.layers[1]!.media);
        // The draft itself is not changed.
        expect(conversion.draft.slides[0]!.base).toBe('p1');
        expect(() => resolveSceneMedia(conversion.draft, new Map([['p1', ulid(1)]]))).toThrow(/was not uploaded/);
    });

    it('stays within 200 KiB of JSON', async () => {
        const { conversion } = await convert(sceneFixtureBytes());

        expect(new TextEncoder().encode(JSON.stringify(conversion.draft)).length).toBeLessThan(SCENE_LIMITS.jsonBytes);
    });
});

describe('when the drawing does not line up (O-16)', () => {
    it('finds the shapes by their boxes, says so, and makes the same hotspots and animations', async () => {
        const normal = (await convert(sceneFixtureBytes())).conversion;
        const { conversion } = await convert(sceneFixtureBytes(), { scramble: true });

        expect(conversion.draft.slides.map((slide) => slide.hotspots)).toEqual(
            normal.draft.slides.map((slide) => slide.hotspots),
        );
        expect(conversion.draft.slides.map((slide) => slide.animations)).toEqual(
            normal.draft.slides.map((slide) => slide.animations),
        );
        expect(conversion.notes.some((note) => note.detail.includes('did not line up'))).toBe(true);
        expect(sceneInvariants(conversion.draft)).toEqual([]);
    });

    it('leaves out, with a note, a shape the renderer did not draw at all, and keeps the others', async () => {
        const { conversion } = await convert(sceneFixtureBytes(), { omit: ['11'] });
        const [start, , next] = conversion.draft.slides;

        expect(start!.layers.map((layer) => layer.key)).toEqual(['l9', 'l13']);
        // The button is gone, so the slide has no way forward but the click that PowerPoint gives it.
        expect(start!.hotspots.map((h) => h.key)).toEqual([NEXT_HOTSPOT_KEY]);
        expect(next!.hotspots.map((h) => h.key)).toEqual(['h12']);
        expect(
            conversion.notes.filter((note) => note.detail.includes('could not be found on the drawn slide')).length,
        ).toBeGreaterThan(0);
    });
});

describe('which slides are kept (O-16)', () => {
    const text = (n: number) => shapeOf(2, [100, 100, 400, 80], `স্লাইড ${n} লেখা`);

    it('skips a hidden slide that nothing links to, and keeps the order of the others', async () => {
        const bytes = await deckOf([slideOf(text(1)), slideOf(text(2), { hidden: true }), slideOf(text(3))]);
        const { conversion, fake } = await convert(bytes);

        expect(conversion.draft.slides.map((slide) => slide.key)).toEqual(['s1', 's3']);
        expect(fake.rendered).toEqual([1, 3]);
        expect(conversion.notes.some((note) => note.code === 'hidden_slide_kept')).toBe(false);
    });

    it('turns "next slide" into the next shown slide, and "last slide" into the last shown one', async () => {
        const slides = [
            slideOf(shapeOf(2, [100, 100, 200, 80], 'এগোও', JUMP, { fill: true })),
            slideOf(text(2), { hidden: true }),
            slideOf(
                shapeOf(2, [100, 100, 200, 80], 'শেষ', 'ppaction://hlinkshowjump?jump=previousslide', { fill: true }),
            ),
        ];
        const { conversion } = await convert(await deckOf(slides));

        // Slide 2 is hidden and nothing links to it: "next" from 1 is slide 3, which is the next slide kept.
        expect(conversion.draft.slides.map((slide) => slide.key)).toEqual(['s1', 's3']);
        expect(conversion.draft.slides[0]!.hotspots[0]!.jump).toEqual({ rel: 'next' });
        expect(conversion.draft.slides[1]!.hotspots[0]!.jump).toEqual({ rel: 'previous' });
    });

    it('ends the show at "next slide" on the last slide', async () => {
        const bytes = await deckOf([slideOf(shapeOf(2, [100, 100, 200, 80], 'শেষ', JUMP, { fill: true }))]);
        const { conversion } = await convert(bytes);

        expect(conversion.draft.slides[0]!.hotspots[0]!.jump).toEqual({ end: true });
    });
});

describe('refusals (O-16)', () => {
    it('refuses a file over 30 MB, an old .ppt and a file that is not a package, before anything is drawn', async () => {
        const fake = await fakeSceneDeps(sceneFixtureBytes());

        expect(
            await refusal(convertPptxToScene(new ArrayBuffer(30 * 1024 * 1024 + 1), { texts: TEXTS }, fake.deps)),
        ).toMatchObject({
            kind: 'SceneTooLarge',
        });
        expect(await refusal(convertPptxToScene(legacyPpt(), { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneLegacy',
        });
        expect(
            await refusal(
                convertPptxToScene(new TextEncoder().encode('x').buffer as ArrayBuffer, { texts: TEXTS }, fake.deps),
            ),
        ).toMatchObject({
            kind: 'SceneUnreadable',
            slide: null,
        });
        expect(fake.deps.loadRenderer).not.toHaveBeenCalled();
        expect(fake.rendered).toEqual([]);
    });

    it('refuses a package that is a zip but not a presentation', async () => {
        const { zip } = await import('@/components/authoring/__tests__/zipFixtures');
        const bytes = await zip([{ name: 'hello.txt', data: 'hi' }]);
        const fake = await fakeSceneDeps(bytes);

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneNotPptx',
        });
    });

    it('refuses a macro-enabled presentation (a VBA project, or a macro content type)', async () => {
        const base = [slideOf(shapeOf(2, [0, 0, 100, 50], 'ক'))];
        const withProject = await deckOf(base, [{ name: 'ppt/vbaProject.bin', data: 'VBA' }]);
        const withType = await deckOf(base, [
            {
                name: '[Content_Types].xml',
                data: '<Types><Override ContentType="application/vnd.ms-powerpoint.presentation.macroEnabled.main+xml"/></Types>',
            },
        ]);

        for (const bytes of [withProject, withType]) {
            const fake = await fakeSceneDeps(bytes);

            expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
                kind: 'SceneMacro',
            });
            expect(fake.deps.loadRenderer).not.toHaveBeenCalled();
        }
    });

    it('refuses a deck whose slides are all hidden and not linked', async () => {
        const bytes = await deckOf([slideOf(shapeOf(2, [0, 0, 100, 50], 'ক'), { hidden: true })]);
        const fake = await fakeSceneDeps(bytes);

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneNoSlides',
        });
    });

    it('refuses more than 40 slides', async () => {
        const bytes = await deckOf(
            Array.from({ length: 41 }, (_, n) => slideOf(shapeOf(2, [0, 0, 100, 50], `ক ${n}`))),
        );
        const fake = await fakeSceneDeps(bytes);

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneTooMany',
            slide: null,
        });
        expect(fake.rendered).toEqual([]);
    });

    it('refuses more than 150 distinct pictures as its own refusal (not "too many slides"), naming the slide it noticed on', async () => {
        const slides = Array.from({ length: 20 }, (_, slide) => {
            const ids = Array.from({ length: 12 }, (_, n) => 10 + n);

            return slideOf(ids.map((id) => shapeOf(id, [(id - 10) * 100, 100, 90, 60], `ক ${slide} ${id}`)).join(''), {
                timing: mainSequence([
                    {
                        auto: true,
                        effects: ids
                            .map((id) =>
                                effect('presetID="26" presetClass="emph" nodeType="withEffect"', animScale(String(id))),
                            )
                            .join(''),
                    },
                ]),
            });
        });
        const bytes = await deckOf(slides);
        const fake = await fakeSceneDeps(bytes);
        const error = await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps));

        // One shared base picture and 12 layers a slide: 145 after slide 12, 157 after slide 13.
        expect(error).toMatchObject({ kind: 'SceneTooManyPictures', slide: 13 });
        expect(fake.mounted()).toBe(0);
    });

    it('refuses a scene whose JSON would pass 200 KiB', async () => {
        const slides = Array.from({ length: 14 }, (_, slide) =>
            slideOf(
                Array.from({ length: 24 }, (_, n) =>
                    shapeOf(
                        10 + n,
                        [(n % 6) * 200, Math.floor(n / 6) * 150, 190, 140],
                        `${'ক'.repeat(220)} ${slide} ${n}`,
                        JUMP,
                        { fill: true },
                    ),
                ).join(''),
            ),
        );
        const bytes = await deckOf(slides);
        const fake = await fakeSceneDeps(bytes);

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneTooLarge',
        });
    });

    it('names the slide that failed to draw, and lets go of it', async () => {
        const bytes = sceneFixtureBytes();
        const fake = await fakeSceneDeps(bytes, { fail: [2] });
        const error = await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps));

        expect(error).toMatchObject({ kind: 'SceneSlideFailed', slide: 2 });
        expect(fake.mounted()).toBe(0);
        expect(fake.disposed).toEqual([1, 2]);
    });

    it('gives up on a slide that takes more than 20 seconds', async () => {
        vi.useFakeTimers();
        const bytes = sceneFixtureBytes();
        const fake = await fakeSceneDeps(bytes, { hang: [3] });
        const outcome = refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps));

        // Slides 1 and 2 finish (their pictures are hashed in real time); only then does slide 3 hang.
        await vi.waitFor(() => expect(fake.rendered).toEqual([1, 2, 3]));
        await vi.advanceTimersByTimeAsync(20_100);

        expect(await outcome).toMatchObject({ kind: 'SceneSlideFailed', slide: 3 });
        expect(fake.mounted()).toBe(0);
    });

    it("says SceneUnreadable when the converter's own module cannot be loaded", async () => {
        const bytes = sceneFixtureBytes();
        const fake = await fakeSceneDeps(bytes);
        const deps = { ...fake.deps, loadDeck: () => Promise.reject(new Error('offline')) };

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, deps))).toMatchObject({
            kind: 'SceneUnreadable',
            slide: null,
        });
    });
});

describe('stopping (O-16)', () => {
    it('stops before it starts when it is already stopped', async () => {
        const controller = new AbortController();
        controller.abort();
        const bytes = sceneFixtureBytes();
        const fake = await fakeSceneDeps(bytes);

        expect(
            await refusal(convertPptxToScene(bytes, { signal: controller.signal, texts: TEXTS }, fake.deps)),
        ).toMatchObject({
            kind: 'SceneCancelled',
        });
        expect(fake.rendered).toEqual([]);
        expect(fake.deps.loadRenderer).not.toHaveBeenCalled();
    });

    it('stops between slides when the author stops it, drawing no further slide', async () => {
        const controller = new AbortController();
        const bytes = sceneFixtureBytes();
        const fake = await fakeSceneDeps(bytes);
        const outcome = refusal(
            convertPptxToScene(
                bytes,
                {
                    signal: controller.signal,
                    texts: TEXTS,
                    onProgress: ({ slide, step }) => {
                        if (step === 'drawing' && slide === 3) {
                            controller.abort();
                        }
                    },
                },
                fake.deps,
            ),
        );

        expect(await outcome).toMatchObject({ kind: 'SceneCancelled', slide: null });
        expect(fake.rendered).toEqual([1, 2]);
        expect(fake.mounted()).toBe(0);
    });

    it('stops in the middle of a slide, and takes that slide down', async () => {
        const controller = new AbortController();
        const bytes = sceneFixtureBytes();
        const fake = await fakeSceneDeps(bytes, {
            onRender: (slide) => {
                if (slide === 2) {
                    controller.abort();
                }
            },
        });

        expect(
            await refusal(convertPptxToScene(bytes, { signal: controller.signal, texts: TEXTS }, fake.deps)),
        ).toMatchObject({
            kind: 'SceneCancelled',
        });
        expect(fake.rendered).toEqual([1, 2]);
        expect(fake.disposed).toContain(2);
        expect(fake.mounted()).toBe(0);
    });
});

describe("the browser's own parts (O-16)", () => {
    it("are the picture importer's parts plus measuring, cropping, hashing and yielding to the page", async () => {
        const deck = await loadPptxDeck();
        const deps = browserSceneDeps(deck);

        for (const name of [
            'loadRenderer',
            'loadRasterizer',
            'loadFonts',
            'inflateRaw',
            'toBlob',
            'mount',
            'settle',
            'readPicture',
            'measure',
            'crop',
            'hash',
            'yieldToPage',
        ] as const) {
            expect(typeof deps[name]).toBe('function');
        }

        expect(deps.loadRenderer).toBe(deck.browserDeps.loadRenderer);
        expect(await deps.loadDeck!()).toBe(deck);
        await expect(deps.yieldToPage()).resolves.toBeUndefined();
    });

    it('is called as the Studio calls it, with no deps: data and options, answering a SceneConversion or a refusal', async () => {
        const conversion: Promise<SceneConversion> = convertPptxToScene(new ArrayBuffer(0), {
            signal: undefined,
            onProgress: undefined,
            texts: TEXTS,
        });

        // An empty file is refused while the package is read, before any browser part is needed.
        expect(await refusal(conversion)).toMatchObject({ kind: 'SceneUnreadable' });
        expect(await refusal(convertPptxToScene(new ArrayBuffer(0), { texts: TEXTS }))).toBeInstanceOf(
            SceneConvertError,
        );
    });
});
