/**
 * Builds one slide of a scene from what was read (slideXml.ts) and what was drawn (model.ts) (owner decision
 * O-16; format and rules: docs/interactive-slides.md, contract: components/slides/scene/types.ts).
 *
 * The rules, in short:
 * - A shape PowerPoint animates or reveals becomes a LAYER (a transparent picture of that shape alone, its
 *   drawn box plus 10 px, and wider where its text sticks out); everything else stays in the slide's BASE
 *   picture. Entrance-first shapes start hidden.
 *   A shape drawn above a layer (and overlapping it) becomes a layer too while the limits allow, so it stays
 *   above it; else the author is told (`layer_order`).
 * - A shape with a link, or that starts a click sequence, becomes a HOTSPOT over its tap area. A text link wins
 *   over a shape link on the same shape; a text with several different links gets one hotspot per linked run.
 *   Click sequences become steps (show/hide at a time after the click). A hotspot on a shape that is a layer
 *   carries that layer, so it is inert while the layer is hidden.
 * - A slide none of whose hotspots goes anywhere (that can be tapped: a button on a layer that nothing shows is
 *   inert) gets a full-slide "next slide" hotspot, as PowerPoint's click advances (unless the slide says it does
 *   not: then the author is told). When a slide has more than 24, the ones that lead on are kept first.
 * - Emphasis effects that start with the slide become animations (scale, fade, rotate; the several strokes of a
 *   Teeter are ONE rotate cycle); effects that start with the slide and show or hide a shape become `onEnter` steps.
 *   A picture never flashes or shakes more than 3 times a second (D-248): motion.ts slows, spaces or leaves out
 *   what PowerPoint's timing would do faster, and the author is told (`motion_calmed`).
 * - Everything else (other effects and behaviours, effects that wait for a click on the slide or for a second
 *   click on a shape, links that do not resolve or lead outside, shapes inside groups, transitions, sound, video)
 *   is reported as a note and left out. Nothing is dropped silently and nothing is guessed: a shape that cannot
 *   be found, or an effect that cannot be expressed, stays in the base picture exactly as PowerPoint draws it at
 *   the start. Shapes hidden in PowerPoint's Selection Pane (also inside a group: pptxDeck.ts takes those out of
 *   the slide before it is drawn), and shapes the renderer could only draw as an error box, are not drawn at all.
 * - Identical pictures (same bytes, by SHA-256) are made once and shared.
 */
import {
    type ConversionNote,
    SCENE_LIMITS,
    SCENE_NEXT_HOTSPOT_KEY,
    type SceneAnimation,
    type SceneEffect,
    type SceneHotspot,
    type SceneImageDraft,
    type SceneJump,
    type SceneLayer,
    type SceneRect,
    type SceneSlide,
    type SceneStep,
} from '@/components/slides/scene/types';

import type { PptxSlideInfo } from '../pptxPackage';
import { layerBox, overlapShare, readingOrder, type SceneSize, tapArea } from './geometry';
import type { DrawnNode, Picture, RunRef, SceneFallbackTexts, SlideDrawing } from './model';
import { calmMotion } from './motion';
import type { ParsedSlide, SlideLink, TimingBehaviour, TimingEffect } from './slideXml';
import { type AltShape, cleanSubject, cleanText, deriveAlt, firstText, withNumber } from './text';

// ——— Notes ———

type Level = ConversionNote['level'];
type Code = ConversionNote['code'];

/** Collects the converter's notes, each (slide, code, subject, detail) once. */
export class NoteSink {
    readonly list: ConversionNote[] = [];
    private readonly seen = new Set<string>();

    add(slide: number | null, level: Level, code: Code, detail: string, name: string | null = null): void {
        // A shape's name comes from the file and is printed among the Studio's own words: control, bidirectional and
        // invisible characters are taken out here, where the note is made (C3-7).
        const subject = name === null ? null : cleanSubject(name);
        const key = `${slide ?? ''}|${code}|${subject ?? ''}|${detail}`;

        if (!this.seen.has(key)) {
            this.seen.add(key);
            this.list.push({ slide, level, code, detail, subject });
        }
    }
}

// ——— Pictures ———

/** Makes identical pictures once: a picture with the same SHA-256 as one already made is that one. */
export class PictureStore {
    readonly images: SceneImageDraft[] = [];
    private readonly byDigest = new Map<string, string>();

    constructor(private readonly hash: (blob: Blob) => Promise<string>) {}

    /** The local id of the picture (new, or the identical one made before). */
    async add(picture: Picture): Promise<string> {
        const digest = await this.hash(picture.blob);
        const known = this.byDigest.get(digest);

        if (known !== undefined) {
            return known;
        }

        const id = `p${this.images.length + 1}`;
        this.byDigest.set(digest, id);
        this.images.push({ id, blob: picture.blob, mime: picture.mime, width: picture.width, height: picture.height });

        return id;
    }
}

// ——— Links ———

/** What a link leads to, once the deck has been looked at (convert.ts decides; the builder only follows). */
export type LinkOutcome =
    | { kind: 'jump'; jump: SceneJump }
    /** An address outside the file. */
    | { kind: 'external' }
    /** PowerPoint's own "no action". */
    | { kind: 'none' }
    /** A program, a file, a macro or an embedded object: never run. */
    | { kind: 'program' }
    /** An action (or a jump name) the player does not know. */
    | { kind: 'unknown'; action: string }
    /** A slide link that leads nowhere (the slide is not in the file, or none is named). */
    | { kind: 'unresolved'; why: string };

export interface BuildContext {
    size: SceneSize;
    notes: NoteSink;
    pictures: PictureStore;
    /** The words used when a deck gives none, in the author's language. */
    texts: SceneFallbackTexts;
    /** The fewest scene pixels a layer spans on a side so that its picture is large enough for the server. */
    minLayerSide: number;
}

export interface SlideInput {
    /** The slide's number in the presentation, from 1. */
    number: number;
    key: string;
    info: PptxSlideInfo;
    parsed: ParsedSlide;
    drawing: SlideDrawing;
    resolve: (link: SlideLink) => LinkOutcome;
    /** The presentation number of the slide with this key (for naming a button that has no text). */
    slideNumberOfKey: (key: string) => number | null;
    /** Where a click anywhere on this slide goes: the next visible slide kept, or the end of the scene. */
    nextJump: SceneJump;
}

// ——— Timing: what a scene can carry ———

interface PlannedStep {
    at: number;
    op: 'show' | 'hide';
    spid: string;
}

interface PlannedAnimation {
    spid: string;
    effect: SceneEffect;
}

interface Plan {
    /** Steps that start with a click on a shape, by that shape's id. */
    clicks: Map<string, PlannedStep[]>;
    onEnter: PlannedStep[];
    animations: PlannedAnimation[];
    /** The first thing PowerPoint does to a shape's visibility: `visible` is an entrance, so the shape starts hidden. */
    firstVisibility: Map<string, 'visible' | 'hidden'>;
    /** The shapes the plan carries something for, in the order the timing tree first names them. */
    order: string[];
}

const MAX_MS = SCENE_LIMITS.maxMs;
const finite = (value: number | null | undefined): value is number =>
    typeof value === 'number' && Number.isFinite(value);

function repeatOf(effect: TimingEffect, behaviour: TimingBehaviour): number | 'indefinite' {
    // PowerPoint puts the repeat on the effect; a behaviour's own count counts when the effect has none.
    return effect.repeat !== 1 ? effect.repeat : (behaviour.repeat ?? 1);
}

/** A whole number of cycles, 1 to 1000, or "indefinite". */
function sceneRepeat(repeat: number | 'indefinite'): number | 'indefinite' {
    if (repeat === 'indefinite') {
        return 'indefinite';
    }

    return Math.min(SCENE_LIMITS.maxRepeat, Math.max(1, Math.round(repeat)));
}

/**
 * An effect that runs more than one cycle has a cycle of at least `minCycleMs`: a faster one is slowed to that,
 * keeping the whole duration about the same by running proportionally fewer cycles (a whole number of them).
 */
function withCycleFloor(dur: number, repeat: number | 'indefinite'): { dur: number; repeat: number | 'indefinite' } {
    const floor = SCENE_LIMITS.minCycleMs;

    if (repeat === 1 || dur >= floor) {
        return { dur, repeat };
    }

    return {
        dur: floor,
        repeat:
            repeat === 'indefinite'
                ? 'indefinite'
                : Math.min(SCENE_LIMITS.maxRepeat, Math.max(1, Math.round((repeat * dur) / floor))),
    };
}

const roundTo = (value: number, factor: number) => Math.round(value * factor) / factor;

/**
 * Keyframes as the scene holds them: offsets rounded to 4 decimals and values to `valueFactor`, THEN checked: the
 * first offset 0, the last 1, strictly ascending (a frame that rounds onto the one before it is dropped), 2 to 8
 * of them. Null when the frames cannot be made so.
 */
function tidyKeyframes(frames: readonly [number, number][], valueFactor: number): [number, number][] | null {
    const first = frames[0];
    const last = frames.at(-1);

    if (first === undefined || last === undefined || Math.abs(first[0]) > 1e-9 || Math.abs(last[0] - 1) > 1e-9) {
        return null;
    }

    const kept: [number, number][] = [[0, roundTo(first[1], valueFactor)]];

    for (const [offset, value] of frames.slice(1, -1)) {
        const rounded = roundTo(offset, 10_000);

        if (rounded > kept.at(-1)![0] && rounded < 1) {
            kept.push([rounded, roundTo(value, valueFactor)]);
        }
    }

    kept.push([1, roundTo(last[1], valueFactor)]);

    return kept.length >= SCENE_LIMITS.minKeyframes && kept.length <= SCENE_LIMITS.fadeKeyframes ? kept : null;
}

/**
 * The keyframes of a cycle that is played and then played back (PowerPoint's "Rewind when done playing"): the same
 * frames in the first half of the new cycle, the same frames in reverse in the second, so it ends where it began.
 * Null when that needs more frames than a scene holds.
 */
function withRewind(frames: readonly [number, number][], valueFactor: number): [number, number][] | null {
    const forward = frames.map(([offset, value]): [number, number] => [offset / 2, value]);
    const back = frames
        .slice(0, -1)
        .reverse()
        .map(([offset, value]): [number, number] => [1 - offset / 2, value]);

    return tidyKeyframes([...forward, ...back], valueFactor);
}

/** `0, 0; .2, .5; .8, .5; 1, 0` → keyframes, or null when it is not a usable time function. */
function fadeFrames(tmFilter: string | null, entering: boolean): [number, number][] | null {
    if (tmFilter === null) {
        return null;
    }

    const frames: [number, number][] = [];

    for (const pair of tmFilter.split(';')) {
        const [offset, progress] = pair.split(',').map((value) => Number(value.trim()));

        if (!finite(offset) || !finite(progress) || offset < 0 || offset > 1 || progress < 0 || progress > 1) {
            return null;
        }

        const previous = frames.at(-1);

        if (previous !== undefined && offset < previous[0]) {
            return null;
        }

        // "out" fades from visible to invisible along the function; "in" the other way round.
        frames.push([offset, entering ? progress : 1 - progress]);
    }

    return tidyKeyframes(frames, 1000);
}

function describe(effect: TimingEffect): string {
    return `effect ${effect.id} (${effect.presetClass}, preset ${effect.presetId})`;
}

function noteShape(plan: Plan, spid: string): void {
    if (!plan.order.includes(spid)) {
        plan.order.push(spid);
    }
}

/** A refusal: the reason an effect cannot be carried, and the shape it acts on (for the note's subject). */
interface Refusal {
    spid: string | null;
    why: string;
}

interface Stroke {
    /** Milliseconds after the effect starts. */
    at: number;
    dur: number;
    /** Degrees, added to the angle the shape has. */
    deg: number;
}

/** The angle (degrees) after `time` ms of the strokes, each turning evenly over its own stretch. */
const angleAt = (strokes: readonly Stroke[], time: number) =>
    strokes.reduce((sum, stroke) => sum + stroke.deg * Math.min(1, Math.max(0, (time - stroke.at) / stroke.dur)), 0);

/**
 * ONE rotate effect for all the strokes of an effect on a shape (PowerPoint's Teeter is five of them): the angle
 * over one cycle, from the effect's start to the end of its last stroke, as keyframes. Every repeat plays the whole
 * cycle again. A cycle that is to repeat must end where it began (a Teeter does, 0 → -a → +a → 0); one that does not
 * is refused, never closed by guessing.
 *
 * `rewind` is PowerPoint's "Rewind when done playing" on a single turn: the turn is played and then played back
 * (the same time again), so the cycle ends where it began and a Spin of 90° does not stay turned.
 */
function rotateOf(
    effect: TimingEffect,
    spid: string,
    strokes: readonly Stroke[],
    repeat: number | 'indefinite',
    rewind = false,
): PlannedAnimation | string {
    const times = [...new Set([0, ...strokes.flatMap((stroke) => [stroke.at, stroke.at + stroke.dur])])].sort(
        (a, b) => a - b,
    );
    const turnEnd = times.at(-1)!;
    const cycle = rewind ? turnEnd + strokes[0]!.dur : turnEnd;

    if (!(cycle >= 1) || cycle > MAX_MS) {
        return 'its turns take longer than 60 seconds';
    }

    if (!finite(effect.delay) || effect.delay < 0 || effect.delay > MAX_MS) {
        return 'its start is outside 0 to 60 seconds';
    }

    const frames: [number, number][] = times.map((time) => [time / cycle, angleAt(strokes, time)]);

    if (rewind) {
        frames.push([1, 0]);
    }

    if (frames.some(([, degrees]) => Math.abs(degrees) > 360 + 1e-6)) {
        return 'its turn is outside -360 to 360 degrees';
    }

    // Take out the points that lie on the line between their neighbours.
    const corners = frames.filter((frame, index) => {
        const before = frames[index - 1];
        const after = frames[index + 1];

        return (
            before === undefined ||
            after === undefined ||
            Math.abs(
                (frame[0] - before[0]) * (after[1] - before[1]) - (frame[1] - before[1]) * (after[0] - before[0]),
            ) > 1e-6
        );
    });
    const net = corners.at(-1)![1];
    const repeating = repeat === 'indefinite' || repeat > 1;

    if (Math.abs(net) <= 0.5) {
        corners[corners.length - 1] = [1, 0];
    } else if (repeating && Math.abs(Math.abs(net) - 360) > 0.5) {
        return 'its turns do not end where they began, so they cannot repeat';
    } else if (Math.abs(Math.abs(net) - 360) <= 0.5) {
        corners[corners.length - 1] = [1, Math.sign(net) * 360];
    }

    const keyframes = tidyKeyframes(corners, 100);

    if (keyframes === null) {
        return `its turns need more than ${SCENE_LIMITS.fadeKeyframes} steps`;
    }

    const timed = withCycleFloor(Math.round(cycle), sceneRepeat(repeat));

    return {
        spid,
        effect: { kind: 'rotate', keyframes, dur: timed.dur, repeat: timed.repeat, delay: Math.round(effect.delay) },
    };
}

/**
 * The scene effects for the behaviours of one emphasis effect, or the reasons they cannot be carried. The turns of
 * one shape are one effect (`rotateOf`), the others are one each.
 */
function animationsOf(effect: TimingEffect): (PlannedAnimation | Refusal)[] {
    const out: (PlannedAnimation | Refusal)[] = [];
    const turns = new Map<
        string,
        { strokes: Stroke[]; rewinds: boolean[]; index: number; behaviour: TimingBehaviour }
    >();
    const turnRefusals = new Map<string, string>();
    const valid = (dur: number) => finite(dur) && dur >= 1 && dur <= MAX_MS;

    for (const behaviour of effect.behaviours) {
        const { spid } = behaviour;

        if (spid === null || behaviour.partial) {
            out.push({
                spid,
                why: spid === null ? 'it acts on something that is not a shape' : 'it acts on a part of the shape',
            });
            continue;
        }

        const delay = effect.delay + behaviour.delay;
        const refuse = (why: string) => out.push({ spid, why });

        if (behaviour.type === 'animRot') {
            // Several strokes are one effect: judged together after the loop.
            const turn = turns.get(spid) ?? { strokes: [], rewinds: [], index: out.length, behaviour };

            if (!turns.has(spid)) {
                turns.set(spid, turn);
                out.push({ spid, why: 'placeholder' });
            }

            if (behaviour.byDeg === null || !finite(behaviour.byDeg) || Math.abs(behaviour.byDeg) > 360) {
                turnRefusals.set(spid, 'its turn is outside -360 to 360 degrees');
            } else if (!valid(behaviour.dur)) {
                turnRefusals.set(spid, 'its duration is outside 1 ms to 60 seconds');
            } else if (!finite(delay) || delay < 0 || delay > MAX_MS || behaviour.delay > MAX_MS) {
                turnRefusals.set(spid, 'its start is outside 0 to 60 seconds');
            } else {
                turn.strokes.push({
                    at: Math.round(behaviour.delay),
                    dur: Math.round(behaviour.dur),
                    deg: behaviour.byDeg,
                });
                turn.rewinds.push(behaviour.autoRev);
            }

            continue;
        }

        if (!finite(delay) || delay < 0 || delay > MAX_MS) {
            refuse('its start is outside 0 to 60 seconds');
            continue;
        }

        const repeat = sceneRepeat(repeatOf(effect, behaviour));

        if (behaviour.type === 'animScale') {
            const by = behaviour.by;

            if (by === null || by.some((factor) => !finite(factor) || factor < 0.1 || factor > 4)) {
                refuse('its scale is outside 0.1 to 4 times');
            } else if (!valid(behaviour.dur)) {
                refuse('its duration is outside 1 ms to 60 seconds');
            } else {
                const timed = withCycleFloor(Math.round(behaviour.dur), repeat);

                out.push({
                    spid,
                    effect: {
                        kind: 'scale',
                        by: [roundTo(by[0], 1000), roundTo(by[1], 1000)],
                        dur: timed.dur,
                        autoRev: behaviour.autoRev,
                        repeat: timed.repeat,
                        delay: Math.round(delay),
                    },
                });
            }
        } else if (behaviour.type === 'animEffect') {
            const keyframes =
                behaviour.filter === 'fade' ? fadeFrames(behaviour.tmFilter, behaviour.transition === 'in') : null;

            if (behaviour.filter !== 'fade') {
                refuse(`its effect is "${behaviour.filter ?? 'unknown'}", only fade is carried over`);
            } else if (keyframes === null) {
                refuse('its fade has no usable time function');
            } else if (!valid(behaviour.dur)) {
                refuse('its duration is outside 1 ms to 60 seconds');
            } else {
                // "Rewind when done playing": the fade is played and then played back, as one cycle twice as long.
                const there = behaviour.autoRev ? withRewind(keyframes, 1000) : keyframes;
                const duration = Math.round(behaviour.dur) * (behaviour.autoRev ? 2 : 1);

                if (there === null || duration > MAX_MS) {
                    refuse('it fades back when done playing, which needs more steps or time than a scene holds');
                } else {
                    const timed = withCycleFloor(duration, repeat);

                    out.push({
                        spid,
                        effect: {
                            kind: 'fade',
                            keyframes: there,
                            dur: timed.dur,
                            repeat: timed.repeat,
                            delay: Math.round(delay),
                        },
                    });
                }
            }
        } else {
            refuse(`its behaviour "${behaviour.type}" is not carried over (only scale, fade and rotate are)`);
        }
    }

    for (const [spid, turn] of turns) {
        const refused = turnRefusals.get(spid);
        const rewinding = turn.rewinds.some(Boolean);
        // A single turn can be played back; several turns that each rewind (or only some of them) cannot be told apart
        // from what PowerPoint does, so they are not guessed.
        const result =
            refused ??
            (rewinding && (turn.strokes.length !== 1 || !turn.rewinds.every(Boolean))
                ? 'it turns back when done playing, which is only carried over for a single turn'
                : rotateOf(effect, spid, turn.strokes, repeatOf(effect, turn.behaviour), rewinding));

        out[turn.index] = typeof result === 'string' ? { spid, why: result } : result;
    }

    return out;
}

const isRefusal = (item: PlannedAnimation | Refusal): item is Refusal => 'why' in item;

/**
 * Sorts the slide's timing tree into what a scene can carry and what it cannot, reporting the latter. An effect
 * that cannot be carried leaves its shape alone (visible, still), so nothing PowerPoint shows is lost silently.
 */
function planTiming(
    effects: readonly TimingEffect[],
    shapeName: (spid: string) => string,
    subjectOf: (spid: string | null) => string | null,
    report: (level: Level, code: Code, detail: string, subject: string | null) => void,
): Plan {
    const plan: Plan = { clicks: new Map(), onEnter: [], animations: [], firstVisibility: new Map(), order: [] };
    const unsupported = (detail: string, spid: string | null) =>
        report('unsupported', 'animation_unsupported', detail, subjectOf(spid));
    const name = (spid: string | null) => (spid === null ? 'the slide' : `"${shapeName(spid)}"`);

    for (const effect of effects) {
        const click = effect.trigger?.on === 'click' ? effect.trigger.spid : null;
        const subject = effect.behaviours.find((behaviour) => behaviour.spid !== null)?.spid ?? click;

        if (effect.seqType === null) {
            unsupported(`${describe(effect)} is not part of a sequence the converter knows`, subject);
            continue;
        }

        if (effect.trigger?.on === 'other') {
            unsupported(`${describe(effect)} starts with "${effect.trigger.evt}", not a click on a shape`, subject);
            continue;
        }

        if (click !== null && effect.waitsForClick) {
            unsupported(
                `${describe(effect)} waits for a second click on ${name(click)}: a click here does one thing, once`,
                click,
            );
            continue;
        }

        if (click === null && effect.waitsForClick) {
            unsupported(`${describe(effect)} waits for a click on the slide`, subject);
            continue;
        }

        if (click === null && !effect.startsWithSlide) {
            unsupported(`${describe(effect)} does not start with the slide`, subject);
            continue;
        }

        if (effect.presetClass === 'emph') {
            if (click !== null) {
                unsupported(
                    `${describe(effect)} on a click of ${name(click)}: only show and hide are carried over`,
                    click,
                );
                continue;
            }

            for (const animation of animationsOf(effect)) {
                if (isRefusal(animation)) {
                    unsupported(`${describe(effect)} on ${name(animation.spid)}: ${animation.why}`, animation.spid);
                    continue;
                }

                plan.animations.push(animation);
                noteShape(plan, animation.spid);
            }

            continue;
        }

        if (effect.presetClass !== 'entr' && effect.presetClass !== 'exit') {
            unsupported(`${describe(effect)} is a "${effect.presetClass}" effect`, subject);
            continue;
        }

        // Entrance and exit: the change of visibility is carried; how it looks (fade, fly, wipe) is not.
        for (const behaviour of effect.behaviours) {
            const at = effect.delay + behaviour.delay;

            if (behaviour.type !== 'set') {
                report(
                    'warning',
                    'animation_unsupported',
                    `${describe(effect)} on ${name(behaviour.spid)}: its ${behaviour.type}${behaviour.filter ? ` "${behaviour.filter}"` : ''} is not carried over; the shape ${effect.presetClass === 'entr' ? 'appears' : 'disappears'} at once`,
                    subjectOf(behaviour.spid),
                );
                continue;
            }

            const visibility = behaviour.attr.includes('style.visibility') ? behaviour.value : null;

            if (behaviour.spid === null || behaviour.partial) {
                unsupported(
                    `${describe(effect)}: it acts on ${behaviour.spid === null ? 'something that is not a shape' : `a part of ${name(behaviour.spid)}`}`,
                    behaviour.spid,
                );
                continue;
            }

            if (visibility !== 'visible' && visibility !== 'hidden') {
                unsupported(
                    `${describe(effect)} on ${name(behaviour.spid)}: it sets "${behaviour.attr.join(', ')}"`,
                    behaviour.spid,
                );
                continue;
            }

            if (!finite(at) || at < 0 || at > MAX_MS) {
                unsupported(
                    `${describe(effect)} on ${name(behaviour.spid)}: its time is outside 0 to 60 seconds`,
                    behaviour.spid,
                );
                continue;
            }

            const step: PlannedStep = {
                at: Math.round(at),
                op: visibility === 'visible' ? 'show' : 'hide',
                spid: behaviour.spid,
            };

            if (click === null) {
                plan.onEnter.push(step);
            } else if (plan.clicks.has(click)) {
                plan.clicks.get(click)!.push(step);
            } else {
                plan.clicks.set(click, [step]);
            }

            if (!plan.firstVisibility.has(step.spid)) {
                plan.firstVisibility.set(step.spid, visibility);
            }

            noteShape(plan, step.spid);
        }
    }

    return plan;
}

// ——— Keys ———

/** A key for a shape id: `l15`, `h18`. An id that is not a plain number gets a counter, so keys stay valid and unique. */
function keyFor(prefix: 'l' | 'h', spid: string, used: Set<string>): string {
    let key = /^\d{1,14}$/.test(spid) ? `${prefix}${spid}` : `${prefix}x${used.size + 1}`;

    while (used.has(key)) {
        key = `${prefix}x${used.size + 1}${used.size}`;
    }

    used.add(key);

    return key;
}

/** The key of the full-slide "next" hotspot: it cannot clash with the others, which are `h` and digits or `hx…`. */
export const NEXT_HOTSPOT_KEY = SCENE_NEXT_HOTSPOT_KEY;

// ——— Labels ———

/** The name of a button that has no text of its own, from where it leads; null when the words do not say. */
function jumpLabel(
    jump: SceneJump | null,
    texts: SceneFallbackTexts,
    slideNumberOfKey: (key: string) => number | null,
): string | null {
    if (jump === null) {
        return null;
    }

    if ('rel' in jump) {
        return jump.rel === 'next' ? texts.next : (texts.jumps?.[jump.rel] ?? null);
    }

    if ('end' in jump) {
        return texts.jumps?.end ?? null;
    }

    const number = slideNumberOfKey(jump.to);

    return number === null ? null : withNumber(texts.slideNumber, (texts.formatNumber ?? String)(number));
}

// ——— The slide ———

interface Candidate {
    spid: string;
    jump: SceneJump | null;
    /** The linked words, for a link in the text. */
    linkText: string;
    tooltip: string;
    steps: PlannedStep[];
    /** The linked run, when the shape's text holds several different links: one candidate per run. */
    run: RunRef | null;
}

const sameJump = (a: SceneJump, b: SceneJump) => JSON.stringify(a) === JSON.stringify(b);

/**
 * The slide's hotspot candidates. A shape with a usable link or a click sequence has one; a shape's text link wins
 * over its own link. When a shape's text holds several different links, each linked run is a candidate of its own
 * (`run`), placed by where its words were drawn; `firstOnly` keeps the single candidate to fall back on when the
 * words cannot be found.
 */
function candidatesOf(
    input: SlideInput,
    plan: Plan,
    cx: BuildContext,
    shapeName: (spid: string) => string,
    subjectOf: (spid: string | null) => string | null,
    dead: ReadonlySet<string>,
): { found: Map<string, Candidate[]>; firstOnly: Map<string, Candidate> } {
    const found = new Map<string, Candidate[]>();
    const firstOnly = new Map<string, Candidate>();
    const bySpid = new Map<string, SlideLink[]>();
    const add = (level: Level, code: Code, detail: string, spid: string | null) =>
        cx.notes.add(input.number, level, code, detail, subjectOf(spid));

    for (const link of input.parsed.links) {
        if (link.spid === null) {
            add('unsupported', 'link_unresolved', 'a link on a shape that cannot be found', null);
            continue;
        }

        // A link on a shape that is not drawn (hidden in the Selection Pane, or only an error box) goes nowhere, quietly.
        if (!dead.has(link.spid)) {
            const list = bySpid.get(link.spid);

            if (list === undefined) {
                bySpid.set(link.spid, [link]);
            } else {
                list.push(link);
            }
        }
    }

    for (const [spid, links] of bySpid) {
        const text = links.filter((link) => link.level === 'text');
        const own = links.filter((link) => link.level === 'shape');
        const name = `"${shapeName(spid)}"`;
        const jumps: { link: SlideLink; jump: SceneJump }[] = [];

        for (const link of text.length > 0 ? text : own) {
            const outcome = input.resolve(link);

            if (outcome.kind === 'jump') {
                jumps.push({ link, jump: outcome.jump });
            } else if (outcome.kind === 'external') {
                add('warning', 'link_external_ignored', `${name}: a link to an address outside the file`, spid);
            } else if (outcome.kind === 'program') {
                add('unsupported', 'link_program_ignored', `${name}: a link to a program, a file or a macro`, spid);
            } else if (outcome.kind === 'unknown') {
                add('unsupported', 'link_action_unknown', `${name}: its action "${outcome.action}" is not known`, spid);
            } else if (outcome.kind === 'unresolved') {
                add('unsupported', 'link_unresolved', `${name}: ${outcome.why}`, spid);
            }
        }

        const first = jumps[0];

        if (first === undefined) {
            continue;
        }

        const shapeOutcome = text.length > 0 && own.length > 0 ? input.resolve(own[0]!) : null;

        if (shapeOutcome?.kind === 'jump' && !sameJump(shapeOutcome.jump, first.jump)) {
            add(
                'warning',
                'link_unresolved',
                `${name}: the shape's own link differs from the link in its text; only the text link is kept`,
                spid,
            );
        }

        const single: Candidate = {
            spid,
            jump: first.jump,
            linkText: first.link.level === 'text' ? first.link.text : '',
            tooltip: first.link.tooltip,
            steps: [],
            run: null,
        };

        firstOnly.set(spid, single);

        if (first.link.level === 'text' && jumps.some(({ jump }) => !sameJump(jump, first.jump))) {
            found.set(
                spid,
                jumps.map(({ link, jump }) => ({
                    spid,
                    jump,
                    linkText: link.text,
                    tooltip: link.tooltip,
                    steps: [],
                    run: { text: link.text, occurrence: link.occurrence },
                })),
            );
        } else {
            found.set(spid, [single]);
        }
    }

    for (const [spid, steps] of plan.clicks) {
        const existing = found.get(spid);

        if (existing === undefined) {
            const only: Candidate = { spid, jump: null, linkText: '', tooltip: '', steps: [...steps], run: null };

            found.set(spid, [only]);
            firstOnly.set(spid, only);
        } else {
            // A click anywhere on the shape runs its steps: every hotspot of the shape carries them.
            const alone = firstOnly.get(spid);

            for (const candidate of new Set(alone === undefined ? existing : [...existing, alone])) {
                candidate.steps.push(...steps);
            }
        }
    }

    return { found, firstOnly };
}

/** Whether two boxes share more than an edge. */
function overlaps(a: SceneRect, b: SceneRect): boolean {
    return (
        Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x) > 1 &&
        Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y) > 1
    );
}

/** Two linked runs of one text whose boxes share more than this part of the smaller one were not told apart. */
const RUNS_APART = 0.5;

/** The box a drawn shape paints in: its own box when it paints something, else its text; null when it paints nothing. */
function paintBox(node: DrawnNode): SceneRect | null {
    return node.metrics.filled ? node.metrics.rect : node.metrics.textRect;
}

export async function buildSlide(input: SlideInput, cx: BuildContext): Promise<SceneSlide> {
    const { number, parsed, drawing, info } = input;
    const { texts } = cx;
    const format = texts.formatNumber ?? String;
    const note = (level: Level, code: Code, detail: string, subject: string | null = null) =>
        cx.notes.add(number, level, code, detail, subject);
    const shapes = new Map(parsed.shapes.map((shape) => [shape.id, shape]));
    const shapeName = (spid: string) => shapes.get(spid)?.name || `shape ${spid}`;
    const subjectOf = (spid: string | null) => (spid === null ? null : shapes.get(spid)?.name || null);
    const unreliable = info.legacyFonts.length > 0;
    const nodeOf = (spid: string): DrawnNode | undefined => drawing.nodes.find((node) => node.id === spid);

    // What a scene cannot carry at all.
    if (parsed.media.transition !== null || parsed.media.advanceAfterMs !== null) {
        const advance = parsed.media.advanceAfterMs;

        note(
            'info',
            'transition_ignored',
            [
                parsed.media.transition === null ? null : `transition: ${parsed.media.transition}`,
                advance === null ? null : `moves on by itself after ${Math.round(advance / 1000)} s`,
            ]
                .filter((part) => part !== null)
                .join('; '),
        );
    }

    if (parsed.media.audio) {
        note('unsupported', 'narration_ignored', 'the slide has recorded sound or narration');
    }

    if (parsed.media.video) {
        note('unsupported', 'video_ignored', 'the slide has a video');
    }

    if (drawing.mappingRepaired) {
        note(
            'warning',
            'animation_unsupported',
            'the drawn shapes did not line up with the file; shapes were looked up by their boxes',
        );
    }

    if (parsed.timing.truncated) {
        note(
            'warning',
            'animation_unsupported',
            'the slide has more animation rules than the converter reads; the rest were left out',
        );
    }

    if (parsed.linksTruncated) {
        note(
            'unsupported',
            'link_unresolved',
            'the slide has more links in its text than the converter reads; the rest are not carried over',
        );
    }

    // Shapes that are not drawn: hidden in the Selection Pane (silently: the author chose that), or only drawn as the
    // renderer's own error box (reported: a picture the converter cannot read).
    const dead = new Set<string>();

    for (const node of drawing.nodes) {
        if (node.id === '') {
            continue;
        }

        if (shapes.get(node.id)?.hidden) {
            dead.add(node.id);
        } else if (node.failed || node.metrics.placeholder) {
            dead.add(node.id);
            note(
                'warning',
                'shape_placeholder',
                `"${shapeName(node.id)}" could not be drawn (a picture the renderer cannot read, or a shape it fails on); it is left out`,
                subjectOf(node.id),
            );
        }
    }

    const plan = planTiming(parsed.timing.effects, shapeName, subjectOf, note);

    for (const spid of dead) {
        plan.clicks.delete(spid);
        plan.firstVisibility.delete(spid);
    }

    plan.order = plan.order.filter((spid) => !dead.has(spid));
    plan.onEnter = plan.onEnter.filter((step) => !dead.has(step.spid));
    plan.animations = plan.animations.filter((animation) => !dead.has(animation.spid));
    plan.clicks.forEach((steps, spid) =>
        plan.clicks.set(
            spid,
            steps.filter((step) => !dead.has(step.spid)),
        ),
    );

    const candidates = candidatesOf(input, plan, cx, shapeName, subjectOf, dead);

    /** Why a shape cannot be photographed or tapped, or null when it can. */
    const problemWith = (spid: string): string | null => {
        const node = nodeOf(spid);

        if (node === undefined) {
            return 'it is not a shape of the slide';
        }

        if (!node.located) {
            return 'it could not be found on the drawn slide';
        }

        return layerBox(node.metrics.rect, cx.size, cx.minLayerSide) === null ? 'it lies outside the slide' : null;
    };
    const refuse = (spid: string, why: string) => {
        if (shapes.get(spid)?.inGroup) {
            note(
                'unsupported',
                'shape_in_group',
                `"${shapeName(spid)}" is inside a group: what it does is not carried over, the group is drawn as it is`,
                subjectOf(spid),
            );
        } else {
            note('unsupported', 'animation_unsupported', `"${shapeName(spid)}": ${why}`, subjectOf(spid));
        }
    };

    // Layers: the shapes the plan names that can be photographed, at most 12; the rest stay in the base picture.
    const layerSpids: string[] = [];

    for (const spid of plan.order) {
        const problem = problemWith(spid);

        if (problem !== null) {
            refuse(spid, problem);
        } else if (layerSpids.length >= SCENE_LIMITS.layersPerSlide) {
            refuse(
                spid,
                `a slide may have ${SCENE_LIMITS.layersPerSlide} animated or revealed shapes; this one stays as drawn`,
            );
        } else {
            layerSpids.push(spid);
        }
    }

    // Layers are drawn above the whole base picture, so a shape PowerPoint draws above a layer (and over it) must be a
    // layer too, lowest first, to stay above it; the 12 layers are the limit.
    const layerNodes = layerSpids.map((spid) => nodeOf(spid)!);
    const promoted = new Set<string>();
    const stranded = new Set<string>();

    if (layerNodes.length > 0) {
        const candidatesAbove = drawing.nodes
            .filter(
                (node) =>
                    node.id !== '' &&
                    !dead.has(node.id) &&
                    !layerSpids.includes(node.id) &&
                    node.located &&
                    paintBox(node) !== null,
            )
            .sort((a, b) => a.index - b.index);

        for (let changed = true; changed;) {
            changed = false;

            for (const node of candidatesAbove) {
                if (promoted.has(node.id) || stranded.has(node.id)) {
                    continue;
                }

                const box = paintBox(node)!;
                const under = layerNodes.some(
                    (layer) => layer.index < node.index && overlaps(box, paintBox(layer) ?? layer.metrics.rect),
                );

                if (!under) {
                    continue;
                }

                if (layerNodes.length < SCENE_LIMITS.layersPerSlide && problemWith(node.id) === null) {
                    promoted.add(node.id);
                    layerNodes.push(node);
                    changed = true;
                } else {
                    stranded.add(node.id);
                }
            }
        }

        for (const spid of stranded) {
            note(
                'warning',
                'layer_order',
                `"${shapeName(spid)}" is drawn above an animated or revealed shape but cannot be kept above it (a slide may have ${SCENE_LIMITS.layersPerSlide} such shapes)`,
                subjectOf(spid),
            );
        }
    }

    layerNodes.sort((a, b) => a.index - b.index);
    const layerKeys = new Map<string, string>();
    const usedLayerKeys = new Set<string>();

    for (const node of layerNodes) {
        layerKeys.set(node.id, keyFor('l', node.id, usedLayerKeys));
    }

    /** Steps on layers that exist, each once, by time. */
    const stepsOf = (planned: readonly PlannedStep[]): SceneStep[] => {
        const seen = new Set<string>();
        const steps: SceneStep[] = [];

        for (const step of planned) {
            const layer = layerKeys.get(step.spid);
            const id = `${step.at}|${step.op}|${layer}`;

            if (layer !== undefined && !seen.has(id)) {
                seen.add(id);
                steps.push({ at: step.at, op: step.op, layer });
            }
        }

        return steps.sort((a, b) => a.at - b.at);
    };

    /** A text for a name, cleaned; tells the author when a web address was taken out of it. */
    const cleaned = (choices: Iterable<string>, max: number, spid: string | null): string | null => {
        const result = firstText(choices, max);

        if (result?.removedAddress) {
            note('info', 'text_cleaned', 'a web address was removed from a text used as a name', subjectOf(spid));
        }

        return result?.text ?? null;
    };

    // The pictures: the base without the layers' shapes (and the shapes that are not drawn), then each layer alone.
    const notDrawn = drawing.nodes.filter((node) => dead.has(node.id)).map((node) => node.index);
    const base = await cx.pictures.add(
        await drawing.capture.base([...layerNodes.map((node) => node.index), ...notDrawn]),
    );
    const layers: SceneLayer[] = [];

    for (const [ordinal, node] of layerNodes.entries()) {
        // The picture also holds text that sticks out of the shape, so it is not cut off at the shape's edge.
        const box = layerBox(node.metrics.rect, cx.size, cx.minLayerSide, node.metrics.textRect)!;
        const picture = await drawing.capture.layer(node.index, box);
        const hidden = !promoted.has(node.id) && plan.firstVisibility.get(node.id) === 'visible';
        let label: string | null = null;

        if (!promoted.has(node.id)) {
            label =
                cleaned(
                    [unreliable ? '' : node.metrics.text, shapes.get(node.id)?.descr ?? ''],
                    SCENE_LIMITS.labelChars,
                    node.id,
                ) ??
                (hidden
                    ? cleanText(withNumber(texts.picture, format(ordinal + 1)), SCENE_LIMITS.labelChars).text || null
                    : null);
        }

        layers.push({ key: layerKeys.get(node.id)!, media: await cx.pictures.add(picture), ...box, label, hidden });
    }

    // Text that does not fit its shape, or a word split over lines, differs from PowerPoint: tell the author. The text
    // is held against the box the file gives the shape: the renderer lets a text box grow with its text (the box
    // PowerPoint shows does not), so the drawn box alone would never be outgrown.
    for (const node of drawing.nodes) {
        const { rect, textRect, text, lines } = node.metrics;

        if (node.id === '' || dead.has(node.id) || !node.located || textRect === null) {
            continue;
        }

        const box = node.declared ?? rect;
        const outside =
            textRect.x < box.x - 8 ||
            textRect.y < box.y - 8 ||
            textRect.x + textRect.w > box.x + box.w + 8 ||
            textRect.y + textRect.h > box.y + box.h + 8;
        const split = (lines ?? 1) > 1 && text !== '' && !/\s/u.test(text);
        // Text that sticks out past the edge of the slide is cut off in every picture: more than a hint.
        const cut =
            outside &&
            (textRect.x < -8 ||
                textRect.y < -8 ||
                textRect.x + textRect.w > cx.size.w + 8 ||
                textRect.y + textRect.h > cx.size.h + 8);

        if (outside || split) {
            note(
                cut ? 'warning' : 'info',
                'text_overflow',
                `"${shapeName(node.id)}": ${cut ? 'its text lies partly outside the slide' : split ? 'a word is split over lines' : 'its text does not fit inside its shape'}`,
                subjectOf(node.id),
            );
        }
    }

    // Hotspots: the tap area and a name, in reading order, at most 24.
    const hotspots: SceneHotspot[] = [];
    const usedHotspotKeys = new Set<string>();
    /** The shape each hotspot sits on, by the hotspot's key. */
    const spidOfHotspot = new Map<string, string>();

    const pictureIds = parsed.shapes.filter((shape) => shape.isPicture).map((shape) => shape.id);
    const nameOfHotspot = (candidate: Candidate, node: DrawnNode): string => {
        const shape = shapes.get(candidate.spid);
        // PowerPoint's own names ("Rectangle: Rounded Corners 10", "Google Shape;123;p4") are English gibberish to a
        // screen reader: only a name an author wrote in the child's language is worth reading out.
        const authorName = shape !== undefined && /^[\x20-\x7e]*\d\s*$/u.test(shape.name) ? '' : (shape?.name ?? '');
        const choices = [
            unreliable ? '' : candidate.linkText,
            unreliable || candidate.run !== null ? '' : node.metrics.text,
            shape?.descr ?? '',
            candidate.tooltip,
            jumpLabel(candidate.jump, texts, input.slideNumberOfKey) ?? '',
            authorName,
            shape?.isPicture ? withNumber(texts.picture, format(pictureIds.indexOf(shape.id) + 1)) : texts.button,
            texts.button,
        ];

        return cleaned(choices, SCENE_LIMITS.labelChars, candidate.spid) ?? '…';
    };

    for (const [spid, list] of candidates.found) {
        if (dead.has(spid)) {
            continue;
        }

        const problem = problemWith(spid);
        const node = nodeOf(spid);

        if (node === undefined || problem !== null) {
            if (list.some((candidate) => candidate.jump !== null || stepsOf(candidate.steps).length > 0)) {
                refuse(spid, problem ?? 'it lies outside the slide');
            }

            continue;
        }

        let use = list;
        let boxes: (SceneRect | null)[] = [];

        if (list.some((candidate) => candidate.run !== null)) {
            boxes = drawing.runBoxes(
                node.index,
                list.map((candidate) => candidate.run!),
            );

            // Different words are in different places: boxes that lie over one another mean the words were found
            // in the wrong text (one answer inside another), and a tap would run the wrong link.
            const crowded = boxes.some(
                (a, first) =>
                    a !== null &&
                    boxes.some((b, second) => second > first && b !== null && overlapShare(a, b) > RUNS_APART),
            );

            if (boxes.some((box) => box === null) || boxes.length !== list.length || crowded) {
                note(
                    'warning',
                    'link_unresolved',
                    `"${shapeName(spid)}": its text has several different links but their words could not be placed; only the first link is kept`,
                    subjectOf(spid),
                );
                use = [candidates.firstOnly.get(spid)!];
                boxes = [];
            }
        }

        for (const [position, candidate] of use.entries()) {
            const planned = stepsOf(candidate.steps);
            const steps = planned.slice(0, SCENE_LIMITS.stepsPerHotspot);

            if (planned.length > steps.length) {
                note(
                    'unsupported',
                    'animation_unsupported',
                    `"${shapeName(spid)}": more than ${SCENE_LIMITS.stepsPerHotspot} steps on one click; the rest are not carried over`,
                    subjectOf(spid),
                );
            }

            if (candidate.jump === null && steps.length === 0) {
                continue;
            }

            const runBox = candidate.run === null ? null : (boxes[position] ?? null);
            const area =
                runBox === null
                    ? tapArea(node.metrics, cx.size)
                    : tapArea({ rect: runBox, textRect: runBox, filled: false }, cx.size);

            if (area === null) {
                refuse(spid, 'it lies outside the slide');
                continue;
            }

            const key = keyFor('h', spid, usedHotspotKeys);

            spidOfHotspot.set(key, spid);
            hotspots.push({
                key,
                ...area,
                label: nameOfHotspot(candidate, node),
                jump: candidate.jump,
                steps,
                layer: layerKeys.get(spid) ?? null,
            });
        }
    }

    let ordered = readingOrder(hotspots);

    if (ordered.length > SCENE_LIMITS.hotspotsPerSlide) {
        // What leads on (a jump) is kept first, then the buttons that only show or hide something: a Next arrow
        // low on a crowded board must not be what is left out.
        const room = SCENE_LIMITS.hotspotsPerSlide;
        const kept = new Set(
            [
                ...ordered.filter((hotspot) => hotspot.jump !== null),
                ...ordered.filter((hotspot) => hotspot.jump === null),
            ].slice(0, room),
        );
        const left = ordered.filter((hotspot) => !kept.has(hotspot));
        const names = left.slice(0, 5).map((hotspot) => `"${shapeName(spidOfHotspot.get(hotspot.key) ?? '')}"`);

        note(
            'unsupported',
            'link_unresolved',
            `a slide may have ${room} clickable areas; ${left.length} were left out (${names.join(', ')}${left.length > names.length ? ', …' : ''})`,
        );
        ordered = readingOrder(ordered.filter((hotspot) => kept.has(hotspot)));
    }

    let onEnter = stepsOf(plan.onEnter);

    if (onEnter.length > SCENE_LIMITS.onEnterSteps) {
        note(
            'unsupported',
            'animation_unsupported',
            `more than ${SCENE_LIMITS.onEnterSteps} steps when the slide appears; the rest are not carried over`,
        );
        onEnter = onEnter.slice(0, SCENE_LIMITS.onEnterSteps);
    }

    let animations: SceneAnimation[] = plan.animations
        .filter((animation) => layerKeys.has(animation.spid))
        .map((animation) => ({ layer: layerKeys.get(animation.spid)!, effect: animation.effect }));

    if (animations.length > SCENE_LIMITS.animationsPerSlide) {
        note(
            'unsupported',
            'animation_unsupported',
            `a slide may have ${SCENE_LIMITS.animationsPerSlide} animations; ${animations.length - SCENE_LIMITS.animationsPerSlide} were left out`,
        );
        animations = animations.slice(0, SCENE_LIMITS.animationsPerSlide);
    }

    // Motion safety (D-248): a picture never flashes or shakes more than 3 times a second, however PowerPoint combines
    // its effects, delays, repeats and show or hide steps. Whatever breaks that is slowed, spaced or left out (and the
    // author told), so the server never refuses the scene; this runs before the reveal below, which reads the steps.
    const spidOfLayer = new Map([...layerKeys].map(([spid, key]) => [key, spid]));
    const calm = calmMotion({ layers, hotspots: ordered, animations, onEnter });

    ordered = calm.hotspots;
    animations = calm.animations;
    onEnter = calm.onEnter;

    for (const change of calm.changes) {
        const spid = spidOfLayer.get(change.layer) ?? null;

        note(
            'warning',
            'motion_calmed',
            `"${spid === null ? change.layer : shapeName(spid)}": ${change.detail}`,
            subjectOf(spid),
        );
    }

    // What can still be tapped: a button on a layer that starts hidden is inert until something shows that layer. A
    // layer is shown by a step of the slide's start or of a button that can itself be tapped (the lost click of a
    // grouped shape, a refused one or a cut hotspot shows nothing), so this is worked out until nothing changes.
    const hiddenAtStart = new Set(layers.filter((layer) => layer.hidden).map((layer) => layer.key));
    const shown = new Set<string>();

    for (const step of onEnter) {
        if (step.op === 'show') {
            shown.add(step.layer);
        }
    }

    const canTap = (hotspot: SceneHotspot) =>
        hotspot.layer === null || !hiddenAtStart.has(hotspot.layer) || shown.has(hotspot.layer);

    for (let changed = true; changed;) {
        changed = false;

        for (const hotspot of ordered.filter(canTap)) {
            for (const step of hotspot.steps) {
                if (step.op === 'show' && !shown.has(step.layer)) {
                    shown.add(step.layer);
                    changed = true;
                }
            }
        }
    }

    // A layer that starts hidden and that nothing carried over shows stays hidden for ever: the author is told.
    for (const key of hiddenAtStart) {
        if (!shown.has(key)) {
            const spid = spidOfLayer.get(key) ?? null;

            note(
                'warning',
                'reveal_lost',
                `"${spid === null ? key : shapeName(spid)}" starts hidden and nothing that is carried over shows it, so it stays hidden`,
                subjectOf(spid),
            );
        }
    }

    // A slide none of whose buttons that can be tapped goes anywhere: PowerPoint's click moves on, so a click anywhere
    // does (the full-slide hotspot comes first, so every real button lies above it). A slide that says a click does
    // not move on is left as it is, and the author is told.
    if (!ordered.some((hotspot) => hotspot.jump !== null && canTap(hotspot))) {
        if (!parsed.media.advanceOnClick) {
            note(
                'warning',
                'slide_no_way_forward',
                'the slide has no way forward and its settings forbid advancing on a click',
            );
        } else {
            // A button that can never be tapped takes up room for nothing: it makes way for the click anywhere.
            if (ordered.length >= SCENE_LIMITS.hotspotsPerSlide) {
                ordered = ordered.filter(canTap);
            }

            if (ordered.length >= SCENE_LIMITS.hotspotsPerSlide) {
                note(
                    'warning',
                    'slide_no_way_forward',
                    `the slide has no way forward and already has the most clickable areas (${SCENE_LIMITS.hotspotsPerSlide})`,
                );
            } else {
                const label = cleaned([texts.next, texts.button], SCENE_LIMITS.labelChars, null) ?? '…';

                ordered = [
                    {
                        key: NEXT_HOTSPOT_KEY,
                        x: 0,
                        y: 0,
                        w: cx.size.w,
                        h: cx.size.h,
                        label,
                        jump: input.nextJump,
                        steps: [],
                        layer: null,
                    },
                    ...ordered,
                ];
            }
        }
    }

    // What the slide shows when it appears: not the notes (they are for the teacher), not what starts hidden. A group
    // that starts hidden is one layer of its own (the group's id is the layer's), and its children are not drawn
    // before it appears either: their text and descriptions are not the slide's (C3-1).
    const startsHidden = (spid: string) => {
        const key = layerKeys.get(spid);

        return key !== undefined && hiddenAtStart.has(key);
    };
    const visibleShapes = parsed.shapes
        .filter((shape) => !shape.hidden && !dead.has(shape.id))
        .filter((shape) => !startsHidden(shape.id) && !shape.groupIds.some(startsHidden));
    // A button that only leads on ("Next", "Start") is read out as a button; when that is all the text the slide has,
    // the slide has no text to describe it, and the numbered fallback (with the note) is the honest alt. The words of
    // a button that also shows or hides something (an answer) are part of the slide's text.
    const leadsOnOnly = new Set(
        ordered
            .filter((hotspot) => hotspot.jump !== null && hotspot.steps.length === 0)
            .map((hotspot) => spidOfHotspot.get(hotspot.key))
            .filter((spid): spid is string => spid !== undefined),
    );
    const spoken = visibleShapes.filter((shape) => shape.text.trim() !== '');
    const onlyButtons = spoken.length > 0 && spoken.every((shape) => leadsOnOnly.has(shape.id));
    const altShapes: AltShape[] = visibleShapes.map((shape) => ({
        descr: shape.descr,
        text: onlyButtons && leadsOnOnly.has(shape.id) ? '' : shape.text,
    }));
    const derived = deriveAlt({
        shapes: altShapes,
        textUnreliable: unreliable,
        fallback: withNumber(texts.slideNumber, format(number)),
    });

    if (derived.removedAddress) {
        note('info', 'text_cleaned', "a web address was removed from the slide's description");
    }

    if (unreliable) {
        note(
            'warning',
            'legacy_font',
            `the slide's text is in an old Bijoy font (${info.legacyFonts.join(', ')}); it is not read out or used as a name, and may look garbled in the pictures`,
        );
    }

    // A Bijoy slide has its own note; this one is for a slide that has nothing to say about itself at all.
    if (derived.source === 'number' && !unreliable) {
        note(
            'warning',
            'alt_missing',
            onlyButtons
                ? "the slide's only text is on its own navigation buttons and it has no description to describe it"
                : 'the slide has no text and no description to describe it',
        );
    }

    return {
        key: input.key,
        alt: derived.alt,
        altAuto: true,
        base,
        layers,
        hotspots: ordered,
        animations,
        onEnter,
    };
}
