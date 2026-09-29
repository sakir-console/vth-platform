import { describe, expect, it, vi } from 'vitest';

/**
 * The only loader of pdf.js (D-197, §10.9): it imports the package lazily and points its worker at the local
 * build asset from `?url`, so the worker is fetched from the application's own origin. The package is mocked:
 * tests never load the real pdf.js.
 */
vi.mock('pdfjs-dist', () => ({ GlobalWorkerOptions: { workerSrc: '' }, getDocument: vi.fn() }));
vi.mock('pdfjs-dist/build/pdf.worker.min.mjs?url', () => ({ default: '/build/assets/pdf.worker.min-test.mjs' }));

describe('loadPdfjs', () => {
    it('sets GlobalWorkerOptions.workerSrc to the local worker URL and returns the module', async () => {
        const { loadPdfjs } = await import('@/components/authoring/slides/pdfDeck');
        const pdfjs = await import('pdfjs-dist');

        const api = await loadPdfjs();

        expect(api.GlobalWorkerOptions.workerSrc).toBe('/build/assets/pdf.worker.min-test.mjs');
        expect(api.getDocument).toBe(pdfjs.getDocument);
    });
});
