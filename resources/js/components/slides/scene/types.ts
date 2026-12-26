/**
 * Interactive slides ("scene decks", owner decision O-16, 2026-11-03; format reference: docs/interactive-slides.md).
 *
 * A PowerPoint deck is converted in the author's browser into an inert SCENE: for each slide one picture of its
 * always-visible content, a transparent picture per shape that PowerPoint animates or hides, the clickable areas
 * and a plain list of what a click or an effect does. The server stores and validates this data (a closed
 * allow-list, no URLs, no HTML, no code); the student player only follows it. Nothing here is ever executed.
 *
 * This file is the contract between the converter (authoring), the Studio, the server and the player. A change to
 * it is a change to all four, and to `docs/interactive-slides.md` and the PHP SceneValidator.
 */
import type { DeliveredMedia } from '@/api/library';

export const SCENE_VERSION = 1 as const;

/** Limits enforced by the converter, by the server's SceneValidator and by the player's defensive parse. */
export const SCENE_LIMITS = {
    slides: 40,
    layersPerSlide: 12,
    hotspotsPerSlide: 24,
    stepsPerHotspot: 16,
    animationsPerSlide: 24,
    /** Steps that run when a slide appears. */
    onEnterSteps: 32,
    /** Keyframes of a fade or a rotate: at least `minKeyframes`, at most `fadeKeyframes`. */
    minKeyframes: 2,
    fadeKeyframes: 8,
    /** Shortest cycle of an effect that runs more than once: a child's screen never flickers or shakes faster. */
    minCycleMs: 400,
    /**
     * Motion safety (D-244/D-248, docs/interactive-slides.md "Flicker and shake", vectors in
     * tests/Fixtures/scene/motion-cases.json): on one layer, a window of `flashWindowMs` never holds more than
     * `flashMaxTransitions` fade swings, `shakeMaxSwings` rotate/scale swings or `stepMaxToggles` show/hide toggles
     * (6 in a second = 3 flashes a second, the Lottie standard of LottieValidator). A swing is a monotone change of
     * at least `flashMinSwing` (opacity), `shakeMinSwingDeg` (degrees) or `shakeMinSwingScale` (fraction of the size).
     * Only the first `motionMaxCycles` cycles of an effect are looked at.
     */
    flashWindowMs: 1000,
    flashMaxTransitions: 6,
    flashMinSwing: 0.2,
    shakeMaxSwings: 6,
    shakeMinSwingDeg: 10,
    shakeMinSwingScale: 0.25,
    stepMaxToggles: 6,
    motionMaxCycles: 16,
    /** Distinct pictures in one scene (the converter reuses identical pictures). */
    media: 150,
    /** Serialised scene, UTF-8 bytes. */
    jsonBytes: 204_800,
    keyPattern: /^[a-z][a-z0-9]{0,15}$/,
    labelChars: 200,
    altChars: 600,
    /** Every time and duration, in milliseconds. */
    maxMs: 60_000,
    /** Repeat counts other than 'indefinite'. */
    maxRepeat: 1000,
    sizeW: { min: 320, max: 3840 },
    sizeH: { min: 180, max: 2160 },
    /** A shape may lie partly outside the slide, by at most this many scene pixels on any side. */
    overhang: 64,
} as const;

/**
 * The key of the whole-slide "next" hotspot the converter adds to a slide that offers no way forward (PowerPoint
 * advances on a click by itself). The Studio does not count it among the slide's tap areas.
 */
export const SCENE_NEXT_HOTSPOT_KEY = 'hnext';

/** A short id, unique within its scene and its kind (slides, layers, hotspots). */
export type SceneKey = string;
/** A media asset id (ULID) once uploaded; the converter's local picture id before that. */
export type SceneMediaRef = string;

/** A box in scene pixels: the slide is `scene.size.w` by `scene.size.h`, origin top left. */
export interface SceneRect {
    x: number;
    y: number;
    w: number;
    h: number;
}

export type SceneJump =
    | { to: SceneKey }
    | { rel: 'next' | 'previous' | 'first' | 'last' | 'back' }
    /** Leaves the scene: the lesson goes on to its next step. */
    | { end: true };

/** Shows or hides one of the slide's layers `at` milliseconds after the click. */
export interface SceneStep {
    at: number;
    op: 'show' | 'hide';
    layer: SceneKey;
}

/**
 * A tappable box. `jump` and/or `steps`; at least one of them. Rendered as a real button named by `label`
 * (never empty, never only invisible characters).
 */
export interface SceneHotspot extends SceneRect {
    key: SceneKey;
    label: string;
    jump: SceneJump | null;
    steps: SceneStep[];
    /**
     * The layer this button sits on, or null. While that layer is hidden the button is inert: it cannot be
     * tapped, focused or announced (a "Next" arrow that PowerPoint shows only after the right answer).
     */
    layer: SceneKey | null;
}

/** A picture over the slide's base picture: something PowerPoint animates or reveals. */
export interface SceneLayer extends SceneRect {
    key: SceneKey;
    media: SceneMediaRef;
    /** What it says, for screen readers when it appears (for example "আবার চেস্টা করো"); null for decoration. */
    label: string | null;
    /** True when PowerPoint hides it until something shows it. */
    hidden: boolean;
}

/**
 * The three looping or repeating effects of PowerPoint's emphasis class that a deck is allowed to use.
 * `repeat` is a whole number of cycles (1…`maxRepeat`) or 'indefinite'; an effect that runs more than one cycle
 * (repeat above 1, or 'indefinite') has a cycle (`dur`) of at least `minCycleMs`. However the effects, delays,
 * repeats and steps of one layer are combined they never flash or shake more than the `flashWindowMs` rule of
 * `SCENE_LIMITS` allows (docs/interactive-slides.md "Flicker and shake").
 */
export type SceneEffect =
    /**
     * Grow to `by` times the size and (with `autoRev`) back, like PowerPoint's Grow/Shrink and Pulse. Without
     * `autoRev` and with a finite `repeat` the layer keeps the grown size afterwards, as PowerPoint's Grow/Shrink does.
     */
    | {
          kind: 'scale';
          by: [number, number];
          dur: number;
          autoRev: boolean;
          repeat: number | 'indefinite';
          delay: number;
      }
    /**
     * Opacity over one cycle: `[offset 0..1, opacity 0..1]` pairs, like the fade part of Pulse. 2 to
     * `fadeKeyframes` pairs, offsets strictly ascending, the first 0 and the last 1.
     */
    | { kind: 'fade'; keyframes: [number, number][]; dur: number; repeat: number | 'indefinite'; delay: number }
    /**
     * Angle over one cycle: `[offset 0..1, degrees −360..360]` pairs (2 to `fadeKeyframes` of them, offsets
     * strictly ascending, the first 0 and the last 1), the angle relative to the layer's resting position, with
     * a straight line between pairs. Every cycle starts again at the first pair's angle, so a cycle meant to
     * repeat ends where it began: PowerPoint's Teeter is 0 → −a → +a → 0, a single turn is 0 → 90.
     */
    | { kind: 'rotate'; keyframes: [number, number][]; dur: number; repeat: number | 'indefinite'; delay: number };

export interface SceneAnimation {
    layer: SceneKey;
    effect: SceneEffect;
}

export interface SceneSlide {
    key: SceneKey;
    /**
     * The slide's text for screen readers: what is visible on the slide when it appears (pictures' own
     * descriptions and the text), else "স্লাইড N". Never the speaker notes (they are for the teacher) and never
     * text of shapes that start hidden (they would give the answer away).
     */
    alt: string;
    /** True when `alt` was derived by the converter (the reviewer sees it under the slide in the preview). */
    altAuto: boolean;
    base: SceneMediaRef;
    layers: SceneLayer[];
    hotspots: SceneHotspot[];
    animations: SceneAnimation[];
    /** Steps that run when the slide appears (PowerPoint effects that start with the slide). */
    onEnter: SceneStep[];
}

export interface Scene {
    v: typeof SCENE_VERSION;
    size: { w: number; h: number };
    /** The slide shown first. */
    start: SceneKey;
    slides: SceneSlide[];
}

/** The scene as the learner's browser receives it: every picture reference resolved through `media`. */
export interface DeliveredScene extends Scene {
    media: Record<string, DeliveredMedia>;
}

// ——— The converter's output (authoring side) ———

/** One picture the converter made. Identical pictures (same bytes) are made once and shared. */
export interface SceneImageDraft {
    /** The local id used in the draft scene; replaced by the media asset id after upload. */
    id: string;
    blob: Blob;
    mime: 'image/png' | 'image/jpeg';
    width: number;
    height: number;
}

/** Something the converter saw and could not carry over, or a hint for the author. Shown in plain words. */
export interface ConversionNote {
    /** 1-based slide number, or null for the whole deck. */
    slide: number | null;
    level: 'unsupported' | 'warning' | 'info';
    /** A stable code the Studio words through i18n (`authoring.scene.notes.<code>`). */
    code:
        | 'animation_unsupported'
        | 'transition_ignored'
        | 'narration_ignored'
        | 'video_ignored'
        | 'link_unresolved'
        | 'link_external_ignored'
        | 'shape_in_group'
        | 'text_overflow'
        | 'alt_missing'
        | 'hidden_slide_kept'
        /** The slide offers no way forward and its settings forbid the click-to-advance PowerPoint would give. */
        | 'slide_no_way_forward'
        /** A shape could only be drawn as the renderer's error placeholder, so it was left out of the pictures. */
        | 'shape_placeholder'
        /** A shape drawn above an animated shape could not be kept above it (the limits are full). */
        | 'layer_order'
        /** A web address was removed from text copied into a description or a button name. */
        | 'text_cleaned'
        /** A link to a program, file or macro was ignored. */
        | 'link_program_ignored'
        /** A link action the player does not know was ignored. */
        | 'link_action_unknown'
        /** A slide's text is in an old Bijoy (*MJ) font: it is not read out or used as a button name. */
        | 'legacy_font'
        /** A part PowerPoint shows after a click starts hidden, and the click that shows it was not carried over. */
        | 'reveal_lost'
        /** PowerPoint's timing would flash or shake a picture more than 3 times a second: slowed, spaced or left out. */
        | 'motion_calmed'
        /** A picture is linked from the internet instead of saved inside the file: it is left out (never fetched). */
        | 'picture_external';
    /** English technical text for tests and support. The Studio never shows it. */
    detail: string;
    /** What the author knows it by (a shape's or an effect's name from the file), short; null when there is none. */
    subject: string | null;
}

export interface SceneConversion {
    /** The scene with `SceneMediaRef`s holding the local picture ids of `images`. */
    draft: Scene;
    images: SceneImageDraft[];
    notes: ConversionNote[];
}

/** Replaces the local picture ids of a draft by the uploaded media ids; throws when one is missing. */
export function resolveSceneMedia(draft: Scene, mediaIds: ReadonlyMap<string, string>): Scene {
    const ref = (id: string): string => {
        const resolved = mediaIds.get(id);

        if (resolved === undefined) {
            throw new Error(`Scene picture ${id} was not uploaded.`);
        }

        return resolved;
    };

    return {
        ...draft,
        slides: draft.slides.map((slide) => ({
            ...slide,
            base: ref(slide.base),
            layers: slide.layers.map((layer) => ({ ...layer, media: ref(layer.media) })),
        })),
    };
}

/** Every distinct picture reference of a scene, in first-use order (the poster first). */
export function sceneMediaRefs(scene: Scene): string[] {
    const seen = new Set<string>();

    for (const slide of scene.slides) {
        seen.add(slide.base);
        slide.layers.forEach((layer) => seen.add(layer.media));
    }

    return [...seen];
}
