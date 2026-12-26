/**
 * What the converter reads off a drawn slide in the author's browser (owner decision O-16): where a shape is,
 * where its text is, whether it paints anything of its own, and a way to cut a picture out of a bigger one.
 * These are the only parts of the converter that need real layout and a real canvas; every one is injected
 * through `SceneConvertDeps`, so the tests use numbers instead.
 */
import type { SceneRect } from '@/components/slides/scene/types';

import type { NodeMetrics, RunRef } from './model';

/** Measures one drawn shape (a child of the slide element) in the slide's own pixels. */
export type Measure = (child: HTMLElement, slide: HTMLElement) => NodeMetrics;

/**
 * Where the given runs of linked words were drawn inside a shape, in the slide's own pixels (one entry per run, null for
 * a run whose words were not found).
 */
export type LocateRuns = (child: HTMLElement, slide: HTMLElement, runs: readonly RunRef[]) => (SceneRect | null)[];

/** A part of a canvas as a canvas of its own (pixels of the source canvas). */
export type Crop = (canvas: HTMLCanvasElement, x: number, y: number, w: number, h: number) => HTMLCanvasElement;

/**
 * Keeps the single word of a shape on one line, when the browser has split it over several (a word wider than its
 * box, in a font wider than the author's, is broken anywhere by the renderer); true when it changed the shape.
 * Called once per drawn shape, before anything is measured or photographed.
 */
export type KeepWord = (child: HTMLElement, slide: HTMLElement) => boolean;

/** The size in pixels the browser itself reads from a picture's header (a `data:` URL); null when it cannot. */
export type PictureSize = (dataUrl: string) => Promise<{ width: number; height: number } | null>;

const round = (value: number) => Math.round(value * 100) / 100;

function relativeTo(
    box: { left: number; top: number; width: number; height: number },
    origin: { left: number; top: number },
): SceneRect {
    return {
        x: round(box.left - origin.left),
        y: round(box.top - origin.top),
        w: round(box.width),
        h: round(box.height),
    };
}

/** The box around the visible text of a shape and how many lines it takes, or null when it shows none. */
export function textBoxOf(
    element: HTMLElement,
    origin: { left: number; top: number },
): { rect: SceneRect; lines: number } | null {
    const walker = element.ownerDocument.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    let left = Infinity;
    let top = Infinity;
    let right = -Infinity;
    let bottom = -Infinity;
    const rows: { top: number; bottom: number }[] = [];

    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
        if ((node.textContent ?? '').trim() === '') {
            continue;
        }

        const range = element.ownerDocument.createRange();
        range.selectNodeContents(node);

        for (const quad of typeof range.getClientRects === 'function' ? Array.from(range.getClientRects()) : []) {
            if (quad.width <= 0 || quad.height <= 0) {
                continue;
            }

            left = Math.min(left, quad.left);
            top = Math.min(top, quad.top);
            right = Math.max(right, quad.right);
            bottom = Math.max(bottom, quad.bottom);

            // A box that starts below the middle of a row already seen is on the next line.
            const row = rows.find(
                (candidate) =>
                    quad.top < (candidate.top + candidate.bottom) / 2 + 1 &&
                    quad.bottom > (candidate.top + candidate.bottom) / 2 - 1,
            );

            if (row === undefined) {
                rows.push({ top: quad.top, bottom: quad.bottom });
            }
        }
    }

    return Number.isFinite(left)
        ? { rect: relativeTo({ left, top, width: right - left, height: bottom - top }, origin), lines: rows.length }
        : null;
}

/** The box around the visible text of a shape, or null when it shows none. */
export const textRectOf = (element: HTMLElement, origin: { left: number; top: number }): SceneRect | null =>
    textBoxOf(element, origin)?.rect ?? null;

/** What the renderer draws in place of a shape or picture it cannot draw. */
const PLACEHOLDER_TEXT =
    /^(?:\p{Extended_Pictographic}\uFE0F?\s*)?(?:Render Error|Image not found|Missing image reference|Unsupported format(?::\s*\S+)?)$/iu;

/** Whether a drawn shape is the renderer's own error box (dashed outline, one of its fixed English sentences). */
export function isPlaceholder(element: HTMLElement, text: string): boolean {
    return (
        PLACEHOLDER_TEXT.test(text) &&
        (element.matches('[style*="dashed"]') || element.querySelector('[style*="dashed"]') !== null)
    );
}

function paints(value: string | null | undefined): boolean {
    const colour = (value ?? '').trim().toLowerCase();

    return (
        colour !== '' &&
        colour !== 'none' &&
        colour !== 'transparent' &&
        !/^rgba\(\s*0\s*,\s*0\s*,\s*0\s*,\s*0\s*\)$/.test(colour)
    );
}

/**
 * Whether a shape paints something of its own (a coloured button, a picture, an outline), as opposed to being a
 * frame for text. A shape that paints nothing is tapped on its text.
 */
export function hasFill(element: HTMLElement): boolean {
    const style = getComputedStyle(element);

    if (paints(style.backgroundColor) || (style.backgroundImage !== '' && style.backgroundImage !== 'none')) {
        return true;
    }

    const painted = Array.from(element.querySelectorAll('path, rect, ellipse, polygon, polyline, circle')).some(
        (part) => {
            const fill = part.getAttribute('fill') ?? getComputedStyle(part).fill;
            const stroke = part.getAttribute('stroke') ?? getComputedStyle(part).stroke;
            const width = Number.parseFloat(
                part.getAttribute('stroke-width') ?? getComputedStyle(part).strokeWidth ?? '1',
            );

            return paints(fill) || (paints(stroke) && !(width <= 0));
        },
    );

    return painted || element.querySelector('img, canvas') !== null;
}

/**
 * A shape whose whole text is one word (a number, a name) and that the browser drew on more than one line: the
 * renderer lets a paragraph break anywhere (`overflow-wrap: anywhere`), so a word that does not fit its box
 * ("৩৫৭" in a narrow box) falls apart. PowerPoint keeps such a word whole, so every element of the shape is set
 * not to wrap; the word then sticks out of its box if it must, and the overflow is reported by its measure.
 */
export const browserKeepWord: KeepWord = (child, slide) => {
    // Plain text first: no layout is needed to see that a shape holds several words or none.
    const text = (child.textContent ?? '').trim();

    if (text === '' || /[\s\u00a0]/u.test(text)) {
        return false;
    }

    const lines = textBoxOf(child, slide.getBoundingClientRect())?.lines ?? 1;

    if (lines <= 1) {
        return false;
    }

    for (const element of [child, ...Array.from(child.querySelectorAll('*'))]) {
        const style = (element as HTMLElement | SVGElement).style;

        style.setProperty('white-space', 'nowrap', 'important');
        style.setProperty('overflow-wrap', 'normal', 'important');
        style.setProperty('word-break', 'normal', 'important');
    }

    return true;
};

/** How long the browser may take to read a picture's header before the picture is let through unmeasured. */
const PICTURE_SIZE_TIMEOUT_MS = 5000;

/**
 * The size the browser reads from the header of a picture the converter cannot read itself (TIFF, AVIF, SVG …):
 * the picture is loaded into an image that is never drawn, so it is not decoded, and its natural size is read.
 */
export const browserPictureSize: PictureSize = (dataUrl) =>
    new Promise((resolve) => {
        const image = new Image();
        let timer: ReturnType<typeof setTimeout> | undefined;
        const done = (size: { width: number; height: number } | null) => {
            clearTimeout(timer);
            image.onload = null;
            image.onerror = null;
            resolve(size);
        };

        timer = setTimeout(() => done(null), PICTURE_SIZE_TIMEOUT_MS);
        image.onload = () => done({ width: image.naturalWidth, height: image.naturalHeight });
        image.onerror = () => done(null);
        image.src = dataUrl;
    });

export const browserMeasure: Measure = (child, slide) => {
    const origin = slide.getBoundingClientRect();
    const text = (child.innerText ?? child.textContent ?? '').replace(/\s+/g, ' ').trim();
    const box = textBoxOf(child, origin);

    return {
        rect: relativeTo(child.getBoundingClientRect(), origin),
        textRect: box?.rect ?? null,
        text,
        filled: hasFill(child),
        lines: box?.lines ?? 1,
        placeholder: isPlaceholder(child, text),
    };
};

/**
 * Finds each run of linked words in a shape's drawn text: the text nodes of the shape are laid end to end, the words
 * are looked for in that (the `occurrence`th time they occur: occurrences inside earlier text count too, which
 * `parseLinks` works out from the same text), and the box is where the browser drew that stretch.
 */
export const browserLocateRuns: LocateRuns = (child, slide, runs) => {
    const origin = slide.getBoundingClientRect();
    const walker = child.ownerDocument.createTreeWalker(child, NodeFilter.SHOW_TEXT);
    const nodes: Text[] = [];
    const starts: number[] = [];
    let full = '';

    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
        starts.push(full.length);
        nodes.push(node as Text);
        full += (node as Text).data;
    }

    // Every kind of space as a plain one, one for one, so a position in this text is a position in the nodes.
    const flat = full.replace(/[\s\u00a0]/g, ' ');
    const place = (offset: number, atEnd: boolean): { node: Text; offset: number } | null => {
        for (const [index, node] of nodes.entries()) {
            const start = starts[index]!;
            const end = start + node.length;

            if (atEnd ? offset > start && offset <= end : offset >= start && offset < end) {
                return { node, offset: offset - start };
            }
        }

        return null;
    };

    return runs.map((run) => {
        const words = run.text.replace(/[\s\u00a0]/g, ' ').trim();

        if (words === '') {
            return null;
        }

        let from = -1;

        for (let seen = 0; seen <= run.occurrence; seen++) {
            from = flat.indexOf(words, from + 1);

            if (from < 0) {
                return null;
            }
        }

        const startAt = place(from, false);
        const endAt = place(from + words.length, true);

        if (startAt === null || endAt === null) {
            return null;
        }

        const range = child.ownerDocument.createRange();
        range.setStart(startAt.node, startAt.offset);
        range.setEnd(endAt.node, endAt.offset);
        let left = Infinity;
        let top = Infinity;
        let right = -Infinity;
        let bottom = -Infinity;

        for (const quad of typeof range.getClientRects === 'function' ? Array.from(range.getClientRects()) : []) {
            if (quad.width > 0 && quad.height > 0) {
                left = Math.min(left, quad.left);
                top = Math.min(top, quad.top);
                right = Math.max(right, quad.right);
                bottom = Math.max(bottom, quad.bottom);
            }
        }

        return Number.isFinite(left)
            ? relativeTo({ left, top, width: right - left, height: bottom - top }, origin)
            : null;
    });
};

export const browserCrop: Crop = (canvas, x, y, w, h) => {
    const part = document.createElement('canvas');
    part.width = w;
    part.height = h;
    const context = part.getContext('2d');

    if (context === null) {
        throw new Error('canvas');
    }

    context.drawImage(canvas, x, y, w, h, 0, 0, w, h);

    return part;
};
