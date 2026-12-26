/**
 * Drawing a slide for the scene (O-16): what the pictures are made of (a flat slide stays a PNG, a photographic one goes as a
 * JPEG, a layer too heavy for the upload is taken again smaller), shapes turned by 90 degrees still found, the size a
 * picture declares read from its header, and the words and outlines of the renderer's error boxes and of linked text found.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';

import {
    BASE_PNG_FLAT_BYTES,
    declaredSize,
    drawSlide,
    locateNodes,
    modelBox,
    PICTURE_MAX_PIXELS,
    PNG_SAFE_BYTES,
} from '@/components/authoring/slides/scene/draw';
import { convertPptxToScene, type SceneConvertError } from '@/components/authoring/slides/scene/convert';
import { loadPptxDeck } from '@/components/authoring/slides/scene/deck';
import { browserKeepWord, browserLocateRuns, textBoxOf } from '@/components/authoring/slides/scene/measure';

import { animScale, effect, mainSequence, TEXTS } from './buildHarness';
import { deckOf, fakeSceneDeps, shapeOf, slideOf } from './fakeScene';

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

const rect = (x: number, y: number, w: number, h: number) => ({ x, y, w, h });
function dataUrl(type: string, bytes: number[]): string {
    let binary = '';

    for (const byte of bytes) {
        binary += String.fromCharCode(byte);
    }

    return `data:${type};base64,${btoa(binary)}`;
}
const u32 = (value: number) => [(value >>> 24) & 255, (value >>> 16) & 255, (value >>> 8) & 255, value & 255];
const u16 = (value: number) => [(value >>> 8) & 255, value & 255];
const le = (value: number, count: number) =>
    Array.from({ length: count }, (_, n) => Math.floor(value / 256 ** n) % 256);

describe('the size a picture declares (security-input-8)', () => {
    const png = (w: number, h: number) => [
        0x89,
        0x50,
        0x4e,
        0x47,
        0x0d,
        0x0a,
        0x1a,
        0x0a,
        ...u32(13),
        0x49,
        0x48,
        0x44,
        0x52,
        ...u32(w),
        ...u32(h),
        8,
        2,
        0,
        0,
        0,
    ];
    const jpeg = (w: number, h: number, before: number[] = []) => [
        0xff,
        0xd8,
        ...before,
        0xff,
        0xc0,
        ...u16(17),
        8,
        ...u16(h),
        ...u16(w),
        3,
        1,
        0x22,
        0,
        2,
        0x11,
        1,
        3,
        0x11,
        1,
    ];

    it('reads a PNG, a GIF, a JPEG and the three kinds of WebP from their headers', () => {
        expect(declaredSize(dataUrl('image/png', png(1600, 900)))).toEqual({ width: 1600, height: 900 });
        expect(
            declaredSize(
                dataUrl('image/gif', [0x47, 0x49, 0x46, 0x38, 0x39, 0x61, ...le(320, 2), ...le(200, 2), 0, 0]),
            ),
        ).toEqual({
            width: 320,
            height: 200,
        });
        expect(declaredSize(dataUrl('image/jpeg', jpeg(4032, 3024)))).toEqual({ width: 4032, height: 3024 });

        const riff = (kind: string, body: number[]) => [
            0x52,
            0x49,
            0x46,
            0x46,
            0,
            0,
            0,
            0,
            0x57,
            0x45,
            0x42,
            0x50,
            ...[...kind].map((c) => c.charCodeAt(0)),
            0,
            0,
            0,
            0,
            ...body,
        ];

        expect(declaredSize(dataUrl('image/webp', riff('VP8X', [0, 0, 0, 0, ...le(999, 3), ...le(499, 3)])))).toEqual({
            width: 1000,
            height: 500,
        });
        // VP8L: signature byte, then 14 bits of (width - 1) and 14 bits of (height - 1).
        const packed = 639 + 479 * 2 ** 14;

        expect(declaredSize(dataUrl('image/webp', riff('VP8L', [0x2f, ...le(packed, 4), 0, 0, 0, 0, 0])))).toEqual({
            width: 640,
            height: 480,
        });
        expect(
            declaredSize(
                dataUrl('image/webp', riff('VP8 ', [0, 0, 0, 0x9d, 0x01, 0x2a, ...le(800, 2), ...le(600, 2)])),
            ),
        ).toEqual({
            width: 800,
            height: 600,
        });
    });

    it('finds the size of a JPEG that keeps its picture data far back, behind long profiles', () => {
        const profile = (length: number) => [0xff, 0xe2, ...u16(length + 2), ...new Array<number>(length).fill(1)];
        const behind = Array.from({ length: 3 }, () => profile(30_000)).flat();

        expect(behind.length).toBeGreaterThan(65_536);
        expect(declaredSize(dataUrl('image/jpeg', jpeg(6000, 4000, behind)))).toEqual({ width: 6000, height: 4000 });
    });

    it('says nothing for what it cannot tell: no header, a data URL that is not base64, a JPEG with no size', () => {
        expect(declaredSize('data:image/png;base64,')).toBeNull();
        expect(declaredSize('data:image/png;base64,@@@@')).toBeNull();
        expect(declaredSize('data:image/svg+xml,%3Csvg/%3E')).toBeNull();
        expect(declaredSize('blob:x')).toBeNull();
        expect(declaredSize(dataUrl('image/png', [1, 2, 3, 4, 5, 6, 7, 8, 9]))).toBeNull();
        // The picture data starts (SOS) before any size was given.
        expect(
            declaredSize(dataUrl('image/jpeg', [0xff, 0xd8, 0xff, 0xda, ...u16(12), ...new Array<number>(20).fill(0)])),
        ).toBeNull();
        // The tables that look like a size marker are not one: DHT (c4), JPG (c8) and DAC (cc).
        expect(
            declaredSize(
                dataUrl('image/jpeg', [0xff, 0xd8, 0xff, 0xc4, ...u16(6), 0, 0, 0, 0, 0xff, 0xda, 0, 0, 0, 0, 0, 0]),
            ),
        ).toBeNull();
    });

    it('has a cap that lets a 50-megapixel photograph through but not a decompression bomb', () => {
        expect(PICTURE_MAX_PIXELS).toBe(64_000_000);
        expect(8192 * 6144).toBeLessThanOrEqual(PICTURE_MAX_PIXELS);
        expect(60_000 * 60_000).toBeGreaterThan(PICTURE_MAX_PIXELS);
    });

    it('finds the size of a JPEG with stray bytes between its segments, as the browser decodes it (conv-10)', () => {
        const app0 = [0xff, 0xe0, ...u16(16), ...new Array<number>(14).fill(0)];
        const bomb = { width: 60_000, height: 60_000 };

        // A stray zero after APP0, a stuffed zero (FF 00), and fill bytes with a marker that has no length (FF FF, TEM).
        expect(declaredSize(dataUrl('image/jpeg', jpeg(60_000, 60_000, [...app0, 0x00])))).toEqual(bomb);
        expect(declaredSize(dataUrl('image/jpeg', jpeg(60_000, 60_000, [...app0, 0x00, 0x00, 0x13])))).toEqual(bomb);
        expect(declaredSize(dataUrl('image/jpeg', jpeg(60_000, 60_000, [...app0, 0xff, 0x00])))).toEqual(bomb);
        expect(declaredSize(dataUrl('image/jpeg', jpeg(60_000, 60_000, [...app0, 0xff, 0xff, 0x01, 0x02])))).toEqual(
            bomb,
        );
        // The same file when the stray bytes sit far back, past the first 64 KiB.
        const profile = [0xff, 0xe2, ...u16(30_002), ...new Array<number>(30_000).fill(1)];

        expect(
            declaredSize(dataUrl('image/jpeg', jpeg(60_000, 60_000, [...profile, ...profile, ...profile, 0x00]))),
        ).toEqual(bomb);
        // A file that ends before any size was found is still not a size.
        expect(
            declaredSize(dataUrl('image/jpeg', [0xff, 0xd8, ...app0, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00])),
        ).toBeNull();
    });

    it('reads a bitmap: the info header gives width and height, also a top-down one and the old core header (conv-10)', () => {
        const bmp = (header: number[]) => [
            0x42,
            0x4d,
            ...le(0, 4),
            ...le(0, 4),
            ...le(54, 4),
            ...header,
            ...new Array<number>(40).fill(0),
        ];
        const info = (w: number, h: number) => [
            ...le(40, 4),
            ...le(w, 4),
            ...le(h >= 0 ? h : 2 ** 32 + h, 4),
            ...le(1, 2),
            ...le(24, 2),
        ];

        expect(declaredSize(dataUrl('image/bmp', bmp(info(1600, 900))))).toEqual({ width: 1600, height: 900 });
        // A negative height means the rows run top down; the size is the same.
        expect(declaredSize(dataUrl('image/bmp', bmp(info(40_000, -40_000))))).toEqual({
            width: 40_000,
            height: 40_000,
        });
        expect(
            declaredSize(
                dataUrl('image/bmp', bmp([...le(12, 4), ...le(300, 2), ...le(200, 2), ...le(1, 2), ...le(24, 2)])),
            ),
        ).toEqual({ width: 300, height: 200 });
    });
});

describe('pictures this file cannot read are measured by the browser before they are decoded (conv-10)', () => {
    const picture =
        '<p:pic><p:nvPicPr><p:cNvPr id="5" name="Picture 4"/></p:nvPicPr><p:blipFill/><p:spPr><a:xfrm><a:off x="952500" y="952500"/><a:ext cx="1905000" cy="1905000"/></a:xfrm></p:spPr></p:pic>';
    const svg = 'data:image/svg+xml;base64,PHN2Zy8+';
    const png = (w: number, h: number) =>
        dataUrl('image/png', [
            0x89,
            0x50,
            0x4e,
            0x47,
            0x0d,
            0x0a,
            0x1a,
            0x0a,
            ...u32(13),
            0x49,
            0x48,
            0x44,
            0x52,
            ...u32(w),
            ...u32(h),
            8,
            2,
            0,
            0,
            0,
        ]);
    const convert = async (data: string, size: { width: number; height: number } | null | 'none') => {
        const bytes = await deckOf([slideOf(shapeOf(2, [100, 100, 300, 80], 'ক')), slideOf(picture)]);
        const fake = await fakeSceneDeps(bytes, { pictureData: () => data });
        const measured = vi.fn(async (_dataUrl: string) => (size === 'none' ? null : size));

        if (size !== 'none') {
            fake.deps.pictureSize = measured;
        }

        const result = await convertPptxToScene(bytes, { texts: TEXTS }, fake.deps).then(
            () => null,
            (error: unknown) => error as SceneConvertError,
        );

        return { fake, measured, error: result };
    };

    it('refuses a picture of a kind this file cannot read when the browser reads it larger than the cap, naming the slide', async () => {
        const { error, measured, fake } = await convert(svg, { width: 30_000, height: 30_000 });

        expect(error).toMatchObject({ kind: 'SceneTooLarge', slide: 2 });
        expect(measured).toHaveBeenCalledWith(svg);
        expect(fake.mounted()).toBe(0);
    });

    it('lets one through that the browser reads within the cap, or cannot read at all', async () => {
        expect((await convert(svg, { width: 8000, height: 8000 })).error).toBeNull();
        expect((await convert(svg, { width: 8001, height: 8000 })).error).toMatchObject({ kind: 'SceneTooLarge' });
        // No answer from the browser (it will not draw it either): as before.
        expect((await convert(svg, null)).error).toBeNull();
        expect((await convert(svg, 'none')).error).toBeNull();
    });

    it('does not ask the browser about a picture whose header it reads itself', async () => {
        const known = await convert(png(1600, 900), { width: 60_000, height: 60_000 });
        const bomb = await convert(png(60_000, 60_000), { width: 10, height: 10 });

        expect(known.measured).not.toHaveBeenCalled();
        expect(known.error).toBeNull();
        // The header is believed first: a small answer from the browser cannot save a declared bomb.
        expect(bomb.measured).not.toHaveBeenCalled();
        expect(bomb.error).toMatchObject({ kind: 'SceneTooLarge', slide: 2 });
    });
});

describe('a shape turned by 90 degrees is still found (converter-correctness-12)', () => {
    it('is the box around the turned shape: width and height swap around the centre', () => {
        expect(modelBox({ position: { x: 100, y: 200 }, size: { w: 100, h: 300 }, rotation: 0 })).toEqual(
            rect(100, 200, 100, 300),
        );
        expect(modelBox({ position: { x: 100, y: 200 }, size: { w: 100, h: 300 } })).toEqual(rect(100, 200, 100, 300));

        const turned = modelBox({ position: { x: 100, y: 200 }, size: { w: 100, h: 300 }, rotation: 90 })!;

        expect([turned.x, turned.y, turned.w, turned.h].map((value) => Math.round(value))).toEqual([0, 300, 300, 100]);

        const slanted = modelBox({ position: { x: 0, y: 0 }, size: { w: 100, h: 100 }, rotation: 45 })!;

        expect(slanted.w).toBeCloseTo(141.42, 1);
        expect(slanted.x).toBeCloseTo(-20.71, 1);
        expect(modelBox({ size: { w: 1, h: 1 } })).toBeNull();
        expect(modelBox({ position: { x: 0, y: 0 }, size: { w: 10, h: 10 }, rotation: Number.NaN })).toEqual(
            rect(0, 0, 10, 10),
        );
    });

    it('keeps the animation of two batteries turned on their side, which the unturned box lost', () => {
        // Two batteries 90 x 200 (aspect 0.45) turned 90 degrees: drawn as 200 x 90 around the same centres.
        const nodes = [
            { position: { x: 100, y: 100 }, size: { w: 90, h: 200 }, rotation: 90 },
            { position: { x: 500, y: 100 }, size: { w: 90, h: 200 }, rotation: 90 },
            { position: { x: 0, y: 0 }, size: { w: 1280, h: 720 } },
            { position: { x: 800, y: 500 }, size: { w: 200, h: 80 } },
        ];
        const drawn = nodes.map((node) => {
            const box = modelBox(node)!;

            return rect(box.x, box.y, box.w, box.h);
        });
        // Layout and master shapes come first; the slide's own shapes are the last four.
        const children = [rect(0, 0, 1280, 720), ...drawn];
        const raw = nodes.map((node) => rect(node.position.x, node.position.y, node.size.w, node.size.h));

        expect(locateNodes(nodes.map(modelBox), 5, (child) => children[child]!)).toEqual({
            found: [1, 2, 3, 4],
            repaired: false,
        });
        // Without the turn the two batteries are "somewhere else" and the mapping has to be repaired.
        expect(locateNodes(raw, 5, (child) => children[child]!).found).not.toEqual([1, 2, 3, 4]);
    });
});

describe('what the pictures are made of (tests-and-architecture-6)', () => {
    const animated = () =>
        deckOf([
            slideOf(shapeOf(9, [200, 200, 320, 240], 'ক', undefined, { fill: true }), {
                timing: mainSequence([
                    {
                        auto: true,
                        effects: effect('presetID="26" presetClass="emph" nodeType="withEffect"', animScale('9')),
                    },
                ]),
            }),
        ]);

    /** Bytes of a picture: `png` for the whole slide, `layer` per canvas pixel of width for a layer's crop. */
    async function convertWith(sizes: { png: number; jpeg: number; layerPerPixel?: number }) {
        const bytes = await animated();
        const fake = await fakeSceneDeps(bytes);
        const calls: { type: string; width: number; quality: number | undefined }[] = [];
        fake.deps.toBlob = vi.fn(async (canvas: HTMLCanvasElement, type: string, quality?: number) => {
            const { width } = canvas as unknown as { width: number };

            calls.push({ type, width, quality });
            const size =
                type === 'image/jpeg' ? sizes.jpeg : width >= 1500 ? sizes.png : width * (sizes.layerPerPixel ?? 1);

            return new Blob([new Uint8Array(size)], { type });
        });

        return { fake, calls, run: () => convertPptxToScene(bytes, { texts: TEXTS }, fake.deps) };
    }

    it('keeps a flat slide as a PNG and tries no JPEG', async () => {
        const { calls, run } = await convertWith({ png: 100 * 1024, jpeg: 20 * 1024 });
        const { images } = await run();

        expect(images[0]).toMatchObject({ mime: 'image/png' });
        expect(calls.some((call) => call.type === 'image/jpeg')).toBe(false);
    });

    it('sends a photographic slide as a JPEG (quality 0.92) when that is smaller, else keeps the PNG', async () => {
        const smaller = await convertWith({ png: BASE_PNG_FLAT_BYTES + 1, jpeg: 90 * 1024 });
        const larger = await convertWith({ png: BASE_PNG_FLAT_BYTES + 1, jpeg: BASE_PNG_FLAT_BYTES + 2 });

        expect((await smaller.run()).images[0]).toMatchObject({ mime: 'image/jpeg' });
        expect(smaller.calls.find((call) => call.type === 'image/jpeg')!.quality).toBe(0.92);
        expect((await larger.run()).images[0]).toMatchObject({ mime: 'image/png' });
    });

    it('sends a slide whose PNG is over the upload limit as a JPEG, even a larger one', async () => {
        const { run } = await convertWith({ png: 6 * 1024 * 1024, jpeg: 7 * 1024 * 1024 });

        expect((await run()).images[0]).toMatchObject({ mime: 'image/jpeg' });
    });

    it('takes a layer that is too heavy again at 0.7 and then 0.5 of the pixel ratio, and keeps the first that fits', async () => {
        const { fake, run } = await convertWith({ png: 100, jpeg: 100, layerPerPixel: 20_000 });
        const conversion = await run();
        const layerRatios = fake.rasterCalls.filter((call) => call.transparent).map((call) => call.pixelRatio);

        // 8.5 MB, 6 MB, then 4.3 MB: the third fits the 5 MB the upload takes.
        expect(layerRatios.map((ratio) => Math.round(ratio * 1000) / 1000)).toEqual([1.25, 0.875, 0.625]);
        expect(conversion.draft.slides[0]!.layers).toHaveLength(1);
        expect(Math.max(...conversion.images.map((image) => image.blob.size))).toBeLessThanOrEqual(5 * 1024 * 1024);
    });

    it('fails the slide, by number, when even the smallest take is too heavy', async () => {
        const { run } = await convertWith({ png: 100, jpeg: 100, layerPerPixel: 60_000 });

        await expect(run()).rejects.toMatchObject({ kind: 'SceneSlideFailed', slide: 1 });
    });

    describe('the 3 MB the server allows a lossless WebP (conv-7)', () => {
        const ratios = (fake: { rasterCalls: { transparent: boolean; pixelRatio: number }[] }, transparent: boolean) =>
            fake.rasterCalls
                .filter((call) => call.transparent === transparent)
                .map((call) => Math.round(call.pixelRatio * 1000) / 1000);

        it('has a safe size under the 3 MB the server refuses above', () => {
            expect(PNG_SAFE_BYTES).toBe(2.5 * 1024 * 1024);
            expect(PNG_SAFE_BYTES).toBeLessThan(3 * 1024 * 1024);
        });

        it('takes a layer again smaller when its PNG is above the safe size, though the upload would take it in', async () => {
            // A layer of 425 canvas pixels wide: 2.8 MB (above the safe size, under the 5 MB the upload takes), then 298 wide: 2 MB.
            const { fake, run } = await convertWith({ png: 100, jpeg: 100, layerPerPixel: 6600 });
            const conversion = await run();

            expect(ratios(fake, true)).toEqual([1.25, 0.875]);
            expect(Math.max(...conversion.images.map((image) => image.blob.size))).toBeLessThanOrEqual(PNG_SAFE_BYTES);
        });

        it('keeps a layer that is under the safe size at the first take', async () => {
            const { fake, run } = await convertWith({ png: 100, jpeg: 100, layerPerPixel: 5000 });

            await run();

            expect(ratios(fake, true)).toEqual([1.25]);
        });

        it('takes a slide again smaller when its base stays a PNG above the safe size', async () => {
            // A PNG of 2.8 MB that the JPEG (3.5 MB) does not beat stays a PNG, which the server would refuse as a WebP.
            const { fake, run } = await convertWith({ png: 2.8 * 1024 * 1024, jpeg: 3.5 * 1024 * 1024 });
            const conversion = await run();

            expect(ratios(fake, false)).toEqual([1.25, 0.875]);
            expect(conversion.images[0]).toMatchObject({ mime: 'image/png' });
            expect(conversion.images[0]!.blob.size).toBeLessThanOrEqual(BASE_PNG_FLAT_BYTES);
        });

        it('does not take a base again that went as a JPEG, however large: the server takes a JPEG through its lossy path', async () => {
            const { fake, run } = await convertWith({ png: 6 * 1024 * 1024, jpeg: 2.8 * 1024 * 1024 });
            const conversion = await run();

            expect(ratios(fake, false)).toEqual([1.25]);
            expect(conversion.images[0]).toMatchObject({ mime: 'image/jpeg' });
        });
    });
});

describe('the smallest picture the server takes (security-input-5)', () => {
    it('crops a layer to at least 16 pixels on each side whatever box it is asked for', async () => {
        const bytes = await deckOf([slideOf(shapeOf(9, [200, 200, 320, 240], 'ক'))]);
        const fake = await fakeSceneDeps(bytes);
        const deck = await loadPptxDeck();
        const opened = await deck.openPptx(bytes, fake.deps);
        const crops: [number, number][] = [];
        const real = fake.deps.crop;
        fake.deps.crop = (canvas, x, y, w, h) => {
            crops.push([w, h]);

            return real(canvas, x, y, w, h);
        };

        await drawSlide(deck, opened, opened.slides[0]!, fake.deps, 1, undefined, async (drawing) => {
            await drawing.capture.layer(0, rect(0, 0, 6, 6));
            await drawing.capture.layer(0, rect(1270, 710, 10, 10));
            await drawing.capture.layer(0, rect(100, 100, 400, 4));
        });
        opened.close();

        expect(crops).toHaveLength(3);
        expect(crops.every(([w, h]) => w >= 16 && h >= 16)).toBe(true);
    });
});

describe('measuring lines and linked words (converter-correctness-5, -9)', () => {
    /** A shape whose text nodes answer client rects by what text each holds: one rect per word, as a browser gives. */
    function shapeWithRects(html: string, rects: Record<string, [number, number, number, number]>): HTMLElement {
        // One answer at a time: a second call replaces the first one's rects (and must not wrap its own mock).
        vi.restoreAllMocks();
        const host = document.createElement('div');
        host.innerHTML = html;
        document.body.append(host);
        const original = document.createRange;
        vi.spyOn(document, 'createRange').mockImplementation(() => {
            const range = original.call(document);
            range.getClientRects = () => {
                const text = range.toString();
                const found = Object.entries(rects).find(([words]) => words === text.trim());
                const [left, top, width, height] = found?.[1] ?? [0, 0, 0, 0];

                return [
                    { left, top, right: left + width, bottom: top + height, width, height },
                ] as unknown as DOMRectList;
            };

            return range;
        });

        return host.firstElementChild as HTMLElement;
    }

    it('counts the lines of a text from where its pieces lie', () => {
        const element = document.createElement('div');
        element.innerHTML = '<span>৩৫</span><span>৭</span>';
        document.body.append(element);
        const boxes: Record<string, [number, number, number, number]> = {
            '৩৫': [10, 10, 60, 40],
            '৭': [10, 60, 30, 40],
        };
        const original = document.createRange;
        vi.spyOn(document, 'createRange').mockImplementation(() => {
            const range = original.call(document);
            range.getClientRects = () => {
                const [left, top, width, height] = boxes[range.toString()] ?? [0, 0, 0, 0];

                return [
                    { left, top, right: left + width, bottom: top + height, width, height },
                ] as unknown as DOMRectList;
            };

            return range;
        });

        expect(textBoxOf(element, { left: 0, top: 0 })).toEqual({ rect: rect(10, 10, 60, 90), lines: 2 });

        boxes['৭'] = [75, 10, 30, 40];

        expect(textBoxOf(element, { left: 0, top: 0 })?.lines).toBe(1);
    });

    it('finds each run of linked words by its text, the nth time they occur, across the text nodes of the shape', () => {
        const element = shapeWithRects('<div><span>ক </span><span>খ </span><span>ক</span></div>', {
            ক: [10, 5, 20, 30],
            খ: [60, 5, 25, 30],
        });
        const slide = document.createElement('div');
        slide.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1280, height: 720 }) as DOMRect;
        const found = browserLocateRuns(element, slide, [
            { text: 'খ', occurrence: 0 },
            { text: 'ক', occurrence: 0 },
            { text: 'ক', occurrence: 1 },
            { text: 'ক', occurrence: 2 },
            { text: 'ঘ', occurrence: 0 },
            { text: '  ', occurrence: 0 },
        ]);

        expect(found[0]).toEqual(rect(60, 5, 25, 30));
        expect(found[1]).toEqual(rect(10, 5, 20, 30));
        // The second "ক" is in the third text node; the rects here answer by words, so it is the same box.
        expect(found[2]).toEqual(rect(10, 5, 20, 30));
        // There is no third "ক", no "ঘ", and nothing to look for in a blank run.
        expect(found.slice(3)).toEqual([null, null, null]);
    });

    it('places a run by where it lies in the text, not by its words: "৭৮" after "৭৭৮" is the second time they occur (conv-5)', () => {
        const host = document.createElement('div');
        host.innerHTML = '<div><span>৭৭৮ </span><span>৭৮</span></div>';
        document.body.append(host);
        const original = document.createRange;
        // One line, ten pixels to a character: a range lies where its offsets say, whatever its words are.
        vi.spyOn(document, 'createRange').mockImplementation(() => {
            const range = original.call(document);
            const before = (node: Node, offset: number) => {
                const walker = document.createTreeWalker(host, NodeFilter.SHOW_TEXT);
                let count = 0;

                for (let next = walker.nextNode(); next !== null; next = walker.nextNode()) {
                    if (next === node) {
                        return count + offset;
                    }

                    count += (next.textContent ?? '').length;
                }

                return count;
            };
            range.getClientRects = () => {
                const start = before(range.startContainer, range.startOffset);
                const end = before(range.endContainer, range.endOffset);

                return [
                    { left: start * 10, top: 0, right: end * 10, bottom: 30, width: (end - start) * 10, height: 30 },
                ] as unknown as DOMRectList;
            };

            return range;
        });
        const slide = document.createElement('div');
        slide.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1280, height: 720 }) as DOMRect;
        const found = browserLocateRuns(host.firstElementChild as HTMLElement, slide, [
            { text: '৭৭৮', occurrence: 0 },
            // "৭৮" is also the last two digits of "৭৭৮": the first time is there, the second is the linked word.
            { text: '৭৮', occurrence: 1 },
        ]);

        expect(found).toEqual([rect(0, 0, 30, 30), rect(40, 0, 20, 30)]);
    });

    it('keeps a one-word text on one line when the browser broke it, and leaves everything else alone (e2e finding 1)', () => {
        const slide = document.createElement('div');
        slide.getBoundingClientRect = () => ({ left: 0, top: 0, width: 1280, height: 720 }) as DOMRect;
        const broken = shapeWithRects('<div><p><span>৩৫</span><span>৭</span></p></div>', {
            '৩৫': [10, 10, 60, 40],
            '৭': [10, 60, 30, 40],
        });

        expect(browserKeepWord(broken, slide)).toBe(true);

        for (const element of [broken, ...Array.from(broken.querySelectorAll('*'))] as HTMLElement[]) {
            expect(element.style.getPropertyValue('white-space')).toBe('nowrap');
            expect(element.style.getPropertyPriority('white-space')).toBe('important');
            expect(element.style.getPropertyValue('overflow-wrap')).toBe('normal');
        }

        // One word on one line: nothing to keep.
        const whole = shapeWithRects('<div><span>৩৫</span><span>৭</span></div>', {
            '৩৫': [10, 10, 60, 40],
            '৭': [75, 10, 30, 40],
        });

        expect(browserKeepWord(whole, slide)).toBe(false);
        expect(whole.style.getPropertyValue('white-space')).toBe('');

        // Several words: the renderer's breaks between them are right.
        const words = shapeWithRects('<div><span>ক</span> <span>খ</span></div>', {
            ক: [10, 10, 20, 40],
            খ: [10, 60, 20, 40],
        });

        expect(browserKeepWord(words, slide)).toBe(false);
        expect(words.style.getPropertyValue('white-space')).toBe('');
        expect(browserKeepWord(shapeWithRects('<div> </div>', {}), slide)).toBe(false);
    });
});
