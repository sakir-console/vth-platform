/**
 * Which tap area a finger meant (O-16). A phone's tap area is never smaller than 44 × 44 CSS pixels, so a small
 * hotspot is reachable beyond its drawn box. That extra reach must never take a tap from a neighbour:
 *
 * 1. A tap inside the drawn box of one or more hotspots goes to the one drawn on top: the smallest box (a small
 *    button on a bigger one is the one meant).
 * 2. A tap outside every drawn box goes to the hotspot whose drawn box is nearest, among those whose widened reach
 *    contains the tap; a tie goes to the nearer centre, then to the smaller box.
 * 3. A background hotspot (the converter's whole-slide "next slide" button, PowerPoint's click-to-advance) takes no
 *    part in 1 and 2, or it would cover every point and no real button would ever be reached by its 44 px. It gets a
 *    tap only when no real button is in reach (`pickTarget`).
 *
 * Pure: the caller converts the tap to scene units and gives the scale (CSS pixels per scene pixel).
 */
import type { SceneRect } from './types';

/** The smallest touch target, in CSS pixels (WCAG 2.5.8 asks 24, the platform guides 44 to 48). */
export const MIN_TOUCH_PX = 44;

export interface ScenePoint {
    x: number;
    y: number;
}

function inside(rect: SceneRect, point: ScenePoint): boolean {
    return point.x >= rect.x && point.x <= rect.x + rect.w && point.y >= rect.y && point.y <= rect.y + rect.h;
}

/** The part of `rect` widened to at least `min` scene pixels each way, around its centre. */
function widened(rect: SceneRect, min: number): SceneRect {
    const w = Math.max(rect.w, min);
    const h = Math.max(rect.h, min);

    return { x: rect.x + rect.w / 2 - w / 2, y: rect.y + rect.h / 2 - h / 2, w, h };
}

/** Distance from a point to the nearest edge of a box, zero inside it. */
function gap(rect: SceneRect, point: ScenePoint): number {
    const dx = Math.max(rect.x - point.x, 0, point.x - (rect.x + rect.w));
    const dy = Math.max(rect.y - point.y, 0, point.y - (rect.y + rect.h));

    return Math.hypot(dx, dy);
}

function centreDistance(rect: SceneRect, point: ScenePoint): number {
    return Math.hypot(rect.x + rect.w / 2 - point.x, rect.y + rect.h / 2 - point.y);
}

export function pickHotspot<T extends SceneRect>(spots: readonly T[], point: ScenePoint, scale: number): T | null {
    if (!Number.isFinite(scale) || scale <= 0) {
        return null;
    }

    const onBox = spots.filter((spot) => inside(spot, point));

    if (onBox.length > 0) {
        return onBox.reduce((best, spot) => (spot.w * spot.h <= best.w * best.h ? spot : best));
    }

    const reach = MIN_TOUCH_PX / scale;
    const near = spots.filter((spot) => inside(widened(spot, reach), point));

    if (near.length === 0) {
        return null;
    }

    return near.reduce((best, spot) => {
        const closer = gap(spot, point) - gap(best, point);

        if (closer !== 0) {
            return closer < 0 ? spot : best;
        }

        const centred = centreDistance(spot, point) - centreDistance(best, point);

        if (centred !== 0) {
            return centred < 0 ? spot : best;
        }

        return spot.w * spot.h <= best.w * best.h ? spot : best;
    });
}

/**
 * The hotspot a tap on the empty stage means: a real button by the two rules above, and only when none is in reach
 * the background hotspot (if the slide has one). `isBackground` names the whole-slide button; it is never handed to
 * `pickHotspot`, which it would win for every point.
 */
export function pickTarget<T extends SceneRect>(
    spots: readonly T[],
    isBackground: (spot: T) => boolean,
    point: ScenePoint,
    scale: number,
): T | null {
    if (!Number.isFinite(scale) || scale <= 0) {
        return null;
    }

    return (
        pickHotspot(
            spots.filter((spot) => !isBackground(spot)),
            point,
            scale,
        ) ??
        spots.find(isBackground) ??
        null
    );
}
