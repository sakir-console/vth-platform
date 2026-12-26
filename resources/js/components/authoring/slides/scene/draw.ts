/**
 * Draws one slide for the scene converter (owner decision O-16), exactly as the picture importer does
 * (`renderSlide` in pptxDeck.ts: the renderer draws it, `sanitizeSlideDom` makes it inert, it lives only inside a
 * closed shadow root of an off-screen, inert host, its pictures are inlined as `data:` URLs, the 20-second
 * limit applies to the whole slide), and then lets the builder measure its shapes and photograph it: once
 * without the shapes PowerPoint animates (the base), and once per such shape alone on a transparent background
 * (its layer).
 *
 * Shapes are found through the renderer's own mapping, verified here: the slide's shapes are the last
 * `nodes.length` children of the slide element, in order (`slide.nodes[i]` is the child at
 * `children.length - nodes.length + i`). Should that not hold (a renderer upgrade), they are looked up by their
 * boxes instead, and a shape that cannot be found is left out with a note, never guessed.
 *
 * Photographing is fast because everything the picture does not need is taken out of the slide for the moment
 * (html-to-image copies and styles every node it draws), and put back afterwards in its place.
 *
 * Two guards protect the author's browser and the child's picture: a picture inside the deck that declares more
 * than `PICTURE_MAX_PIXELS` is refused before it is decoded (a small file can declare a huge image), and a shape the
 * renderer could only draw as its error box is marked, so the builder leaves it out.
 */
import type { SceneRect } from '@/components/slides/scene/types';

import type {
    OpenedPptx,
    PptxDeps,
    RasterOptions,
    RenderOptions,
    RendererSlide,
    RendererSlideHandle,
} from '../pptxDeck';
import type { PptxSlideInfo } from '../pptxPackage';
import type { PptxDeckModule } from './deck';
import { SceneConvertError } from './errors';
import { PICTURE_MIN_SIDE } from './geometry';
import type { Crop, KeepWord, LocateRuns, Measure, PictureSize } from './measure';
import type { DrawnNode, NodeMetrics, Picture, SlideCapture, SlideDrawing } from './model';

/** What drawing a slide needs besides the renderer's own parts. */
export interface DrawDeps extends PptxDeps {
    measure: Measure;
    locateRuns: LocateRuns;
    crop: Crop;
    /** Keeps a single word on one line before the shapes are measured (the browser's own; tests need none). */
    keepWord?: KeepWord;
    /** Reads the size of a picture whose header this file cannot read, as the browser does (tests need none). */
    pictureSize?: PictureSize;
}

export interface DrawSettings {
    /**
     * How the deck wants linked text coloured: `theme` (the theme's link colour, underlined: the renderer's way when
     * it may navigate) or `text` (the text's own colour, `hlinkClr val="tx"`).
     */
    linkColour: 'theme' | 'text';
}

/** A picture inside a deck may declare at most this many pixels (a phone's 50-megapixel photograph passes). */
export const PICTURE_MAX_PIXELS = 64_000_000;

/** A flat slide (text and plain colours) is kept as a PNG when it stays under this size; a photograph goes as JPEG. */
export const BASE_PNG_FLAT_BYTES = 300 * 1024;
export const BASE_JPEG_QUALITY = 0.92;
/** A picture that exceeds the limit below is taken again at these fractions of the normal pixel ratio. */
const LAYER_RETRY_FACTORS = [1, 0.7, 0.5] as const;
/**
 * The server turns a PNG into a lossless WebP and refuses one above 3 MB (`image_output_max_bytes`). A lossless WebP
 * is about as large as the PNG it comes from at worst (noise), so a PNG up to this size always passes; a larger one
 * is taken again at a lower pixel ratio. The picture importer's 5 MB (`PNG_MAX_BYTES`) is only the size the upload
 * takes in.
 */
export const PNG_SAFE_BYTES = 2.5 * 1024 * 1024;
/** The mapping from the model to the drawing holds when at least this share of shapes lies where the model says. */
const MAPPING_SHARE = 0.6;
/** A shape and its drawn box overlap by at least this share of the smaller one to be the same shape. */
const SAME_SHAPE = 0.5;
/** A shape whose drawn box overlaps its model box by less than this is left out, even when the mapping holds. */
const SOMEWHERE_ELSE = 0.1;

interface ModelNode {
    id?: string | number;
    name?: string;
    nodeType?: string;
    position?: { x: number; y: number };
    size?: { w: number; h: number };
    /** Degrees, clockwise. */
    rotation?: number;
}

/**
 * The box a shape of the model fills once drawn: its own box, or for a turned shape the box around the turned one
 * (the browser reports a turned element by its bounding box, so a 90 degree turn swaps width and height).
 */
export function modelBox(node: ModelNode): SceneRect | null {
    if (node.position === undefined || node.size === undefined) {
        return null;
    }

    const { x, y } = node.position;
    const { w, h } = node.size;
    const turn = ((node.rotation ?? 0) * Math.PI) / 180;

    if (!Number.isFinite(turn) || turn === 0) {
        return { x, y, w, h };
    }

    const cos = Math.abs(Math.cos(turn));
    const sin = Math.abs(Math.sin(turn));
    const around = { w: w * cos + h * sin, h: w * sin + h * cos };

    return { x: x + w / 2 - around.w / 2, y: y + h / 2 - around.h / 2, ...around };
}

/** The pixel size a PNG, JPEG, GIF or WebP data URL declares in its header, or null when it cannot be told. */
export function declaredSize(dataUrl: string): { width: number; height: number } | null {
    const comma = dataUrl.indexOf(',');

    if (comma < 0 || !/;base64$/i.test(dataUrl.slice(0, comma))) {
        return null;
    }

    const body = dataUrl.slice(comma + 1);
    const bytesOf = (count: number): Uint8Array => {
        try {
            const text = atob(body.slice(0, Math.ceil(count / 3) * 4));

            return Uint8Array.from(text, (character) => character.charCodeAt(0));
        } catch {
            return new Uint8Array(0);
        }
    };
    const read = (bytes: Uint8Array): { width: number; height: number } | null | undefined => {
        const u16 = (at: number) => (bytes[at]! << 8) | bytes[at + 1]!;
        const u32 = (at: number) => u16(at) * 65536 + u16(at + 2);
        const le = (at: number, count: number) =>
            Array.from({ length: count }, (_, index) => bytes[at + index]! * 256 ** index).reduce((a, b) => a + b, 0);

        if (bytes.length >= 24 && bytes[0] === 0x89 && bytes[1] === 0x50) {
            return { width: u32(16), height: u32(20) };
        }

        if (bytes.length >= 10 && bytes[0] === 0x47 && bytes[1] === 0x49 && bytes[2] === 0x46) {
            return { width: le(6, 2), height: le(8, 2) };
        }

        if (bytes.length >= 30 && bytes[0] === 0x52 && bytes[8] === 0x57) {
            const kind = String.fromCharCode(bytes[12]!, bytes[13]!, bytes[14]!, bytes[15]!);

            if (kind === 'VP8X') {
                return { width: le(24, 3) + 1, height: le(27, 3) + 1 };
            }

            if (kind === 'VP8L') {
                const bits = le(21, 4);

                return { width: (bits & 0x3fff) + 1, height: ((bits >> 14) & 0x3fff) + 1 };
            }

            if (kind === 'VP8 ') {
                return { width: le(26, 2) & 0x3fff, height: le(28, 2) & 0x3fff };
            }

            return null;
        }

        if (bytes.length >= 26 && bytes[0] === 0x42 && bytes[1] === 0x4d) {
            // A bitmap: the size of its info header, then the width and the height (negative: top down).
            const signed = (at: number) => {
                const value = le(at, 4);

                return value >= 2 ** 31 ? 2 ** 32 - value : value;
            };

            return le(14, 4) === 12
                ? { width: le(18, 2), height: le(20, 2) }
                : { width: signed(18), height: signed(22) };
        }

        if (bytes.length >= 4 && bytes[0] === 0xff && bytes[1] === 0xd8) {
            let at = 2;

            while (at + 9 < bytes.length) {
                // Bytes between two segments are skipped up to the next 0xFF, as the browser's decoder does: a file
                // with a stray byte there is still decoded, so its size must still be found.
                if (bytes[at] !== 0xff) {
                    at += 1;
                    continue;
                }

                const marker = bytes[at + 1]!;

                if (marker >= 0xc0 && marker <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(marker)) {
                    return { width: u16(at + 7), height: u16(at + 5) };
                }

                if (marker === 0xda) {
                    // The picture data starts: there is no size in front of it.
                    return null;
                }

                if (marker === 0x00) {
                    // A stuffed zero, not a marker.
                    at += 2;
                    continue;
                }

                // A fill byte, a marker without a length, or a segment with one.
                at += marker === 0xff ? 1 : marker === 0x01 || (marker >= 0xd0 && marker <= 0xd9) ? 2 : 2 + u16(at + 2);
            }

            // The header goes on past what was read.
            return undefined;
        }

        return null;
    };

    const head = read(bytesOf(65_536));

    if (head !== undefined) {
        return head;
    }

    // A JPEG whose size lies beyond the first 64 KiB (big profiles first): read all of it, once.
    return read(bytesOf(Math.ceil((body.length * 3) / 4))) ?? null;
}

/** The renderer's slide model, as far as the converter reads it (`nodes` exist once the slide has been drawn). */
type ModelSlide = RendererSlide & { nodes?: ModelNode[] };

const noMetrics = (): NodeMetrics => ({ rect: { x: 0, y: 0, w: 0, h: 0 }, textRect: null, text: '', filled: false });

function area(rect: SceneRect): number {
    return Math.max(0, rect.w) * Math.max(0, rect.h);
}

function intersection(a: SceneRect, b: SceneRect): number {
    const w = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
    const h = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);

    return w > 0 && h > 0 ? w * h : 0;
}

/** How much of the smaller box the other covers (0…1): 1 when one lies inside the other. */
function overlap(a: SceneRect, b: SceneRect): number {
    const smaller = Math.min(area(a), area(b));

    return smaller > 0 ? intersection(a, b) / smaller : 0;
}

/** How alike two boxes are (0…1): intersection over union. */
function likeness(a: SceneRect, b: SceneRect): number {
    const common = intersection(a, b);
    const union = area(a) + area(b) - common;

    return union > 0 ? common / union : 0;
}

/**
 * Pairs the slide model's shapes with the drawn children of the slide element. `models[i]` is the model's box
 * of shape i (null when the model gives none, as for a placeholder that inherits its place); `rectOf(j)` the
 * drawn box of child j. The model says shape i is child `childCount - models.length + i`; that is trusted when
 * at least 60 % of the shapes with a box lie where the model puts them, and then only shapes that lie
 * elsewhere altogether are left out. Otherwise every shape is looked for by its box among all children (the
 * best unclaimed match, at least half alike) and what is not found is null. Pure, so it is tested with numbers.
 */
export function locateNodes(
    models: readonly (SceneRect | null)[],
    childCount: number,
    rectOf: (child: number) => SceneRect,
): { found: (number | null)[]; repaired: boolean } {
    const offset = childCount - models.length;
    const usable = models.map((box) => box !== null && box.w > 0 && box.h > 0);
    const usableCount = usable.filter(Boolean).length;

    if (offset >= 0) {
        const agree = models.filter(
            (box, index) => usable[index] && overlap(box!, rectOf(offset + index)) >= SAME_SHAPE,
        ).length;

        if (usableCount === 0 || agree / usableCount >= MAPPING_SHARE) {
            return {
                found: models.map((box, index) =>
                    usable[index] && overlap(box!, rectOf(offset + index)) < SOMEWHERE_ELSE ? null : offset + index,
                ),
                repaired: false,
            };
        }
    }

    const claimed = new Set<number>();
    const found = models.map((box, index) => {
        if (!usable[index]) {
            return null;
        }

        let best: number | null = null;
        let bestScore = 0;

        for (let child = 0; child < childCount; child++) {
            if (claimed.has(child)) {
                continue;
            }

            const score = likeness(box!, rectOf(child));

            if (score > bestScore) {
                best = child;
                bestScore = score;
            }
        }

        if (best === null || bestScore < SAME_SHAPE) {
            return null;
        }

        claimed.add(best);

        return best;
    });

    return { found, repaired: true };
}

function scaleRect(rect: SceneRect, scale: number): SceneRect {
    return scale === 1 ? rect : { x: rect.x * scale, y: rect.y * scale, w: rect.w * scale, h: rect.h * scale };
}

/** The same measurements in scene pixels (`scale` scene pixels per slide pixel). */
export function scaleMetrics(metrics: NodeMetrics, scale: number): NodeMetrics {
    return scale === 1
        ? metrics
        : {
              ...metrics,
              rect: scaleRect(metrics.rect, scale),
              textRect: metrics.textRect === null ? null : scaleRect(metrics.textRect, scale),
          };
}

function pictureOf(blob: Blob, canvas: { width: number; height: number }): Picture {
    return {
        blob,
        mime: blob.type === 'image/jpeg' ? 'image/jpeg' : 'image/png',
        width: canvas.width,
        height: canvas.height,
    };
}

function releaseCanvas(canvas: { width: number; height: number }): void {
    try {
        canvas.width = 0;
        canvas.height = 0;
    } catch {
        // A canvas that cannot be emptied is left to the garbage collector.
    }
}

/**
 * Draws one slide and runs `use` while it is drawn; everything is released when `use` is done, whatever happens.
 * `deck` is the loaded `pptxDeck.ts` (deck.ts), whose helpers draw the slide exactly as the picture importer does.
 * `scale` is scene pixels per slide pixel (1 unless the deck's pages are very large or very small). Errors are
 * `PptxDeckError`s: `PptxSlideTimeout` after 20 seconds, `PptxSlideFailed`, `PptxCancelled`.
 */
export async function drawSlide<T>(
    deck: PptxDeckModule,
    opened: OpenedPptx,
    info: PptxSlideInfo,
    deps: DrawDeps,
    scale: number,
    signal: AbortSignal | undefined,
    use: (drawing: SlideDrawing) => Promise<T>,
    settings: DrawSettings = { linkColour: 'theme' },
): Promise<T> {
    const slide = opened.presentation.slides.find((candidate) => candidate.slidePath === info.path) as
        ModelSlide | undefined;

    if (slide === undefined) {
        throw new deck.PptxDeckError('PptxSlideFailed', info.number);
    }

    const size = deck.pictureSize(opened.width, opened.height);
    let handle: RendererSlideHandle | null = null;
    let unmount: (() => void) | null = null;
    // Set once this slide is settled (done, timed out or cancelled): work still under way then stops at its
    // next step and releases what it made.
    let settled = false;
    // A picture of the deck that is too large, and the shapes the renderer failed on.
    let refused: SceneConvertError | null = null;
    const failed = new Set<string>();
    const release = () => {
        unmount?.();
        unmount = null;
        handle?.dispose();
        handle = null;
    };
    const stillWanted = () => {
        if (settled || signal?.aborted) {
            release();
            throw deck.abortError();
        }
    };

    try {
        return await deck.withinTime(
            async () => {
                const rasterizer = await deps.loadRasterizer();
                stillWanted();
                // The navigation callback does nothing; it only makes the renderer draw linked text as PowerPoint
                // does (coloured and underlined). Links are made inert anyway by `sanitizeSlideDom`. A deck whose
                // links take the text's own colour gets no callback, so its linked text is drawn as plain text.
                const options: RenderOptions & { onNavigate?: () => void } = {
                    mediaUrlCache: opened.mediaUrls,
                    fontFaces: opened.faces,
                    pdfjs: false,
                    onNodeError: (nodeId) => {
                        failed.add(String(nodeId));
                    },
                    ...(settings.linkColour === 'theme' ? { onNavigate: () => undefined } : {}),
                };
                const current = opened.renderer.renderSlide(opened.presentation, slide, options);
                handle = current;
                const element = current.element;
                const families = deck.sanitizeSlideDom(element);
                unmount = deps.mount(element, opened.width, opened.height);
                await current.ready;
                stillWanted();
                deck.sanitizeSlideDom(element).forEach((family) => families.add(family));
                await document.fonts?.ready;
                await deps.settle();
                stillWanted();
                await deck.inlinePictures(element, async (url) => {
                    const data = await deps.readPicture(url);
                    // The formats this file reads itself (PNG, JPEG, GIF, WebP, BMP) cost nothing; any other is
                    // measured by the browser, which reads its header without drawing it.
                    const size = declaredSize(data) ?? (await deps.pictureSize?.(data)) ?? null;

                    if (size !== null && size.width * size.height > PICTURE_MAX_PIXELS) {
                        // Not decoded: it is replaced by nothing, and the slide is refused when the pictures are in.
                        refused ??= new SceneConvertError('SceneTooLarge', info.number);

                        return deck.TRANSPARENT_PIXEL;
                    }

                    return data;
                });

                if (refused !== null) {
                    throw refused;
                }

                stillWanted();

                const fontCss = deck.fontEmbedCss(opened.fonts, families);
                const children = Array.from(element.children) as HTMLElement[];
                const model = slide.nodes ?? [];

                // A single word that fell apart over several lines stays whole (as in PowerPoint) before anything
                // is measured or photographed.
                if (deps.keepWord !== undefined) {
                    for (const child of children) {
                        deps.keepWord(child, element);
                    }
                }

                const measured = new Map<number, NodeMetrics>();
                const measure = (child: number): NodeMetrics => {
                    let metrics = measured.get(child);

                    if (metrics === undefined) {
                        metrics = deps.measure(children[child]!, element);
                        measured.set(child, metrics);
                    }

                    return metrics;
                };
                const { found, repaired } = locateNodes(
                    model.map(modelBox),
                    children.length,
                    (child) => measure(child).rect,
                );
                const nodes: DrawnNode[] = model.map((node, index) => {
                    const child = found[index] ?? null;
                    const declared = modelBox(node);

                    return {
                        index,
                        id: String(node.id ?? ''),
                        name: node.name ?? '',
                        type: node.nodeType ?? 'unknown',
                        located: child !== null,
                        metrics: child === null ? noMetrics() : scaleMetrics(measure(child), scale),
                        declared: declared === null ? null : scaleRect(declared, scale),
                        failed: failed.has(String(node.id ?? '')),
                    };
                });

                const shoot = async <R>(keep: Node[], transparent: boolean, take: () => Promise<R>): Promise<R> => {
                    stillWanted();
                    const everything = Array.from(element.childNodes);
                    const style = element.getAttribute('style');
                    element.replaceChildren(...keep);

                    if (transparent) {
                        element.style.background = 'transparent';
                    }

                    try {
                        return await take();
                    } finally {
                        element.replaceChildren(...everything);

                        if (style === null) {
                            element.removeAttribute('style');
                        } else {
                            element.setAttribute('style', style);
                        }
                    }
                };
                const rasterise = (ratio: number, transparent: boolean): Promise<HTMLCanvasElement> => {
                    const raster: RasterOptions = {
                        width: opened.width,
                        height: opened.height,
                        pixelRatio: ratio,
                        backgroundColor: transparent ? '' : '#ffffff',
                        fontEmbedCSS: fontCss,
                        cacheBust: false,
                        skipAutoScale: true,
                        imagePlaceholder: deck.TRANSPARENT_PIXEL,
                    };

                    return rasterizer.toCanvas(element, raster);
                };

                const capture: SlideCapture = {
                    base: (hide) => {
                        const hidden = new Set<Node>();

                        for (const index of hide) {
                            const child = found[index];

                            if (child !== null && child !== undefined) {
                                hidden.add(children[child]!);
                            }
                        }

                        return shoot(
                            Array.from(element.childNodes).filter((node) => !hidden.has(node)),
                            false,
                            async () => {
                                let picture: Picture | null = null;

                                for (const factor of LAYER_RETRY_FACTORS) {
                                    const canvas = await rasterise(size.ratio * factor, false);
                                    stillWanted();

                                    try {
                                        // A flat slide stays a PNG; a photographic one goes as a JPEG (the server
                                        // turns a PNG into a lossless WebP, which is heavy for a child's phone).
                                        const png = await deps.toBlob(canvas, 'image/png');

                                        if (png.size <= BASE_PNG_FLAT_BYTES) {
                                            return pictureOf(png, canvas);
                                        }

                                        const jpeg = await deps.toBlob(canvas, 'image/jpeg', BASE_JPEG_QUALITY);

                                        picture =
                                            jpeg.size < png.size || png.size > deck.PNG_MAX_BYTES
                                                ? pictureOf(jpeg, canvas)
                                                : pictureOf(png, canvas);
                                    } finally {
                                        releaseCanvas(canvas);
                                    }

                                    // A PNG the server would refuse as a lossless WebP (heavy noise) is taken again
                                    // smaller; a JPEG goes through the server's lossy path and is kept as it is.
                                    if (picture.mime === 'image/jpeg' || picture.blob.size <= PNG_SAFE_BYTES) {
                                        return picture;
                                    }
                                }

                                // The smallest one there is.
                                return picture!;
                            },
                        );
                    },
                    layer: async (index, box) => {
                        const child = found[index];

                        if (child === null || child === undefined) {
                            throw new deck.PptxDeckError('PptxSlideFailed', info.number);
                        }

                        let picture: Picture | null = null;

                        for (const factor of LAYER_RETRY_FACTORS) {
                            const ratio = size.ratio * factor;
                            picture = await shoot([children[child]!], true, async () => {
                                const canvas = await rasterise(ratio, true);
                                stillWanted();
                                // Canvas pixels per scene pixel.
                                const k = ratio / scale;
                                // At least PICTURE_MIN_SIDE pixels on each side (the server refuses a smaller picture).
                                const side = (start: number, length: number, whole: number) => {
                                    const size = Math.min(whole, Math.max(PICTURE_MIN_SIDE, Math.round(length * k)));
                                    const from = Math.min(
                                        Math.max(0, Math.round(start * k)),
                                        Math.max(0, whole - size),
                                    );

                                    return [from, Math.max(1, Math.min(size, whole - from))] as const;
                                };
                                const [x, w] = side(box.x, box.w, canvas.width);
                                const [y, h] = side(box.y, box.h, canvas.height);
                                const part = deps.crop(canvas, x, y, w, h);
                                releaseCanvas(canvas);

                                try {
                                    return pictureOf(await deps.toBlob(part, 'image/png'), part);
                                } finally {
                                    releaseCanvas(part);
                                }
                            });

                            if (picture.blob.size <= PNG_SAFE_BYTES) {
                                return picture;
                            }
                        }

                        // Even the smallest is above the safe size: it still goes up when the upload takes it in.
                        if (picture !== null && picture.blob.size <= deck.PNG_MAX_BYTES) {
                            return picture;
                        }

                        throw new deck.PptxDeckError('PptxSlideFailed', info.number);
                    },
                };

                return await use({
                    nodes,
                    capture,
                    mappingRepaired: repaired,
                    runBoxes: (index, runs) => {
                        const child = found[index];

                        if (child === null || child === undefined) {
                            return runs.map(() => null);
                        }

                        return deps
                            .locateRuns(children[child]!, element, runs)
                            .map((rect) => (rect === null ? null : scaleRect(rect, scale)));
                    },
                });
            },
            info.number,
            signal,
        );
    } catch (error) {
        throw refused ?? error;
    } finally {
        settled = true;
        release();
    }
}
