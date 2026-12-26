/**
 * The one door from the scene converter to `pptxDeck.ts` (owner decision O-10, bundle isolation §10.9):
 * `pptxDeck.ts` names the PowerPoint renderer and the rasteriser, so it may be reached only through `import()`
 * (or `import type`), never by a static import. The converter's files take its values from the module this
 * loader returns, and its types through `import type`.
 *
 * Tests replace the loader through `SceneConvertDeps.loadDeck`, or simply let it load the real module: nothing
 * in `pptxDeck.ts` touches the renderer or the rasteriser until a `PptxDeps` function of its own is called.
 */
import type * as PptxDeck from '../pptxDeck';
import { SceneConvertError } from './errors';

export type PptxDeckModule = typeof PptxDeck;
export type LoadDeck = () => Promise<PptxDeckModule>;

let loading: Promise<PptxDeckModule> | null = null;

/**
 * Loads `pptxDeck.ts` once. A failed load (a lost connection, a page left open through an update) is tried again
 * the next time, and says so in its own words, `SceneToolsUnavailable`: the file is not to blame.
 */
export const loadPptxDeck: LoadDeck = () => {
    loading ??= import('../pptxDeck').catch((): never => {
        loading = null;

        throw new SceneConvertError('SceneToolsUnavailable');
    });

    return loading;
};
