import { describe, expect, it, vi } from 'vitest';

/**
 * The only loaders of the PowerPoint renderer and the rasteriser (O-10): each imports its package lazily and
 * returns it. The packages are mocked: tests never load the real ones.
 */
vi.mock('@aiden0z/pptx-renderer', () => ({
    RECOMMENDED_ZIP_LIMITS: { maxEntries: 4000 },
    parseZipLazyMedia: vi.fn(),
    buildPresentation: vi.fn(),
    renderSlide: vi.fn(),
}));
vi.mock('html-to-image', () => ({ toCanvas: vi.fn() }));

describe('pptxDeck loaders', () => {
    it('import the renderer and html-to-image only when called', async () => {
        const { loadHtmlToImage, loadPptxRenderer } = await import('@/components/authoring/slides/pptxDeck');
        const renderer = await import('@aiden0z/pptx-renderer');
        const rasterizer = await import('html-to-image');

        const api = await loadPptxRenderer();
        const raster = await loadHtmlToImage();

        expect(api.RECOMMENDED_ZIP_LIMITS).toEqual({ maxEntries: 4000 });
        expect(api.renderSlide).toBe(renderer.renderSlide);
        expect(raster.toCanvas).toBe(rasterizer.toCanvas);
    });
});
