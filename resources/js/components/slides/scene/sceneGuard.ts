/**
 * The player's defensive reading of a delivered scene (O-16, docs/interactive-slides.md).
 *
 * The server validates a scene with a closed allow-list before it is ever stored, so a scene that reaches a child
 * is normally clean. This module is the second wall: it takes whatever arrived (`unknown`), keeps only what the
 * format allows and builds a fresh, plain `Scene` out of it. Nothing is trusted and nothing throws.
 *
 * - A scene that cannot be played at all (wrong version or size, no usable start slide, a count above its limit,
 *   too large) is "malformed": `parseScene` answers `{ ok: false, poster }` and the component shows the start
 *   slide's base picture and a notice instead.
 * - A single bad part (a layer, hotspot, step, jump or animation outside the allow-list) is left out; the rest
 *   plays. A hotspot that is left with neither a jump nor steps is left out too, so no dead button is drawn.
 * - Motion safety (D-244/D-248, `sceneMotion.ts`): every slide that is kept goes through the "Flicker and shake" check
 *   the server runs; an animation or a list of steps that would make a layer flash or shake more than 3 times a second
 *   is left out the same way (the animation the check names, the `onEnter` steps of the layer it names, the steps of
 *   the crowded layers in the list it names; the button stays and its jump still works).
 * - Picture references are resolved through the delivered `media` map only. The scene itself carries no URLs.
 */
import { withoutUnsafeMotion } from './sceneMotion';
import {
    SCENE_LIMITS,
    SCENE_VERSION,
    type Scene,
    type SceneAnimation,
    type SceneEffect,
    type SceneHotspot,
    type SceneJump,
    type SceneLayer,
    type SceneRect,
    type SceneSlide,
    type SceneStep,
} from './types';

const RELATIVE_JUMPS = ['next', 'previous', 'first', 'last', 'back'] as const;
/** Characters that never reach a screen: control characters and the bidirectional marks, isolates and overrides. */
const CONTROL_OR_BIDI = /[\p{Cc}؜‎‏‪-‮⁦-⁩]/gu;
/** Whitespace, control and format characters (zero-width ones included): a text of only these shows nothing. */
const NOT_VISIBLE = /^[\s\p{Cc}\p{Cf}\p{Z}]*$/u;
/** A picture is fetched from this site: one leading slash, plain path characters (the delivery's own routes). */
const PICTURE_PATH = /^\/(?!\/)[A-Za-z0-9._~/-]*$/;

/** A parsed scene: plain data, plus the URL of every picture it references. */
export interface ParsedScene {
    scene: Scene;
    /** Picture reference to URL, for exactly the pictures the scene uses. */
    urls: ReadonlyMap<string, string>;
    /** How many parts were left out because they were outside the allow-list. */
    dropped: number;
}

/** What can still be shown of a scene that cannot be played. */
export interface ScenePoster {
    url: string;
    /** The slide's size when it is usable, for the picture's proportions. */
    size: { w: number; h: number } | null;
}

export type SceneParse = { ok: true; parsed: ParsedScene } | { ok: false; poster: ScenePoster | null };

type Raw = Record<string, unknown>;

function isObject(value: unknown): value is Raw {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function own(value: Raw, key: string): unknown {
    return Object.hasOwn(value, key) ? value[key] : undefined;
}

function isNumber(value: unknown): value is number {
    return typeof value === 'number' && Number.isFinite(value);
}

function inRange(value: unknown, min: number, max: number): value is number {
    return isNumber(value) && value >= min && value <= max;
}

function isKey(value: unknown): value is string {
    return typeof value === 'string' && SCENE_LIMITS.keyPattern.test(value);
}

/**
 * A plain text of at most `max` characters, counted as the server counts them (code points, not UTF-16 units), with
 * control and bidirectional characters removed. A text with nothing visible in it (only spaces, zero-width or
 * format characters) is empty. Cutting never splits a character.
 */
function text(value: unknown, max: number): string {
    if (typeof value !== 'string') {
        return '';
    }

    const cleaned = (value.length > max * 4 ? value.slice(0, max * 4) : value).replace(CONTROL_OR_BIDI, '');
    const characters = Array.from(cleaned);
    const cut = characters.length > max ? characters.slice(0, max).join('') : cleaned;

    return NOT_VISIBLE.test(cut) ? '' : cut;
}

/** Whether a delivered picture URL is a path on this site (never another host, never `//host`, never `..`). */
export function isSitePath(url: string): boolean {
    return (
        PICTURE_PATH.test(url) && !url.includes('//') && url.split('/').every((part) => part !== '.' && part !== '..')
    );
}

/** UTF-8 length of a string without needing `TextEncoder`. */
export function utf8Length(value: string): number {
    let bytes = 0;

    for (let i = 0; i < value.length; i++) {
        const code = value.charCodeAt(i);

        if (code < 0x80) {
            bytes += 1;
        } else if (code < 0x800) {
            bytes += 2;
        } else if (code >= 0xd800 && code <= 0xdbff) {
            bytes += 4;
            i += 1;
        } else {
            bytes += 3;
        }
    }

    return bytes;
}

class Counter {
    dropped = 0;

    drop(): null {
        this.dropped += 1;

        return null;
    }
}

function parseRect(raw: Raw, size: { w: number; h: number }): SceneRect | null {
    const { x, y, w, h } = { x: own(raw, 'x'), y: own(raw, 'y'), w: own(raw, 'w'), h: own(raw, 'h') };
    const over = SCENE_LIMITS.overhang;

    if (!isNumber(x) || !isNumber(y) || !isNumber(w) || !isNumber(h) || w < 4 || h < 4) {
        return null;
    }

    if (x < -over || y < -over || x + w > size.w + over || y + h > size.h + over) {
        return null;
    }

    return { x, y, w, h };
}

function parseRepeat(value: unknown): number | 'indefinite' | null {
    if (value === 'indefinite') {
        return value;
    }

    return isNumber(value) && Number.isInteger(value) && value >= 1 && value <= SCENE_LIMITS.maxRepeat ? value : null;
}

/**
 * The `[offset, value]` pairs of a fade or a rotate: `minKeyframes` to `fadeKeyframes` of them, offsets strictly
 * ascending from 0 to 1, values within `min`…`max`.
 */
function parseKeyframes(raw: unknown, min: number, max: number): [number, number][] | null {
    if (!Array.isArray(raw) || raw.length < SCENE_LIMITS.minKeyframes || raw.length > SCENE_LIMITS.fadeKeyframes) {
        return null;
    }

    const keyframes: [number, number][] = [];
    let last = -1;

    for (const frame of raw as unknown[]) {
        if (!Array.isArray(frame) || frame.length !== 2 || !inRange(frame[0], 0, 1) || !inRange(frame[1], min, max)) {
            return null;
        }

        if (frame[0] <= last) {
            return null;
        }

        last = frame[0];
        keyframes.push([frame[0], frame[1]]);
    }

    return keyframes[0]![0] === 0 && last === 1 ? keyframes : null;
}

function parseEffect(raw: unknown): SceneEffect | null {
    if (!isObject(raw)) {
        return null;
    }

    const kind = own(raw, 'kind');
    const dur = own(raw, 'dur');
    const delay = own(raw, 'delay');
    const repeat = parseRepeat(own(raw, 'repeat'));

    if (!inRange(dur, 1, SCENE_LIMITS.maxMs) || !inRange(delay, 0, SCENE_LIMITS.maxMs) || repeat === null) {
        return null;
    }

    // An effect that goes round more than once never goes round faster than a child's screen can bear.
    if ((repeat === 'indefinite' || repeat > 1) && dur < SCENE_LIMITS.minCycleMs) {
        return null;
    }

    if (kind === 'scale') {
        const by = own(raw, 'by');
        const autoRev = own(raw, 'autoRev');

        if (
            !Array.isArray(by) ||
            by.length !== 2 ||
            !inRange(by[0], 0.1, 4) ||
            !inRange(by[1], 0.1, 4) ||
            typeof autoRev !== 'boolean'
        ) {
            return null;
        }

        return { kind: 'scale', by: [by[0], by[1]], dur, autoRev, repeat, delay };
    }

    if (kind === 'fade') {
        const keyframes = parseKeyframes(own(raw, 'keyframes'), 0, 1);

        return keyframes === null ? null : { kind: 'fade', keyframes, dur, repeat, delay };
    }

    if (kind === 'rotate') {
        const keyframes = parseKeyframes(own(raw, 'keyframes'), -360, 360);

        return keyframes === null ? null : { kind: 'rotate', keyframes, dur, repeat, delay };
    }

    return null;
}

function parseSteps(raw: unknown, layers: ReadonlySet<string>, cap: number, count: Counter): SceneStep[] {
    if (!Array.isArray(raw)) {
        return [];
    }

    const steps: SceneStep[] = [];

    for (const item of (raw as unknown[]).slice(0, cap)) {
        const op = isObject(item) ? own(item, 'op') : undefined;
        const layer = isObject(item) ? own(item, 'layer') : undefined;
        const at = isObject(item) ? own(item, 'at') : undefined;

        if (
            !isObject(item) ||
            (op !== 'show' && op !== 'hide') ||
            typeof layer !== 'string' ||
            !layers.has(layer) ||
            !inRange(at, 0, SCENE_LIMITS.maxMs)
        ) {
            count.drop();
            continue;
        }

        steps.push({ at, op, layer });
    }

    return steps;
}

function parseJump(raw: unknown, slideKeys: ReadonlySet<string>): SceneJump | null {
    if (!isObject(raw)) {
        return null;
    }

    const to = own(raw, 'to');
    const rel = own(raw, 'rel');
    const end = own(raw, 'end');

    if (typeof to === 'string' && rel === undefined && end === undefined) {
        return slideKeys.has(to) ? { to } : null;
    }

    if (typeof rel === 'string' && to === undefined && end === undefined) {
        const match = RELATIVE_JUMPS.find((candidate) => candidate === rel);

        return match === undefined ? null : { rel: match };
    }

    if (end === true && to === undefined && rel === undefined) {
        return { end: true };
    }

    return null;
}

/** Resolves a picture reference to its URL, or null when the delivered media map has no usable entry. */
function resolveUrl(media: Raw, ref: unknown): string | null {
    if (typeof ref !== 'string' || ref === '') {
        return null;
    }

    const entry = own(media, ref);
    const url = isObject(entry) ? own(entry, 'url') : undefined;

    return typeof url === 'string' && isSitePath(url) ? url : null;
}

interface SlideContext {
    size: { w: number; h: number };
    media: Raw;
    urls: Map<string, string>;
    slideKeys: ReadonlySet<string>;
    count: Counter;
}

function listLength(value: unknown): number {
    return Array.isArray(value) ? value.length : 0;
}

function parseSlide(raw: unknown, context: SlideContext): SceneSlide | null {
    if (!isObject(raw)) {
        return null;
    }

    const key = own(raw, 'key');
    const base = own(raw, 'base');
    const baseUrl = resolveUrl(context.media, base);

    if (!isKey(key) || typeof base !== 'string' || baseUrl === null) {
        return null;
    }

    const layersRaw = own(raw, 'layers');
    const hotspotsRaw = own(raw, 'hotspots');
    const animationsRaw = own(raw, 'animations');
    const onEnterRaw = own(raw, 'onEnter');

    // What the server refuses outright, the player refuses too: the slide is left out, never half played.
    if (
        (layersRaw !== undefined && !Array.isArray(layersRaw)) ||
        (hotspotsRaw !== undefined && !Array.isArray(hotspotsRaw)) ||
        (animationsRaw !== undefined && !Array.isArray(animationsRaw)) ||
        listLength(layersRaw) > SCENE_LIMITS.layersPerSlide ||
        listLength(hotspotsRaw) > SCENE_LIMITS.hotspotsPerSlide ||
        listLength(animationsRaw) > SCENE_LIMITS.animationsPerSlide ||
        listLength(onEnterRaw) > SCENE_LIMITS.onEnterSteps
    ) {
        return null;
    }

    // The slide's pictures join the scene's only when the whole slide is accepted.
    const urls = new Map<string, string>([[base, baseUrl]]);
    const layers: SceneLayer[] = [];
    const layerKeys = new Set<string>();
    /** Every layer key the slide names, also of a layer that was left out: a button may not sit on a stranger. */
    const declaredLayerKeys = new Set<string>();

    for (const item of (layersRaw ?? []) as unknown[]) {
        const layerKey = isObject(item) ? own(item, 'key') : undefined;
        const media = isObject(item) ? own(item, 'media') : undefined;
        const rect = isObject(item) ? parseRect(item, context.size) : null;
        const url = resolveUrl(context.media, media);

        if (isKey(layerKey)) {
            declaredLayerKeys.add(layerKey);
        }

        if (!isObject(item) || !isKey(layerKey) || layerKeys.has(layerKey) || rect === null || url === null) {
            context.count.drop();
            continue;
        }

        const label = text(own(item, 'label'), SCENE_LIMITS.labelChars).trim();

        urls.set(media as string, url);
        layerKeys.add(layerKey);
        layers.push({
            key: layerKey,
            media: media as string,
            ...rect,
            label: label === '' ? null : label,
            hidden: own(item, 'hidden') === true,
        });
    }

    const hotspots: SceneHotspot[] = [];
    const hotspotKeys = new Set<string>();

    for (const item of (hotspotsRaw ?? []) as unknown[]) {
        const spotKey = isObject(item) ? own(item, 'key') : undefined;
        const rect = isObject(item) ? parseRect(item, context.size) : null;
        const stepsRaw = isObject(item) ? own(item, 'steps') : undefined;
        const layerRaw = isObject(item) ? own(item, 'layer') : undefined;

        if (
            !isObject(item) ||
            !isKey(spotKey) ||
            hotspotKeys.has(spotKey) ||
            rect === null ||
            (Array.isArray(stepsRaw) && stepsRaw.length > SCENE_LIMITS.stepsPerHotspot)
        ) {
            context.count.drop();
            continue;
        }

        // `layer` is part of the format: a hotspot without it, or on a layer the slide does not have, is a
        // malformed slide (the server refuses it). A hotspot on a layer that was only left out has nothing to sit on.
        if (layerRaw === undefined || (layerRaw !== null && (typeof layerRaw !== 'string' || !isKey(layerRaw)))) {
            return null;
        }

        if (layerRaw !== null && !declaredLayerKeys.has(layerRaw)) {
            return null;
        }

        if (layerRaw !== null && !layerKeys.has(layerRaw)) {
            context.count.drop();
            continue;
        }

        const jumpRaw = own(item, 'jump');
        const jump = jumpRaw === null || jumpRaw === undefined ? null : parseJump(jumpRaw, context.slideKeys);
        const steps = parseSteps(stepsRaw, layerKeys, SCENE_LIMITS.stepsPerHotspot, context.count);

        if (jumpRaw !== null && jumpRaw !== undefined && jump === null) {
            context.count.drop();
        }

        if (jump === null && steps.length === 0) {
            context.count.drop();
            continue;
        }

        hotspotKeys.add(spotKey);
        hotspots.push({
            key: spotKey,
            ...rect,
            label: text(own(item, 'label'), SCENE_LIMITS.labelChars).trim(),
            jump,
            steps,
            layer: layerRaw,
        });
    }

    const animations: SceneAnimation[] = [];

    for (const item of (animationsRaw ?? []) as unknown[]) {
        const layer = isObject(item) ? own(item, 'layer') : undefined;
        const effect = isObject(item) ? parseEffect(own(item, 'effect')) : null;

        if (!isObject(item) || typeof layer !== 'string' || !layerKeys.has(layer) || effect === null) {
            context.count.drop();
            continue;
        }

        animations.push({ layer, effect });
    }

    const onEnter = parseSteps(onEnterRaw, layerKeys, SCENE_LIMITS.onEnterSteps, context.count);

    // Motion safety (D-244/D-248): the server refuses a slide whose layers flash or shake more than 3 times a second,
    // however its effects, delays, repeats and steps are combined. A scene written around the server must not strobe
    // either: what the check names is left out and the rest plays (see `withoutUnsafeMotion` for exactly what).
    const calm = withoutUnsafeMotion({ layers, hotspots, animations, onEnter });

    context.count.dropped += calm.dropped;
    urls.forEach((url, ref) => context.urls.set(ref, url));

    return {
        key,
        alt: text(own(raw, 'alt'), SCENE_LIMITS.altChars),
        altAuto: own(raw, 'altAuto') === true,
        base,
        layers,
        hotspots: calm.slide.hotspots,
        animations: calm.slide.animations,
        onEnter: calm.slide.onEnter,
    };
}

function parseSize(raw: unknown): { w: number; h: number } | null {
    if (!isObject(raw)) {
        return null;
    }

    const w = own(raw, 'w');
    const h = own(raw, 'h');
    const { sizeW, sizeH } = SCENE_LIMITS;

    return inRange(w, sizeW.min, sizeW.max) && inRange(h, sizeH.min, sizeH.max) ? { w, h } : null;
}

/** The start slide's (or else the first slide's) base picture of a scene that cannot be played. */
function posterOf(raw: Raw): ScenePoster | null {
    const media = own(raw, 'media');
    const slides = own(raw, 'slides');

    if (!isObject(media) || !Array.isArray(slides)) {
        return null;
    }

    const list = (slides as unknown[]).filter(isObject);
    const start = list.find((slide) => own(slide, 'key') === own(raw, 'start')) ?? list[0];
    const url = start === undefined ? null : resolveUrl(media, own(start, 'base'));

    return url === null ? null : { url, size: parseSize(own(raw, 'size')) };
}

/**
 * Reads a delivered scene. Never throws: anything unusable answers `{ ok: false }` with the poster, if any.
 */
export function parseScene(input: unknown): SceneParse {
    try {
        return parseSceneUnsafe(input);
    } catch {
        return { ok: false, poster: isObject(input) ? safePoster(input) : null };
    }
}

function safePoster(raw: Raw): ScenePoster | null {
    try {
        return posterOf(raw);
    } catch {
        return null;
    }
}

function parseSceneUnsafe(input: unknown): SceneParse {
    if (!isObject(input)) {
        return { ok: false, poster: null };
    }

    const fail = (): SceneParse => ({ ok: false, poster: posterOf(input) });
    const size = parseSize(own(input, 'size'));
    const slidesRaw = own(input, 'slides');
    const media = own(input, 'media');
    const start = own(input, 'start');

    if (
        own(input, 'v') !== SCENE_VERSION ||
        size === null ||
        !isObject(media) ||
        !Array.isArray(slidesRaw) ||
        slidesRaw.length === 0 ||
        slidesRaw.length > SCENE_LIMITS.slides ||
        !isKey(start)
    ) {
        return fail();
    }

    // The size limit is the stored scene's; the delivered `media` map is not part of it.
    if (utf8Length(JSON.stringify({ v: own(input, 'v'), size, start, slides: slidesRaw })) > SCENE_LIMITS.jsonBytes) {
        return fail();
    }

    // Jump targets must be slides that survive, so the keys are collected before the slides are read.
    const slideKeys = new Set<string>();

    for (const item of slidesRaw as unknown[]) {
        const key = isObject(item) ? own(item, 'key') : undefined;

        if (isKey(key) && resolveUrl(media, isObject(item) ? own(item, 'base') : undefined) !== null) {
            slideKeys.add(key);
        }
    }

    const count = new Counter();
    const urls = new Map<string, string>();
    const slides: SceneSlide[] = [];
    const seen = new Set<string>();

    for (const item of slidesRaw as unknown[]) {
        const slide = parseSlide(item, { size, media, urls, slideKeys, count });

        if (slide === null || seen.has(slide.key)) {
            count.drop();
            continue;
        }

        seen.add(slide.key);
        slides.push(slide);
    }

    if (!seen.has(start) || urls.size > SCENE_LIMITS.media) {
        return fail();
    }

    // A jump to a slide that was left out has nothing to go to.
    for (const slide of slides) {
        slide.hotspots = slide.hotspots.filter((hotspot) => {
            const to = hotspot.jump !== null && 'to' in hotspot.jump ? hotspot.jump.to : null;

            if (to === null || seen.has(to)) {
                return true;
            }

            hotspot.jump = null;
            count.drop();

            return hotspot.steps.length > 0;
        });
    }

    return {
        ok: true,
        parsed: { scene: { v: SCENE_VERSION, size, start, slides }, urls, dropped: count.dropped },
    };
}

/**
 * Hotspots in reading order, top to bottom and left to right: boxes that start within the top half of the row's
 * first box are one row, ordered by their left edge. This is also the tab order.
 *
 * A background box (`isBackground`: the whole-slide "next slide" button) is not a place on the page: it comes first,
 * in the order given, and never sets a row, or its half height would put every button of the upper half of the slide
 * into one row and read an answer grid column by column.
 */
export function readingOrder<T extends SceneRect>(items: readonly T[], isBackground?: (item: T) => boolean): T[] {
    if (isBackground !== undefined) {
        return [
            ...items.filter((item) => isBackground(item)),
            ...readingOrder(items.filter((item) => !isBackground(item))),
        ];
    }

    const byTop = [...items].sort((a, b) => a.y - b.y || a.x - b.x);
    const rows: T[][] = [];
    let rowTop = 0;
    let rowLimit = 0;

    for (const item of byTop) {
        if (rows.length === 0 || item.y >= rowLimit) {
            rows.push([item]);
            rowTop = item.y;
            rowLimit = rowTop + item.h / 2;
        } else {
            rows[rows.length - 1]!.push(item);
        }
    }

    return rows.flatMap((row) => row.sort((a, b) => a.x - b.x || a.y - b.y));
}
