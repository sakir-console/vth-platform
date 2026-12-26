/**
 * Turns a PowerPoint `.pptx` into an interactive SCENE in the author's browser (owner decision O-16; format and
 * rules: docs/interactive-slides.md; contract: components/slides/scene/types.ts). The server never sees the
 * `.pptx`; it receives pictures (through the existing private image pipeline) and the scene as plain data, and
 * the student player only follows that data. Nothing from the file is kept or sent anywhere.
 *
 * This is the converter's front door. It reuses the picture importer's pieces: `openPptx` (size limit, ZIP
 * limits, lazy media, external relationships removed, colours normalised), `sanitizeSlideDom`, the Hind
 * Siliguri font mapping, the html-to-image rasteriser, the 20-second limit per slide and cancellation
 * (`pptxDeck.ts`, reached only through `import()` as the bundle rules demand: `deck.ts`; and `draw.ts`), and
 * the text reader's limits (`parts.ts`). What is new:
 *
 * - the slide order and which slides are kept: every slide that is not hidden, and every hidden slide that
 *   something links to (followed through links from kept slides);
 * - reading each kept slide's XML for timing, links and descriptions (`slideXml.ts`) and building its scene
 *   slide from that and from the drawn slide (`build.ts`);
 * - the jump graph: slide links, and PowerPoint's own "next / previous / first / last / last viewed / end show".
 *
 * Every dependency that needs a browser (renderer, rasteriser, fonts, layout measuring, canvases, hashing) is
 * injected through `SceneConvertDeps`, like `PptxDeps` in pptxDeck.ts, so the tests need no browser.
 */
import {
    type ConversionNote,
    resolveSceneMedia,
    SCENE_LIMITS,
    SCENE_VERSION,
    type Scene,
    type SceneConversion,
    type SceneJump,
    type SceneSlide,
} from '@/components/slides/scene/types';

import type { OpenedPptx, PptxDeckError } from '../pptxDeck';
import { isLegacyPpt, type PptxSlideInfo, resolvePart } from '../pptxPackage';
import { type BuildContext, buildSlide, type LinkOutcome, NoteSink, PictureStore } from './build';
import { type LoadDeck, loadPptxDeck, type PptxDeckModule } from './deck';
import { drawSlide, type DrawDeps } from './draw';
import { SceneConvertError, type SceneConvertErrorKind } from './errors';
import { fitSceneSize, minLayerSide } from './geometry';
import { hashBlob } from './hash';
import { browserCrop, browserKeepWord, browserLocateRuns, browserMeasure, browserPictureSize } from './measure';
import type { SceneFallbackTexts } from './model';
import { Parts, type PartRelationship } from './parts';
import { parseSlideXml, type ParsedSlide, type SlideLink } from './slideXml';

export { SceneConvertError } from './errors';
export type { SceneConvertErrorKind } from './errors';
export type { SceneFallbackTexts } from './model';

export interface SceneConvertOptions {
    /**
     * The words used where a deck gives none (a button with no text, a slide with no text), in the language of the
     * scene: the Studio passes its own i18n strings. Nothing the converter writes is fixed in one language.
     */
    texts: SceneFallbackTexts;
    /** Stops the conversion at its next step; it then fails with `SceneCancelled`. */
    signal?: AbortSignal;
    /**
     * Called as the conversion moves on: once with `reading` (and `slide` 0) while the file is opened, then once
     * per kept slide as it is drawn (`slide` counts the kept slides from 1), then once with `finishing`.
     * `total` is the number of kept slides (0 until the file has been read).
     */
    onProgress?: (progress: { slide: number; total: number; step: 'reading' | 'drawing' | 'finishing' }) => void;
}

export interface SceneConvertDeps extends DrawDeps {
    /** SHA-256 (hex) of a picture's bytes, so identical pictures are made once. */
    hash: (blob: Blob) => Promise<string>;
    /** Gives the page back for a moment between slides, so the author's Stop can run. */
    yieldToPage: () => Promise<void>;
    /** Loads `pptxDeck.ts` (default: its dynamic import, deck.ts); tests may replace it. */
    loadDeck?: LoadDeck;
}

/** The browser's own parts: the picture importer's (`browserDeps`) and this converter's. */
export function browserSceneDeps(deck: PptxDeckModule): SceneConvertDeps {
    return {
        ...deck.browserDeps,
        measure: browserMeasure,
        locateRuns: browserLocateRuns,
        crop: browserCrop,
        keepWord: browserKeepWord,
        pictureSize: browserPictureSize,
        hash: hashBlob,
        yieldToPage: () => new Promise((resolve) => setTimeout(resolve, 0)),
        loadDeck: () => Promise.resolve(deck),
    };
}

/** Maps what the picture importer's pieces throw to the converter's own refusals. */
function refusalOf(error: unknown, slide: number | null, deck: PptxDeckModule | null): SceneConvertError {
    if (error instanceof SceneConvertError) {
        return error;
    }

    if (deck !== null && error instanceof deck.PptxDeckError) {
        const kinds: Record<PptxDeckError['kind'], SceneConvertErrorKind> = {
            PptxNotPptx: 'SceneNotPptx',
            PptxLegacy: 'SceneLegacy',
            PptxTooLarge: 'SceneTooLarge',
            PptxUnreadable: 'SceneUnreadable',
            PptxNoSlides: 'SceneNoSlides',
            PptxSlideTimeout: 'SceneSlideFailed',
            PptxSlideFailed: 'SceneSlideFailed',
            PptxCancelled: 'SceneCancelled',
        };
        const kind = kinds[error.kind];

        return new SceneConvertError(kind, kind === 'SceneSlideFailed' ? (error.slide ?? slide) : null);
    }

    return new SceneConvertError(slide === null ? 'SceneUnreadable' : 'SceneSlideFailed', slide);
}

/** A macro-enabled presentation (`.pptm`, `.potm`, `.ppsm`): a VBA project, or a macro content type. */
async function isMacroDeck(bytes: Uint8Array, deps: SceneConvertDeps): Promise<boolean> {
    try {
        const parts = new Parts(bytes, deps.inflateRaw);

        if (parts.names().some((name) => /vbaProject\.bin$/i.test(name))) {
            return true;
        }

        return /macroEnabled/i.test((await parts.read('[Content_Types].xml')) ?? '');
    } catch {
        // Not a package we can read: `openPptx` says why.
        return false;
    }
}

interface SlideSource {
    info: PptxSlideInfo;
    parsed: ParsedSlide;
    relationships: Map<string, PartRelationship>;
}

/** PowerPoint's jump names. A Map: a name from the file ("constructor") must not find anything inherited. */
const RELATIVE_JUMPS = new Map<string, 'next' | 'previous' | 'first' | 'last' | 'back' | 'end'>([
    ['nextslide', 'next'],
    ['previousslide', 'previous'],
    ['firstslide', 'first'],
    ['lastslide', 'last'],
    ['lastslideviewed', 'back'],
    ['endshow', 'end'],
]);

/** Link actions that would run a program, open a file or another presentation, run a macro or an embedded object. */
const PROGRAM_ACTIONS = new Set(['program', 'macro', 'hlinkfile', 'hlinkpres', 'ole']);

/** The slide a link goes to by relationship (`hlinksldjump`, or a slide relationship with no action), or null. */
function slideTargetOf(link: SlideLink, source: SlideSource, numberByPath: ReadonlyMap<string, number>): number | null {
    const relationship = source.relationships.get(link.rId);

    if (relationship === undefined || relationship.external || !/\/slide$/i.test(relationship.type)) {
        return null;
    }

    return numberByPath.get(resolvePart(source.info.path, relationship.target).toLowerCase()) ?? null;
}

const isSlideJump = (link: SlideLink) => link.action === '' || /^ppaction:\/\/hlinksldjump/i.test(link.action);

export async function convertPptxToScene(
    data: ArrayBuffer,
    options: SceneConvertOptions,
    deps?: SceneConvertDeps,
): Promise<SceneConversion> {
    const { signal, onProgress, texts } = options;
    const progress = (slide: number, total: number, step: 'reading' | 'drawing' | 'finishing') =>
        onProgress?.({ slide, total, step });
    const stillWanted = () => {
        if (signal?.aborted) {
            throw new SceneConvertError('SceneCancelled');
        }
    };
    let opened: OpenedPptx | null = null;
    let current: number | null = null;
    let deck: PptxDeckModule | null = null;

    try {
        stillWanted();

        // The picture importer's module is loaded on demand (it names the renderer and the rasteriser).
        deck = await (deps?.loadDeck ?? loadPptxDeck)();
        stillWanted();
        const use: SceneConvertDeps = deps ?? browserSceneDeps(deck);

        if (data.byteLength > deck.PPTX_MAX_BYTES) {
            throw new SceneConvertError('SceneTooLarge');
        }

        if (isLegacyPpt(data)) {
            throw new SceneConvertError('SceneLegacy');
        }

        const bytes = new Uint8Array(data);

        if (await isMacroDeck(bytes, use)) {
            throw new SceneConvertError('SceneMacro');
        }

        progress(0, 0, 'reading');
        opened = await deck.openPptx(data, use, signal);
        stillWanted();

        const parts = new Parts(bytes, use.inflateRaw);
        const sources = new Map<number, SlideSource>();
        const numberByPath = new Map(opened.slides.map((slide) => [slide.path.toLowerCase(), slide.number]));

        for (const info of opened.slides) {
            stillWanted();
            const xml = await parts.read(info.path);

            if (xml === null) {
                throw new SceneConvertError('SceneUnreadable');
            }

            sources.set(info.number, {
                info,
                parsed: parseSlideXml(xml),
                relationships: await parts.relationships(info.path),
            });
            await use.yieldToPage();
        }

        // Which slides are kept: the visible ones, and the hidden ones that a kept slide links to.
        const kept = new Set(opened.visible.map((slide) => slide.number));
        const reachedFrom = new Map<number, number>();
        const queue = [...kept];

        for (let number = queue.shift(); number !== undefined; number = queue.shift()) {
            const source = sources.get(number)!;

            for (const link of source.parsed.links) {
                const target = isSlideJump(link) ? slideTargetOf(link, source, numberByPath) : null;

                if (target !== null && !kept.has(target)) {
                    kept.add(target);
                    reachedFrom.set(target, number);
                    queue.push(target);
                }
            }
        }

        const order = [...kept].sort((a, b) => a - b);
        const visible = order.filter((number) => !sources.get(number)!.info.hidden);

        if (order.length === 0) {
            throw new SceneConvertError('SceneNoSlides');
        }

        if (order.length > SCENE_LIMITS.slides) {
            throw new SceneConvertError('SceneTooMany');
        }

        const size = fitSceneSize(opened.width, opened.height);

        if (size === null) {
            throw new SceneConvertError('SceneUnreadable');
        }

        const keyOf = (number: number) => `s${number}`;
        /** Where a click anywhere on a slide goes on: the next visible slide kept, or the end of the scene. */
        const nextJump = (number: number): SceneJump => {
            const target = visible.find((candidate) => candidate > number);

            return target === undefined ? { end: true } : { to: keyOf(target) };
        };
        const numberOfKey = (key: string) => {
            const number = Number(key.slice(1));

            return order.includes(number) ? number : null;
        };
        const notes = new NoteSink();
        const picture = deck.pictureSize(opened.width, opened.height);
        const cx: BuildContext = {
            size: { w: size.w, h: size.h },
            notes,
            pictures: new PictureStore(use.hash),
            texts,
            // Canvas pixels per scene pixel is `ratio / scale`.
            minLayerSide: minLayerSide(picture.ratio / size.scale),
        };

        for (const number of order) {
            const from = reachedFrom.get(number);

            if (from !== undefined) {
                notes.add(number, 'info', 'hidden_slide_kept', `the slide is hidden, and slide ${from} links to it`);
            }

            // `openPptx` took the pictures that are linked from the internet out of the slide (they are never
            // fetched, and the renderer would draw its own English "Image not found" box in their place): the author
            // is told, once per slide, how many (its own, its layout's and its master's).
            const outside = opened.outsidePictures.get(sources.get(number)!.info.path) ?? 0;

            if (outside > 0) {
                notes.add(
                    number,
                    'warning',
                    'picture_external',
                    `${outside} ${outside === 1 ? 'picture is' : 'pictures are'} linked from the internet instead of saved inside the file, so ${outside === 1 ? 'it is' : 'they are'} left out`,
                );
            }
        }

        /** PowerPoint's "next / previous / first / last slide": the visible slides only, as in a slide show. */
        const relativeJump = (name: 'next' | 'previous' | 'first' | 'last', number: number): SceneJump => {
            const position = order.indexOf(number);

            if (name === 'next' || name === 'previous') {
                const target =
                    name === 'next'
                        ? visible.find((candidate) => candidate > number)
                        : [...visible].reverse().find((candidate) => candidate < number);

                if (target === undefined) {
                    // After the last slide the show ends; before the first there is nowhere to go.
                    return name === 'next' ? { end: true } : { rel: 'previous' };
                }

                return order[position + (name === 'next' ? 1 : -1)] === target ? { rel: name } : { to: keyOf(target) };
            }

            const target = name === 'first' ? visible[0]! : visible.at(-1)!;

            return order[name === 'first' ? 0 : order.length - 1] === target ? { rel: name } : { to: keyOf(target) };
        };

        const resolveFor =
            (source: SlideSource) =>
            (link: SlideLink): LinkOutcome => {
                const action = link.action;
                const relationship = source.relationships.get(link.rId);
                const jump = /^ppaction:\/\/hlinkshowjump\?jump=([a-z]+)/i.exec(action)?.[1]?.toLowerCase();

                if (jump !== undefined) {
                    const kind = RELATIVE_JUMPS.get(jump);

                    if (kind === undefined) {
                        return { kind: 'unknown', action: `hlinkshowjump?jump=${jump}` };
                    }

                    if (kind === 'back') {
                        return { kind: 'jump', jump: { rel: 'back' } };
                    }

                    return {
                        kind: 'jump',
                        jump: kind === 'end' ? { end: true } : relativeJump(kind, source.info.number),
                    };
                }

                if (/^ppaction:\/\/noaction/i.test(action)) {
                    return { kind: 'none' };
                }

                const name = /^ppaction:\/\/([a-z]+)/i.exec(action)?.[1]?.toLowerCase();

                if (name !== undefined && PROGRAM_ACTIONS.has(name)) {
                    return { kind: 'program' };
                }

                if (isSlideJump(link)) {
                    if (link.rId === '' || relationship === undefined) {
                        return { kind: 'unresolved', why: 'the link names no target slide' };
                    }

                    if (relationship.external) {
                        return { kind: 'external' };
                    }

                    const target = slideTargetOf(link, source, numberByPath);

                    return target === null
                        ? { kind: 'unresolved', why: 'the slide it links to is not in the file' }
                        : { kind: 'jump', jump: { to: keyOf(target) } };
                }

                if (relationship?.external) {
                    return { kind: 'external' };
                }

                return { kind: 'unknown', action: name ?? action };
            };

        progress(0, order.length, 'reading');

        const slides: SceneSlide[] = [];

        for (const [index, number] of order.entries()) {
            stillWanted();
            progress(index + 1, order.length, 'drawing');
            await use.yieldToPage();
            stillWanted();
            current = number;
            const source = sources.get(number)!;

            // PowerPoint draws a link in the text's own colour when the deck says so (`hlinkClr val="tx"`); the
            // renderer paints links in the theme's link colour only when it is told it may navigate.
            const linkColour =
                source.parsed.links.length > 0 && source.parsed.links.every((link) => link.colourFromText)
                    ? 'text'
                    : 'theme';

            slides.push(
                await drawSlide(
                    deck,
                    opened,
                    source.info,
                    use,
                    size.scale,
                    signal,
                    (drawing) =>
                        buildSlide(
                            {
                                number,
                                key: keyOf(number),
                                info: source.info,
                                parsed: source.parsed,
                                drawing,
                                resolve: resolveFor(source),
                                slideNumberOfKey: numberOfKey,
                                nextJump: nextJump(number),
                            },
                            cx,
                        ),
                    { linkColour },
                ),
            );

            if (cx.pictures.images.length > SCENE_LIMITS.media) {
                throw new SceneConvertError('SceneTooManyPictures', number);
            }
        }

        current = null;
        progress(order.length, order.length, 'finishing');

        const draft: Scene = {
            v: SCENE_VERSION,
            size: { w: size.w, h: size.h },
            start: keyOf(visible[0]!),
            slides,
        };

        // The scene as it will be stored: every picture reference becomes a 26-character media id.
        const placeholder = '0'.repeat(26);
        const final = resolveSceneMedia(draft, new Map(cx.pictures.images.map((image) => [image.id, placeholder])));

        if (new TextEncoder().encode(JSON.stringify(final)).length > SCENE_LIMITS.jsonBytes) {
            throw new SceneConvertError('SceneTooLarge');
        }

        const conversion: SceneConversion = {
            draft,
            images: cx.pictures.images,
            notes: notes.list as ConversionNote[],
        };

        return conversion;
    } catch (error) {
        throw refusalOf(error, current, deck);
    } finally {
        opened?.close();
    }
}
