/**
 * The limits of a converted scene at their exact edges, and the link actions a file can name (O-16): 40 slides, 150
 * distinct pictures, 204 800 bytes of JSON measured as it is stored, the page size, and a table of hostile actions.
 */
import { afterEach, describe, expect, it } from 'vitest';

import { convertPptxToScene, type SceneConvertError } from '@/components/authoring/slides/scene/convert';
import { resolveSceneMedia, SCENE_LIMITS } from '@/components/slides/scene/types';

import { animScale, effect, mainSequence, TEXTS } from './buildHarness';
import { deckOf, fakeSceneDeps, shapeOf, slideOf, type FakeOptions } from './fakeScene';

afterEach(() => {
    document.body.innerHTML = '';
});

const refusal = (promise: Promise<unknown>) =>
    promise.then(
        () => {
            throw new Error('expected a refusal');
        },
        (error: unknown) => error as SceneConvertError,
    );

async function convert(bytes: ArrayBuffer, options: FakeOptions = {}) {
    const fake = await fakeSceneDeps(bytes, options);

    return convertPptxToScene(bytes, { texts: TEXTS }, fake.deps);
}

const JUMP = 'ppaction://hlinkshowjump?jump=nextslide';

describe('40 slides and 150 pictures (O-16)', () => {
    it('takes 40 slides and refuses 41', async () => {
        const slides = (count: number) =>
            Array.from({ length: count }, (_, n) => slideOf(shapeOf(2, [100, 100, 400, 80], `স্লাইড লেখা ${n}`)));

        expect((await convert(await deckOf(slides(SCENE_LIMITS.slides)))).draft.slides).toHaveLength(40);

        const bytes = await deckOf(slides(SCENE_LIMITS.slides + 1));
        const fake = await fakeSceneDeps(bytes);

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneTooMany',
        });
    });

    it('takes exactly 150 distinct pictures and refuses the 151st as "too many pictures", on the slide that made it', async () => {
        const animated = (slide: number) => {
            const ids = Array.from({ length: 12 }, (_, n) => 10 + n);

            return slideOf(
                // A text of its own stays in the base picture, so no two slides share one.
                shapeOf(2, [100, 600, 400, 40], `তলার লেখা ${slide}`) +
                    ids.map((id) => shapeOf(id, [(id - 10) * 100, 100, 90, 60], `ছবি ${slide} ${id}`)).join(''),
                {
                    timing: mainSequence([
                        {
                            auto: true,
                            effects: ids
                                .map((id) =>
                                    effect(
                                        'presetID="26" presetClass="emph" nodeType="withEffect"',
                                        animScale(String(id)),
                                    ),
                                )
                                .join(''),
                        },
                    ]),
                },
            );
        };
        const plain = (slide: number) => slideOf(shapeOf(2, [100, 100, 400, 80], `শুধু লেখা ${slide}`));
        // 10 slides of a base and 12 layers (130 pictures), 20 slides of a base (20): 150 in all.
        const slides = [
            ...Array.from({ length: 10 }, (_, n) => animated(n)),
            ...Array.from({ length: 20 }, (_, n) => plain(n)),
        ];
        const exactly = await convert(await deckOf(slides));

        expect(exactly.images).toHaveLength(SCENE_LIMITS.media);

        const bytes = await deckOf([...slides, plain(99)]);
        const fake = await fakeSceneDeps(bytes);

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneTooManyPictures',
            slide: 31,
        });
    });
});

describe('the size of the scene as it is stored (decision 5)', () => {
    const limits = SCENE_LIMITS as { jsonBytes: number };
    const original = limits.jsonBytes;

    afterEach(() => {
        limits.jsonBytes = original;
    });

    /** What the server will measure: the scene with real, 26-character media ids. */
    const storedBytes = (draft: Awaited<ReturnType<typeof convert>>['draft'], images: { id: string }[]) =>
        new TextEncoder().encode(
            JSON.stringify(
                resolveSceneMedia(
                    draft,
                    new Map(
                        images.map((image, index) => [
                            image.id,
                            `01JSCENE${'0'.repeat(16)}${String(index).padStart(2, '0')}`,
                        ]),
                    ),
                ),
            ),
        ).length;

    it('takes a scene of exactly the limit and refuses one byte more, measured as it is stored (not as it was read)', async () => {
        const bytes = await deckOf([
            slideOf(shapeOf(2, [100, 100, 400, 80], 'ক খ গ ঘ '.repeat(5), JUMP, { fill: true })),
            slideOf(shapeOf(2, [100, 100, 400, 80], 'দুই')),
        ]);
        const { draft, images } = await convert(bytes);
        const exact = storedBytes(draft, images);

        // Pictures are named by 26 characters once uploaded: the same length the converter measures with.
        expect(exact).toBeGreaterThan(500);

        limits.jsonBytes = exact;
        expect((await convert(bytes)).draft.slides).toHaveLength(2);

        limits.jsonBytes = exact - 1;
        const fake = await fakeSceneDeps(bytes);

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneTooLarge',
        });
    });

    it('has the limit the server has', () => {
        expect(original).toBe(204_800);
    });
});

describe('the page size (O-16)', () => {
    it('is the slide size when the format allows it, and scales a huge page into range', async () => {
        const bytes = await deckOf([slideOf(shapeOf(2, [100, 100, 400, 80], 'লেখা'))]);

        expect((await convert(bytes, { pageSize: { width: 1280, height: 720 } })).draft.size).toEqual({
            w: 1280,
            h: 720,
        });
        expect((await convert(bytes, { pageSize: { width: 7680, height: 4320 } })).draft.size).toEqual({
            w: 3840,
            h: 2160,
        });
        expect((await convert(bytes, { pageSize: { width: 160, height: 90 } })).draft.size).toEqual({ w: 320, h: 180 });
    });

    it('refuses a page no scale can fit into the format (an extreme shape) as unreadable', async () => {
        const bytes = await deckOf([slideOf(shapeOf(2, [100, 100, 400, 80], 'লেখা'))]);
        const fake = await fakeSceneDeps(bytes, { pageSize: { width: 100_000, height: 100 } });

        expect(await refusal(convertPptxToScene(bytes, { texts: TEXTS }, fake.deps))).toMatchObject({
            kind: 'SceneUnreadable',
            slide: null,
        });
    });
});

describe('the link actions a file can name (security-input-4, owner-asks-9)', () => {
    /** One slide with one button per action, and a last slide to go on to. */
    async function withActions(actions: string[]) {
        const shapes = actions
            .map((action, index) =>
                shapeOf(10 + index, [(index % 5) * 240, Math.floor(index / 5) * 100, 220, 80], `ক${index}`, action, {
                    fill: true,
                }),
            )
            .join('');
        const bytes = await deckOf([slideOf(shapes), slideOf(shapeOf(2, [0, 0, 100, 50], 'শেষ'))]);

        return convert(bytes);
    }

    it('never reads a name that Object.prototype holds as a known jump', async () => {
        const names = ['constructor', 'toString', '__proto__', 'hasOwnProperty', 'valueOf'];
        const { draft, notes } = await withActions(names.map((name) => `ppaction://hlinkshowjump?jump=${name}`));
        const first = draft.slides[0]!;

        // No button gets a jump of {} or of "the last slide": each is reported as an action nobody knows.
        expect(first.hotspots.some((hotspot) => hotspot.jump !== null && Object.keys(hotspot.jump).length === 0)).toBe(
            false,
        );
        expect(first.hotspots.map((hotspot) => hotspot.key)).toEqual(['hnext']);
        expect(notes.filter((note) => note.code === 'link_action_unknown')).toHaveLength(5);
    });

    it('words a program, a file, another presentation, a macro and an embedded object as links to a program', async () => {
        const { notes } = await withActions([
            'ppaction://program',
            'ppaction://hlinkfile',
            'ppaction://hlinkpres?slideindex=1&amp;slidetitle=x',
            'ppaction://macro?name=Go',
            'ppaction://ole?verb=0',
        ]);

        expect(notes.filter((note) => note.code === 'link_program_ignored')).toHaveLength(5);
        expect(notes.filter((note) => note.code === 'link_action_unknown')).toEqual([]);
    });

    it('knows its own jumps by name, in any case, and takes "no action" for nothing at all', async () => {
        const { draft, notes } = await withActions([
            'ppaction://hlinkshowjump?jump=NextSlide',
            'ppaction://hlinkshowjump?jump=EndShow',
            'ppaction://noaction',
        ]);

        expect(draft.slides[0]!.hotspots.map((hotspot) => hotspot.jump)).toEqual([{ rel: 'next' }, { end: true }]);
        expect(notes.filter((note) => note.slide === 1)).toEqual([]);
    });

    it('calls an action it does not know unknown, with its name for support, and a jump with no name unknown too', async () => {
        const { notes } = await withActions([
            'ppaction://customshow?id=0',
            'ppaction://media',
            'ppaction://hlinkshowjump',
        ]);

        expect(notes.filter((note) => note.code === 'link_action_unknown').map((note) => note.detail)).toEqual([
            expect.stringContaining('customshow'),
            expect.stringContaining('media'),
            expect.stringContaining('hlinkshowjump'),
        ]);
    });
});
