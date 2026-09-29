/**
 * Turns a PDF into picture slides in the author's browser (D-189, §5.10); the
 * server never sees the PDF, only one JPEG per page, which it checks like any
 * other picture. This is the only file that names `pdfjs-dist` (D-197), and
 * only `loadPdfjs` does: the package and its worker are imported lazily when
 * an author chooses a PDF, and the worker is a same-origin build asset. Every
 * other export takes its browser dependencies as arguments, so the tests
 * inject a fake pdf.js and a fake canvas.
 *
 * Safety: `isEvalSupported: false`, no XFA, no scripting, no annotation or
 * text layer (pages are drawn only by `page.render` into a canvas), bounded
 * image and canvas sizes, no font, CMap or WebAssembly URL (nothing is
 * fetched from anywhere else), a password-protected PDF refused and never
 * unlocked, and a 15-second limit per page.
 */

export const PDF_MAX_BYTES = 20 * 1024 * 1024;
export const PAGE_TIMEOUT_MS = 15_000;
/** Each page is rendered so that its longer side is 1280 px. */
export const PAGE_LONG_SIDE = 1280;
export const JPEG_QUALITY = 0.9;
/** The time on screen of every slide made from a PDF page. */
export const PDF_SLIDE_HOLD = 8;
/** The page's own text offered for its alt text is at most this long. */
export const PAGE_TEXT_MAX = 600;

/** The document options of §5.10, exactly. */
export const DOCUMENT_OPTIONS = {
    isEvalSupported: false,
    enableXfa: false,
    useSystemFonts: true,
    maxImageSize: 16_777_216,
    canvasMaxAreaInBytes: 67_108_864,
    disableAutoFetch: true,
} as const;

export interface PdfViewport {
    width: number;
    height: number;
}
export interface PdfRenderTask {
    promise: Promise<void>;
    cancel(): void;
}
export interface PdfPage {
    getViewport(options: { scale: number }): PdfViewport;
    render(parameters: {
        canvas: null;
        canvasContext: CanvasContext;
        viewport: PdfViewport;
        background: string;
        annotationMode: number;
    }): PdfRenderTask;
    getTextContent(): Promise<{ items: unknown[] }>;
    cleanup?(): void;
}
/** pdf.js 6 has no `PDFDocumentProxy.destroy()`: a document is released through its loading task (`OpenedPdf.close`). */
export interface PdfDocument {
    numPages: number;
    getPage(pageNumber: number): Promise<PdfPage>;
}
export interface PdfLoadingTask {
    promise: Promise<PdfDocument>;
    onPassword: ((...args: unknown[]) => void) | null;
    destroy(): Promise<void>;
}
/** The narrow part of pdf.js this file uses. */
export interface PdfjsApi {
    getDocument(parameters: { data: Uint8Array } & typeof DOCUMENT_OPTIONS): PdfLoadingTask;
    GlobalWorkerOptions: { workerSrc: string };
}

type CanvasContext = CanvasRenderingContext2D | OffscreenCanvasRenderingContext2D;
export type PdfCanvas = HTMLCanvasElement | OffscreenCanvas;

/** pdf.js's `AnnotationMode.DISABLE`: annotations are never drawn. */
const ANNOTATIONS_DISABLED = 0;

export type PdfErrorName = 'PdfTooLarge' | 'PdfEncrypted' | 'PdfUnreadable' | 'PdfPageTimeout' | 'PdfPageFailed';

/** A refusal the importer words through `authoring.slides.pdf.errors.*`. */
export class PdfDeckError extends Error {
    constructor(
        public readonly kind: PdfErrorName,
        public readonly page: number | null = null,
    ) {
        super(page === null ? kind : `${kind} (page ${page})`);
        this.name = kind;
    }
}

/** A page whose rendering did not finish within 15 seconds; it was cancelled. */
export class PdfPageTimeout extends PdfDeckError {
    constructor(page: number) {
        super('PdfPageTimeout', page);
    }
}

/** Imports pdf.js and points it at its locally built worker. The only function that names the package. */
export async function loadPdfjs(): Promise<PdfjsApi> {
    const [pdfjs, worker] = await Promise.all([
        import('pdfjs-dist'),
        import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
    ]);
    const api = pdfjs as unknown as PdfjsApi;
    api.GlobalWorkerOptions.workerSrc = worker.default;

    return api;
}

export interface OpenedPdf {
    document: PdfDocument;
    numPages: number;
    /** Releases the document and its worker (the loading task's `destroy()`); never rejects. */
    close(): Promise<void>;
}

/** Opens a PDF of at most 20 MB; its page count is read before anything is rendered. */
export async function openPdf(
    data: ArrayBuffer,
    deps: { loadPdfjs: () => Promise<PdfjsApi> } = { loadPdfjs },
): Promise<OpenedPdf> {
    if (data.byteLength > PDF_MAX_BYTES) {
        throw new PdfDeckError('PdfTooLarge');
    }

    const pdfjs = await deps.loadPdfjs();
    const task = pdfjs.getDocument({ data: new Uint8Array(data), ...DOCUMENT_OPTIONS });
    let passwordAsked = false;

    // A protected PDF is refused: the Studio never asks for, or tries, a password.
    task.onPassword = () => {
        passwordAsked = true;
        void task.destroy();
    };

    try {
        const document = await task.promise;
        const close = async (): Promise<void> => {
            try {
                await task.destroy();
            } catch {
                // Already released.
            }
        };

        return { document, numPages: document.numPages, close };
    } catch {
        throw new PdfDeckError(passwordAsked ? 'PdfEncrypted' : 'PdfUnreadable');
    }
}

/**
 * How many pages one import may take: `min(30, 30 − the variant's slides, 60 − the version's slides)`, and
 * never more than the PDF has.
 */
export function pageLimit(numPages: number, cap: number): number {
    return Math.max(0, Math.min(numPages, cap));
}

export interface PageRange {
    first: number;
    last: number;
}

export interface RenderedPage {
    page: number;
    width: number;
    height: number;
    blob: Blob;
}

export type CreateCanvas = (width: number, height: number) => PdfCanvas;

const browserCanvas: CreateCanvas = (width, height) => {
    const canvas = window.document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;

    return canvas;
};

function toJpeg(canvas: PdfCanvas): Promise<Blob> {
    if ('convertToBlob' in canvas) {
        return canvas.convertToBlob({ type: 'image/jpeg', quality: JPEG_QUALITY });
    }

    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) => (blob === null ? reject(new Error('toBlob')) : resolve(blob)),
            'image/jpeg',
            JPEG_QUALITY,
        );
    });
}

/** Waits for a page's rendering for at most 15 seconds, then cancels it and refuses the page. */
function withinTime(task: PdfRenderTask, page: number): Promise<void> {
    return new Promise<void>((resolve, reject) => {
        const timer = setTimeout(() => {
            task.cancel();
            reject(new PdfPageTimeout(page));
        }, PAGE_TIMEOUT_MS);

        task.promise.then(
            () => {
                clearTimeout(timer);
                resolve();
            },
            () => {
                clearTimeout(timer);
                reject(new PdfDeckError('PdfPageFailed', page));
            },
        );
    });
}

/** Renders one page onto a white canvas whose longer side is 1280 px and exports it as a JPEG. */
export async function renderPage(
    document: PdfDocument,
    pageNumber: number,
    deps: { createCanvas: CreateCanvas } = { createCanvas: browserCanvas },
): Promise<RenderedPage> {
    const page = await document.getPage(pageNumber);
    const natural = page.getViewport({ scale: 1 });
    const scale = PAGE_LONG_SIDE / Math.max(natural.width, natural.height);
    const viewport = page.getViewport({ scale });
    const width = Math.max(1, Math.round(viewport.width));
    const height = Math.max(1, Math.round(viewport.height));
    const canvas = deps.createCanvas(width, height);
    const context = canvas.getContext('2d') as CanvasContext | null;

    if (context === null) {
        throw new PdfDeckError('PdfPageFailed', pageNumber);
    }

    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, width, height);

    try {
        await withinTime(
            page.render({
                canvas: null,
                canvasContext: context,
                viewport,
                background: '#ffffff',
                annotationMode: ANNOTATIONS_DISABLED,
            }),
            pageNumber,
        );
    } finally {
        page.cleanup?.();
    }

    return { page: pageNumber, width, height, blob: await toJpeg(canvas) };
}

/** Renders the pages of a range, one after another, reporting progress. */
export async function renderPages(
    document: PdfDocument,
    range: PageRange,
    deps: { createCanvas: CreateCanvas } = { createCanvas: browserCanvas },
    onPage: (done: number, total: number) => void = () => undefined,
): Promise<RenderedPage[]> {
    const pages: RenderedPage[] = [];
    const total = range.last - range.first + 1;

    for (let number = range.first; number <= range.last; number++) {
        pages.push(await renderPage(document, number, deps));
        onPage(pages.length, total);
    }

    return pages;
}

/**
 * A page's own text, cleaned and at most 600 characters, offered for its alt text. Nothing is pre-filled:
 * many Bangla PDFs use legacy font encodings whose extracted text is not Bangla, so the author checks it.
 */
export async function pageText(page: Pick<PdfPage, 'getTextContent'>): Promise<string> {
    const content = await page.getTextContent();
    const text = content.items
        .map((item) =>
            typeof item === 'object' && item !== null && typeof (item as { str?: unknown }).str === 'string'
                ? (item as { str: string }).str
                : '',
        )
        .join(' ')
        // Control characters go; format characters stay (Bangla needs the zero-width joiners).
        .replace(/\p{Cc}/gu, ' ')
        .replace(/\s+/gu, ' ')
        .trim();

    return [...text].slice(0, PAGE_TEXT_MAX).join('').trim();
}
