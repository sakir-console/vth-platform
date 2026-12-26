import { describe, expect, it, vi } from 'vitest';

import { loadPptxDeck } from '@/components/authoring/slides/scene/deck';

/**
 * `pptxDeck.ts` (the picture importer's module, which names the PowerPoint renderer) is loaded through import().
 * When that cannot be done (a lost connection, a Studio page left open through an update) the converter says so in
 * its own words, `SceneToolsUnavailable`, instead of calling the file unreadable; the next call tries again.
 */
const chunk = vi.hoisted(() => ({ broken: true, attempts: 0 }));

vi.mock('@/components/authoring/slides/pptxDeck', () => {
    chunk.attempts += 1;

    if (chunk.broken) {
        throw new TypeError('Failed to fetch dynamically imported module');
    }

    return { PPTX_MAX_BYTES: 30 * 1024 * 1024, openPptx: vi.fn() };
});

describe('the loader of pptxDeck.ts (O-16)', () => {
    it('says SceneToolsUnavailable when the module cannot be loaded, and tries again on the next call', async () => {
        await expect(loadPptxDeck()).rejects.toMatchObject({ kind: 'SceneToolsUnavailable', slide: null });
        expect(chunk.attempts).toBe(1);

        // The connection is back: nothing remembers the failure.
        chunk.broken = false;
        const module = await loadPptxDeck();

        expect(chunk.attempts).toBe(2);
        expect(module.PPTX_MAX_BYTES).toBe(30 * 1024 * 1024);
        expect(await loadPptxDeck()).toBe(module);
        expect(chunk.attempts).toBe(2);
    });
});
