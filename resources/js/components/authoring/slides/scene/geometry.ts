/**
 * Boxes of a scene (owner decision O-16), in scene pixels (the slide's size, origin top left): the tappable
 * area of a shape, the box a layer picture covers, reading order, and the scene's size. Pure arithmetic, so the
 * tests need no browser.
 */
import { SCENE_LIMITS, type SceneRect } from '@/components/slides/scene/types';

export interface SceneSize {
    w: number;
    h: number;
}

/** Tap targets are at least this large (scene pixels); small text is widened to it. */
export const TAP_MIN_W = 96;
export const TAP_MIN_H = 64;
/** A little air around a visible text for the finger. */
const TAP_PAD_W = 16;
const TAP_PAD_H = 12;
/** A layer picture covers its shape's box plus this many pixels on every side (shadows, outlines). */
export const LAYER_PAD = 10;
/** The smallest box the scene format accepts. */
export const BOX_MIN = 4;
/** Hotspots whose tops lie within this many pixels of each other read as one row. */
const ROW_TOLERANCE = 24;

/** What the converter measures about a drawn shape. */
export interface ShapeBox {
    /** The shape's drawn box. */
    rect: SceneRect;
    /** The box around the shape's visible text, or null when it has none. */
    textRect: SceneRect | null;
    /** The shape paints something of its own (a coloured button, a picture, an outline). */
    filled: boolean;
}

/** The overlap of a box with the slide, in whole pixels; null when less than BOX_MIN is left of it. */
export function clampToSlide(rect: SceneRect, size: SceneSize): SceneRect | null {
    const left = Math.max(0, Math.floor(rect.x));
    const top = Math.max(0, Math.floor(rect.y));
    const right = Math.min(size.w, Math.ceil(rect.x + rect.w));
    const bottom = Math.min(size.h, Math.ceil(rect.y + rect.h));

    if (right - left < BOX_MIN || bottom - top < BOX_MIN) {
        return null;
    }

    return { x: left, y: top, w: right - left, h: bottom - top };
}

/**
 * The area a child taps for a shape: the shape's own box when it paints something (a button), otherwise the
 * visible text, widened to at least 96 × 64 and kept inside the slide (a wide empty text box is narrowed to its
 * text, so neighbours never steal each other's taps). Null when the shape lies outside the slide.
 */
export function tapArea(shape: ShapeBox, size: SceneSize): SceneRect | null {
    const { rect, textRect, filled } = shape;

    if (filled || textRect === null) {
        return clampToSlide(rect, size);
    }

    const w = Math.min(size.w, Math.max(textRect.w + TAP_PAD_W, TAP_MIN_W));
    const h = Math.min(size.h, Math.max(textRect.h + TAP_PAD_H, TAP_MIN_H));
    const x = Math.max(0, Math.min(size.w - w, textRect.x + textRect.w / 2 - w / 2));
    const y = Math.max(0, Math.min(size.h - h, textRect.y + textRect.h / 2 - h / 2));

    return { x: Math.round(x), y: Math.round(y), w: Math.round(w), h: Math.round(h) };
}

/** The server's image pipeline refuses a picture with a side under this many pixels (`image_min_side`). */
export const PICTURE_MIN_SIDE = 16;

/**
 * The fewest scene pixels a layer may span on a side so that its picture is at least `PICTURE_MIN_SIDE` pixels
 * there: `pixelsPerScenePixel` is the picture's scale (canvas pixels per scene pixel), and one pixel extra pays
 * for rounding.
 */
export function minLayerSide(pixelsPerScenePixel: number): number {
    return pixelsPerScenePixel > 0 ? Math.ceil(PICTURE_MIN_SIDE / pixelsPerScenePixel) + 1 : PICTURE_MIN_SIDE;
}

/** A box made at least `min` wide and high (centred on itself where it can, kept inside the slide). */
function growTo(box: SceneRect, min: number, size: SceneSize): SceneRect {
    const w = Math.min(size.w, Math.max(box.w, min));
    const h = Math.min(size.h, Math.max(box.h, min));

    return {
        x: Math.round(Math.max(0, Math.min(size.w - w, box.x - (w - box.w) / 2))),
        y: Math.round(Math.max(0, Math.min(size.h - h, box.y - (h - box.h) / 2))),
        w,
        h,
    };
}

/**
 * The box a shape's layer picture covers: its drawn box plus 10 px, in whole pixels, inside the slide, and at least
 * `minSide` scene pixels on each side (a shape that lies almost wholly off the slide would make a picture the
 * server refuses as too small).
 *
 * `textRect` is the box around the shape's visible text. Text can be drawn outside its shape (a box too small for
 * the words, `wrap="none"`, a font wider than the author's), and the layer's picture would then cut it off at the
 * edge: so the pad on each side is at least as large as the text sticks out there. The pad grows the same on both
 * sides of an axis (the larger of the two), so the picture stays centred on the shape: the player scales and turns a
 * layer around the middle of its picture, and that must stay the middle of the shape.
 */
export function layerBox(
    rect: SceneRect,
    size: SceneSize,
    minSide = 0,
    textRect: SceneRect | null = null,
): SceneRect | null {
    const reach = (low: number, high: number, textLow: number, textHigh: number) => {
        const pad = Math.max(LAYER_PAD, Math.ceil(low - textLow), Math.ceil(textHigh - high));

        return Number.isFinite(pad) ? pad : LAYER_PAD;
    };
    const padX = textRect === null ? LAYER_PAD : reach(rect.x, rect.x + rect.w, textRect.x, textRect.x + textRect.w);
    const padY = textRect === null ? LAYER_PAD : reach(rect.y, rect.y + rect.h, textRect.y, textRect.y + textRect.h);
    const box = clampToSlide({ x: rect.x - padX, y: rect.y - padY, w: rect.w + 2 * padX, h: rect.h + 2 * padY }, size);

    return box === null || (box.w >= minSide && box.h >= minSide) ? box : growTo(box, minSide, size);
}

/** How much of the smaller of two boxes the other covers, from 0 (apart, or only touching) to 1 (one lies inside). */
export function overlapShare(a: SceneRect, b: SceneRect): number {
    const w = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
    const h = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
    const smaller = Math.min(a.w * a.h, b.w * b.h);

    return w > 0 && h > 0 && smaller > 0 ? (w * h) / smaller : 0;
}

/**
 * Reading order of boxes: row by row from the top, left to right within a row (a row is the boxes whose tops
 * lie within 24 px of the row's first). Does not change the input.
 */
export function readingOrder<T extends SceneRect>(items: readonly T[]): T[] {
    const byTop = [...items].sort((a, b) => a.y - b.y || a.x - b.x);
    const rows: T[][] = [];

    for (const item of byTop) {
        const row = rows.find((candidate) => Math.abs(candidate[0]!.y - item.y) <= ROW_TOLERANCE);

        if (row === undefined) {
            rows.push([item]);
        } else {
            row.push(item);
        }
    }

    return rows.flatMap((row) => row.sort((a, b) => a.x - b.x));
}

/**
 * The scene's size for a slide of this size (CSS pixels as the renderer lays it out): the slide's own size when
 * the format allows it (320…3840 × 180…2160), else scaled to fit, keeping the proportions. `scale` is scene
 * pixels per slide pixel. Null when no scale satisfies both bounds (an extreme shape).
 */
export function fitSceneSize(width: number, height: number): { w: number; h: number; scale: number } | null {
    if (!(width > 0) || !(height > 0)) {
        return null;
    }

    const { sizeW, sizeH } = SCENE_LIMITS;
    const highest = Math.min(sizeW.max / width, sizeH.max / height);
    const lowest = Math.max(sizeW.min / width, sizeH.min / height);

    if (lowest > highest) {
        return null;
    }

    const scale = Math.min(Math.max(1, lowest), highest);

    return {
        w: Math.min(sizeW.max, Math.max(sizeW.min, Math.round(width * scale))),
        h: Math.min(sizeH.max, Math.max(sizeH.min, Math.round(height * scale))),
        scale,
    };
}
