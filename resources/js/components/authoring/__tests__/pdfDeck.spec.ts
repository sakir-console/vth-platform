import { afterEach, describe, expect, it, vi } from 'vitest';

import { slideCap } from '@/components/authoring/draft';
import {
    DOCUMENT_OPTIONS,
    JPEG_QUALITY,
    openPdf,
    PAGE_TIMEOUT_MS,
    pageLimit,
    pageText,
    type PdfCanvas,
    type PdfDocument,
    type PdfjsApi,
    type PdfPage,
    PdfPageTimeout,
    renderPages,
} from '@/components/authoring/slides/pdfDeck';

interface FakeOptions {
    numPages?: number;
    password?: boolean;
    /** Pages whose rendering never finishes. */
    hang?: number[];
}

/** A pdf.js stand-in: a letter-size document (612 × 792 points) whose calls are recorded in order. */
function fakePdfjs(options: FakeOptions = {}) {
    const order: string[] = [];
    const renders: { page: number; parameters: Parameters<PdfPage['render']>[0]; cancel: ReturnType<typeof vi.fn> }[] =
        [];

    const page = (number: number): PdfPage => ({
        getViewport: ({ scale }) => ({ width: 612 * scale, height: 792 * scale }),
        render(parameters) {
            order.push(`render ${number}`);
            const cancel = vi.fn();
            renders.push({ page: number, parameters, cancel });

            return {
                promise: options.hang?.includes(number) ? new Promise<void>(() => undefined) : Promise.resolve(),
                cancel,
            };
        },
        getTextContent: async () => ({
            items: [{ str: 'Test page' }, { str: `\u0007${number}` }, { hasEOL: true }],
        }),
    });

    const document: PdfDocument = {
        get numPages() {
            order.push('numPages');

            return options.numPages ?? 3;
        },
        getPage: vi.fn(async (number: number) => {
            order.push(`getPage ${number}`);

            return page(number);
        }),
    };

    let reject: (reason: unknown) => void = () => undefined;
    const task = {
        promise: new Promise<PdfDocument>((resolve, fail) => {
            reject = fail;

            if (!options.password) {
                resolve(document);
            }
        }),
        onPassword: null as ((...args: unknown[]) => void) | null,
        destroy: vi.fn(async () => reject(new Error('Worker was destroyed'))),
    };

    const getDocument = vi.fn(() => {
        if (options.password) {
            // pdf.js asks through onPassword once it finds the document encrypted.
            queueMicrotask(() => task.onPassword?.(() => undefined, 1));
        }

        return task;
    });
    const api: PdfjsApi = { getDocument, GlobalWorkerOptions: { workerSrc: '' } };

    return { api, getDocument, task, document, order, renders, loadPdfjs: vi.fn(async () => api) };
}

/** A canvas stand-in (jsdom has none): records its size, fill style and the exported blob's type and quality. */
function fakeCanvas() {
    const made: { width: number; height: number; fills: string[]; blob?: { type: string; quality: number } }[] = [];
    const createCanvas = (width: number, height: number): PdfCanvas => {
        const record: (typeof made)[number] = { width, height, fills: [] };
        made.push(record);
        const context = {
            fillStyle: '',
            fillRect: vi.fn(function (this: { fillStyle: string }) {
                record.fills.push(this.fillStyle);
            }),
        };

        return {
            width,
            height,
            getContext: () => context,
            toBlob(callback: (blob: Blob | null) => void, type: string, quality: number) {
                record.blob = { type, quality };
                callback(new Blob([new Uint8Array([0xff, 0xd8, 0xff])], { type }));
            },
        } as unknown as PdfCanvas;
    };

    return { made, createCanvas };
}

const bytes = () => new Uint8Array([0x25, 0x50, 0x44, 0x46]).buffer as ArrayBuffer;

describe('pdfDeck (§5.10)', () => {
    afterEach(() => {
        vi.useRealTimers();
    });

    it('opens the PDF with exactly the pinned options and no URL option, then reads the page count', async () => {
        const pdfjs = fakePdfjs({ numPages: 3 });

        const opened = await openPdf(bytes(), { loadPdfjs: pdfjs.loadPdfjs });

        expect(opened.numPages).toBe(3);
        expect(pdfjs.getDocument).toHaveBeenCalledTimes(1);
        const [parameters] = pdfjs.getDocument.mock.calls[0] as unknown as [Record<string, unknown>];
        expect(parameters).toEqual({
            data: expect.any(Uint8Array),
            isEvalSupported: false,
            enableXfa: false,
            useSystemFonts: true,
            maxImageSize: 16_777_216,
            canvasMaxAreaInBytes: 67_108_864,
            disableAutoFetch: true,
        });
        expect(Object.keys(parameters).sort()).toEqual(['data', ...Object.keys(DOCUMENT_OPTIONS)].sort());
        for (const key of ['cMapUrl', 'standardFontDataUrl', 'wasmUrl', 'url', 'enableScripting']) {
            expect(parameters).not.toHaveProperty(key);
        }
        // The page count is known before any page is rendered.
        expect(pdfjs.order).toEqual(['numPages']);
    });

    it('closes the PDF through its loading task (pdf.js 6 documents have no destroy), and never rejects', async () => {
        const pdfjs = fakePdfjs({ numPages: 3 });
        const opened = await openPdf(bytes(), { loadPdfjs: pdfjs.loadPdfjs });
        expect(opened.document).not.toHaveProperty('destroy');

        await expect(opened.close()).resolves.toBeUndefined();
        expect(pdfjs.task.destroy).toHaveBeenCalledTimes(1);
        pdfjs.task.destroy.mockRejectedValueOnce(new Error('Worker was destroyed'));
        await expect(opened.close()).resolves.toBeUndefined();
    });

    it('refuses a password-protected PDF by destroying the task, never unlocking it', async () => {
        const pdfjs = fakePdfjs({ password: true });

        await expect(openPdf(bytes(), { loadPdfjs: pdfjs.loadPdfjs })).rejects.toMatchObject({ name: 'PdfEncrypted' });
        expect(pdfjs.task.destroy).toHaveBeenCalledTimes(1);
    });

    it('refuses a PDF over 20 MB before loading pdf.js', async () => {
        const pdfjs = fakePdfjs();

        await expect(
            openPdf(new ArrayBuffer(20 * 1024 * 1024 + 1), { loadPdfjs: pdfjs.loadPdfjs }),
        ).rejects.toMatchObject({
            name: 'PdfTooLarge',
        });
        expect(pdfjs.loadPdfjs).not.toHaveBeenCalled();
    });

    it('draws each page only with page.render on a white canvas whose longer side is 1280 px, as JPEG 0.9', async () => {
        const pdfjs = fakePdfjs({ numPages: 3 });
        const canvas = fakeCanvas();
        const progress: number[] = [];

        const pages = await renderPages(
            pdfjs.document,
            { first: 1, last: 3 },
            { createCanvas: canvas.createCanvas },
            (done) => progress.push(done),
        );

        expect(pages.map((page) => page.page)).toEqual([1, 2, 3]);
        expect(progress).toEqual([1, 2, 3]);
        expect(canvas.made).toHaveLength(3);
        expect(canvas.made[0]).toMatchObject({ width: 989, height: 1280, fills: ['#ffffff'] });
        expect(
            canvas.made.every((made) => made.blob?.type === 'image/jpeg' && made.blob.quality === JPEG_QUALITY),
        ).toBe(true);
        expect(JPEG_QUALITY).toBe(0.9);
        expect(pages[0]!.blob.type).toBe('image/jpeg');
        expect(pdfjs.renders).toHaveLength(3);
        expect(pdfjs.renders[0]!.parameters).toMatchObject({
            canvas: null,
            background: '#ffffff',
            annotationMode: 0,
            viewport: { width: expect.closeTo(989.09, 2), height: 1280 },
        });
        expect(pdfjs.order).toEqual(['getPage 1', 'render 1', 'getPage 2', 'render 2', 'getPage 3', 'render 3']);
    });

    it('cancels a page still rendering after 15 seconds and refuses it with PdfPageTimeout', async () => {
        vi.useFakeTimers();
        const pdfjs = fakePdfjs({ numPages: 3, hang: [2] });
        const canvas = fakeCanvas();

        const result = renderPages(pdfjs.document, { first: 1, last: 3 }, { createCanvas: canvas.createCanvas });
        const settled = result.catch((error: unknown) => error);
        await vi.advanceTimersByTimeAsync(PAGE_TIMEOUT_MS - 1);
        expect(pdfjs.renders[1]!.cancel).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(1);

        const error = await settled;
        expect(error).toBeInstanceOf(PdfPageTimeout);
        expect(error).toMatchObject({ name: 'PdfPageTimeout', page: 2 });
        expect(pdfjs.renders[1]!.cancel).toHaveBeenCalledTimes(1);
        expect(pdfjs.order).not.toContain('render 3');
    });

    it('offers at most min(30, 30 − the variant slides, 60 − the version slides) pages', () => {
        expect(slideCap(25, 25)).toBe(5);
        expect(slideCap(0, 58)).toBe(2);
        expect(slideCap(0, 0)).toBe(30);
        expect(slideCap(30, 30)).toBe(0);
        expect(pageLimit(31, slideCap(0, 0))).toBe(30);
        expect(pageLimit(40, slideCap(25, 25))).toBe(5);
        expect(pageLimit(3, slideCap(0, 58))).toBe(2);
        expect(pageLimit(3, slideCap(0, 0))).toBe(3);
    });

    it("gives a page's own text, cleaned and at most 600 characters", async () => {
        const pdfjs = fakePdfjs();

        expect(await pageText(await pdfjs.document.getPage(2))).toBe('Test page 2');
        expect(
            await pageText({ getTextContent: async () => ({ items: [{ str: 'ক'.repeat(700) }, { str: 'শেষ' }] }) }),
        ).toHaveLength(600);
    });
});
