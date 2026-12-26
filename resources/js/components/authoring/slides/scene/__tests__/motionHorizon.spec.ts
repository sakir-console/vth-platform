/**
 * The converter's repair beside an effect that goes on past the part the rule looks at (M-2, third review of O-16).
 *
 * The rule (shared with the server and the player's guard) looks at the first 16 cycles of an effect; an endless effect,
 * or one with more cycles, keeps running for as long as the slide is shown, unseen. "Start later" used to find its
 * place for a single beat just after those 16 cycles, where nothing the rule or the server checks says what the beat
 * does to the effect still running there, and the note told the author it was safe. Now an effect that ends in view
 * beside such an effect - a single beat, and (fourth round) one that repeats a few times and is cut down by the
 * slowing - waits, slows down or is left out within the part that is looked at, a whole window before its end.
 *
 * "Truly" below means: the same rule, but looking at 400 cycles of every effect instead of 16, which is what the child's
 * screen shows for the first minute and more of an endless effect.
 */
import { describe, expect, it } from 'vitest';

import { calmMotion, type MotionParts } from '@/components/authoring/slides/scene/motion';
import {
    crowdedLayers,
    effectEvents,
    isCrowded,
    type MotionSample,
    slideMotionProblems,
    swingEvents,
    toggleTimes,
} from '@/components/slides/scene/sceneMotion';
import {
    SCENE_LIMITS,
    type SceneAnimation,
    type SceneEffect,
    type SceneLayer,
    type SceneStep,
} from '@/components/slides/scene/types';

const box = { x: 0, y: 0, w: 100, h: 100 };
const layer = (key: string): SceneLayer => ({ key, media: 'p1', ...box, label: null, hidden: false });
const parts = (animations: SceneAnimation[], onEnter: SceneStep[] = []): MotionParts => ({
    layers: [layer('l1'), layer('l2')],
    hotspots: [],
    animations,
    onEnter,
});
const animation = (effect: SceneEffect, on = 'l1'): SceneAnimation => ({ layer: on, effect });
/** `count` alternating show and hide steps of `l1`, `gap` ms apart, the first a show. */
const blinks = (count: number, gap: number): SceneStep[] =>
    Array.from({ length: count }, (_, index) => ({
        at: index * gap,
        op: index % 2 === 0 ? 'show' : 'hide',
        layer: 'l1',
    }));

/** The owner's Pulse: dims for a while and back. Two events a cycle. */
const PULSE: [number, number][] = [
    [0, 1],
    [0.2, 0.5],
    [0.8, 0.5],
    [1, 1],
];
/** Seven swings in one cycle. */
const FLICKER: [number, number][] = [
    [0, 1],
    [1 / 7, 0],
    [2 / 7, 1],
    [3 / 7, 0],
    [4 / 7, 1],
    [5 / 7, 0],
    [6 / 7, 1],
    [1, 0],
];
const DIP: [number, number][] = [
    [0, 1],
    [0.5, 0],
    [1, 1],
];
/** Up from invisible: its first swing is at its very start, however slow it is. */
const RAMP: [number, number][] = [
    [0, 0],
    [1, 1],
];
/** To and fro by 30 degrees: two events a cycle, ending where it began. */
const ZIGZAG: [number, number][] = [
    [0, 0],
    [0.25, 30],
    [0.75, -30],
    [1, 0],
];
/** Four swings of 60 degrees in one cycle. */
const SHAKE: [number, number][] = [
    [0, 0],
    [0.25, 30],
    [0.5, -30],
    [0.75, 30],
    [1, -30],
];
/** Seven strokes of 30 degrees to and fro. */
const SHAKE7: [number, number][] = [
    [0, 0],
    [1 / 7, 30],
    [2 / 7, -30],
    [3 / 7, 30],
    [4 / 7, -30],
    [5 / 7, 30],
    [6 / 7, -30],
    [1, 0],
];

const fade = (keyframes: [number, number][], dur: number, repeat: number | 'indefinite', delay = 0): SceneEffect => ({
    kind: 'fade',
    keyframes,
    dur,
    repeat,
    delay,
});
const rotate = (keyframes: [number, number][], dur: number, repeat: number | 'indefinite', delay = 0): SceneEffect => ({
    kind: 'rotate',
    keyframes,
    dur,
    repeat,
    delay,
});
const grow = (by: number, dur: number, repeat: number | 'indefinite', autoRev: boolean, delay = 0): SceneEffect => ({
    kind: 'scale',
    by: [by, by],
    dur,
    autoRev,
    repeat,
    delay,
});

const refused = (slide: MotionParts) => slideMotionProblems(slide).map((problem) => `${problem.code} ${problem.path}`);
const kinds = (changes: readonly { kind: string }[]) => changes.map((change) => change.kind);

// ——— The rule, looking further ———

/**
 * The rule of `sceneMotion.ts` with the number of cycles that are looked at as a parameter. The module reads that number
 * from the shared constant `SCENE_LIMITS.motionMaxCycles` (16), which a spec must not change. So the few lines that turn
 * an effect into samples are copied here with the parameter, and everything else is the module's own (`swingEvents`,
 * `isCrowded`, `toggleTimes`, `crowdedLayers`). "The copy is the rule" below holds the copy to the module at 16 cycles,
 * case by case, so it cannot drift away from it unnoticed.
 */
function samplesLooking(effect: SceneEffect, looked: number): MotionSample[] {
    const { delay, dur } = effect;
    const count = effect.repeat === 'indefinite' ? looked : Math.min(effect.repeat, looked);
    const ends = effect.repeat !== 'indefinite' && effect.repeat <= looked;

    if (effect.kind === 'scale') {
        const peak = Math.max(Math.abs(effect.by[0] - 1), Math.abs(effect.by[1] - 1));
        const cycle = effect.autoRev ? 2 * dur : dur;
        const samples: MotionSample[] = [[delay, 0]];

        for (let k = 0; k < count; k++) {
            samples.push([delay + k * cycle, 0], [delay + k * cycle + dur, peak]);

            if (effect.autoRev) {
                samples.push([delay + k * cycle + 2 * dur, 0]);
            }
        }

        return samples;
    }

    const samples: MotionSample[] = [[delay, effect.kind === 'fade' ? 1 : 0]];

    for (let k = 0; k < count; k++) {
        for (const [offset, value] of effect.keyframes) {
            samples.push([delay + k * dur + offset * dur, value]);
        }
    }

    if (effect.kind === 'fade' && ends) {
        samples.push([delay + count * dur, 1]);
    }

    return samples;
}

function eventsLooking(effect: SceneEffect, looked: number): number[] {
    const minimum =
        effect.kind === 'fade'
            ? SCENE_LIMITS.flashMinSwing
            : effect.kind === 'rotate'
              ? SCENE_LIMITS.shakeMinSwingDeg
              : SCENE_LIMITS.shakeMinSwingScale;

    return swingEvents(samplesLooking(effect, looked), minimum);
}

/** What the rule says about a slide (as `code path`, in the module's order) when it looks at `looked` cycles of an effect. */
function refusedLooking(slide: MotionParts, looked: number): string[] {
    const problems: string[] = [];

    for (const [path, steps] of [
        ['onEnter', slide.onEnter],
        ...slide.hotspots.map((hotspot, index): [string, SceneStep[]] => [`hotspots.${index}.steps`, hotspot.steps]),
    ] as [string, SceneStep[]][]) {
        if (crowdedLayers(steps).length > 0) {
            problems.push(`steps_dense ${path}`);
        }
    }

    const toggles = toggleTimes(slide.onEnter);

    for (const { key } of slide.layers) {
        // Effects that repeat with a cycle under the floor are the floor's to refuse, not the rate rule's.
        const mine = slide.animations
            .map((value, index) => ({ ...value, index }))
            .filter(
                (value) =>
                    value.layer === key &&
                    !(
                        (value.effect.repeat === 'indefinite' || value.effect.repeat > 1) &&
                        value.effect.dur < SCENE_LIMITS.minCycleMs
                    ),
            );
        let flash: number[] = [];
        let flagged = false;

        for (const { index, effect } of mine.filter((value) => value.effect.kind === 'fade')) {
            flash = flash.concat(eventsLooking(effect, looked));

            if (isCrowded(flash, SCENE_LIMITS.flashMaxTransitions)) {
                problems.push(`flash_rate animations.${index}.effect`);
                flagged = true;

                break;
            }
        }

        const own = toggles.get(key) ?? [];

        if (
            !flagged &&
            !isCrowded(own, SCENE_LIMITS.flashMaxTransitions) &&
            isCrowded(flash.concat(own), SCENE_LIMITS.flashMaxTransitions)
        ) {
            problems.push('flash_rate onEnter');
        }

        let shake: number[] = [];

        for (const { index, effect } of mine.filter((value) => value.effect.kind !== 'fade')) {
            shake = shake.concat(eventsLooking(effect, looked));

            if (isCrowded(shake, SCENE_LIMITS.shakeMaxSwings)) {
                problems.push(`shake_rate animations.${index}.effect`);

                break;
            }
        }
    }

    return problems;
}

/** What the rule says about a slide when it looks at 400 cycles of an effect instead of 16: what the child's screen shows. */
const refusedTruly = (slide: MotionParts): string[] => refusedLooking(slide, 400);

/** The last moment an effect does anything the rule counts. */
const lastEvent = (effect: SceneEffect) => Math.max(...effectEvents(effect));

describe('a single beat beside an effect that goes on is not put after the part that is looked at (M-2)', () => {
    it('the reviewer’s fade: an endless Pulse of 400 ms and a flicker. It is left out, not moved to 6.4 s', () => {
        const pulse = animation(fade(PULSE, 400, 'indefinite'));
        const beat = animation(fade(FLICKER, 400, 1));
        const slide = parts([pulse, beat]);
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate animations.1.effect']);
        // What the repair used to make of it: the flicker slowed to 1400 ms and started at 6400 ms, just after the 16
        // cycles that are looked at. The rule accepts that, and looking at 400 cycles shows what the child would see.
        const old = parts([pulse, animation(fade(FLICKER, 1400, 1, 6400))]);

        expect(refused(old)).toEqual([]);
        expect(refusedTruly(old)).not.toEqual([]);

        expect(calm.animations).toEqual([pulse]);
        expect(calm.animations[0]).toBe(pulse);
        expect(calm.changes).toEqual([
            expect.objectContaining({
                layer: 'l1',
                kind: 'left_out',
                detail: expect.stringMatching(/left out: within the first 16 cycles .*not put after them/),
            }),
        ]);
    });

    it('the reviewer’s turn: an endless 400 ms turn and a four-swing turn. It is slowed within the looked-at part', () => {
        const partner = animation(rotate(ZIGZAG, 400, 'indefinite'));
        const beat = animation(rotate(SHAKE, 400, 1));
        const slide = parts([partner, beat]);
        const calm = calmMotion(slide);
        const result = calm.animations[1]!.effect;

        expect(refused(slide)).toEqual(['shake_rate animations.1.effect']);
        // The turn used to wait until 6.8 s, where the sum of the two turns is not looked at.
        const old = parts([partner, animation(rotate(SHAKE, 400, 1, 6800))]);

        expect(refused(old)).toEqual([]);
        expect(refusedTruly(old)).not.toEqual([]);

        // Now it stays at its place and takes its time.
        expect(result).toMatchObject({ kind: 'rotate', repeat: 1, delay: 0 });
        expect(result.dur).toBeGreaterThan(400);
        // The last event lies a whole window before the end of the 16 cycles of the turn beside it (16 x 400 ms).
        expect(lastEvent(result)).toBeLessThanOrEqual(16 * 400 - SCENE_LIMITS.flashWindowMs);
        expect(refused(parts(calm.animations))).toEqual([]);
        expect(refusedTruly(parts(calm.animations))).toEqual([]);
        expect(calm.changes).toEqual([
            expect.objectContaining({
                kind: 'slowed',
                detail: expect.stringMatching(/ends within the first 16 cycles .*not after them/),
            }),
        ]);
    });

    it('a slower Pulse leaves room: the beat is slowed within the looked-at part, at its own place, and is truly fine', () => {
        const partner = animation(fade(PULSE, 1000, 'indefinite'));
        const beat = animation(fade(FLICKER, 400, 1));
        const calm = calmMotion(parts([partner, beat]));
        const result = calm.animations[1]!.effect;

        expect(result.delay).toBe(0);
        expect(result.dur).toBeGreaterThan(400);
        expect(lastEvent(result)).toBeLessThanOrEqual(16 * 1000 - SCENE_LIMITS.flashWindowMs);
        expect(refusedTruly(parts(calm.animations))).toEqual([]);
    });

    it('an effect with more cycles than the rule looks at counts as one that goes on', () => {
        const partner = animation(fade(PULSE, 400, 20));
        const beat = animation(fade(FLICKER, 400, 1));
        const calm = calmMotion(parts([partner, beat]));

        expect(calm.animations).toEqual([partner]);
        expect(calm.changes.map((change) => change.kind)).toEqual(['left_out']);
    });

    it('an effect that ends within the 16 cycles is not one: the beat still waits for it to end', () => {
        const partner = animation(fade(PULSE, 400, 3));
        const beat = animation(fade(FLICKER, 400, 1));
        const slide = parts([partner, beat]);
        const calm = calmMotion(slide);
        const result = calm.animations[1]!.effect;

        expect(refused(slide)).toEqual(['flash_rate animations.1.effect']);
        // Three cycles end at 1200 ms; the flicker starts a whole window after the last of their events or later.
        expect(result.delay).toBeGreaterThanOrEqual(1200);
        expect(result.delay).toBeLessThan(16 * 400);
        expect(refused(parts(calm.animations))).toEqual([]);
        expect(calm.changes.map((change) => change.detail).join(' ')).not.toContain('first 16 cycles');
    });

    it('a size change that goes back takes two durations to the cycle: its looked-at part is 16 of those', () => {
        const partner = animation(grow(2, 400, 'indefinite', true));
        const beat = animation(rotate(SHAKE7, 400, 1));
        const slide = parts([partner, beat]);
        const calm = calmMotion(slide);
        const after = calm.animations[1]?.effect;

        expect(refused(slide)).toEqual(['shake_rate animations.1.effect']);
        // 16 x (2 x 400 ms) = 12 800 ms are looked at, so the beat may end by 11 800 ms (not by 5 400 ms, as for a
        // turn): it is slowed there, or left out; never put after it.
        expect(after === undefined || lastEvent(after) <= 16 * 800 - SCENE_LIMITS.flashWindowMs).toBe(true);
        expect(refused(parts(calm.animations))).toEqual([]);
        expect(refusedTruly(parts(calm.animations))).toEqual([]);
    });

    it('a turn does not bound a fade, and another picture’s Pulse bounds nothing', () => {
        const turning = animation(rotate(ZIGZAG, 400, 'indefinite'));
        const elsewhere = animation(fade(PULSE, 400, 'indefinite'), 'l2');
        const dips = [0, 1, 2, 3, 4, 5].map((k) => animation(fade(DIP, 100, 1, k * 100)));
        const calm = calmMotion(parts([turning, elsewhere, ...dips]));

        // The dips clash with each other only: they wait for their turn, as before, however late that is.
        expect(refused(parts(calm.animations))).toEqual([]);
        expect(calm.animations).toHaveLength(2 + dips.length);
        expect(calm.animations[0]).toBe(turning);
        expect(calm.animations[1]).toBe(elsewhere);
        expect(calm.animations.slice(2).some((value) => value.effect.delay >= 1000)).toBe(true);
        expect(calm.changes.map((change) => change.detail).join(' ')).not.toContain('first 16 cycles');
    });

    it('an effect that goes on slows down beside another as before, and the note says what is not covered', () => {
        const first = animation(fade(PULSE, 400, 'indefinite'));
        const second = animation(fade(PULSE, 400, 'indefinite', 100));
        const calm = calmMotion(parts([first, second]));

        expect(calm.animations[0]).toBe(first);
        expect(calm.animations[1]!.effect.dur).toBeGreaterThan(400);
        expect(calm.animations[1]!.effect.delay).toBe(100);
        expect(calm.changes).toEqual([
            expect.objectContaining({
                kind: 'slowed',
                detail: expect.stringContaining('is checked for its first 16 cycles only'),
            }),
        ]);
    });

    it('the result is stable: calming it again changes nothing', () => {
        for (const slide of [
            parts([animation(fade(PULSE, 400, 'indefinite')), animation(fade(FLICKER, 400, 1))]),
            parts([animation(fade(PULSE, 1000, 'indefinite')), animation(fade(FLICKER, 400, 1))]),
            parts([animation(rotate(ZIGZAG, 400, 'indefinite')), animation(rotate(SHAKE, 400, 1))]),
        ]) {
            const calm = calmMotion(slide);

            expect(calmMotion(parts(calm.animations)).changes).toEqual([]);
        }
    });
});

// ——— A deterministic generator, for the checks that run over many slides ———

function random(seed: number): () => number {
    let state = seed >>> 0;

    return () => {
        state = (state + 0x6d2b79f5) >>> 0;
        let t = state;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);

        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/**
 * What a generated effect is: `partner` goes on (endless, or more cycles than the rule looks at), `repeating` goes round
 * a few times and ends in view, `beat` is a single cycle. Partners come first, so that the repair meets them first.
 */
type Role = 'partner' | 'repeating' | 'beat';
type Tagged = SceneEffect & { role?: Role };

/** One picture's effects: one or two partners, up to two repeating effects, one to three single beats. */
function slideFor(seed: number): SceneAnimation[] {
    const next = random(seed);
    const pick = <T>(list: readonly T[]): T => list[Math.floor(next() * list.length)]!;
    const frames = (values: readonly number[]): [number, number][] => {
        const count = 2 + Math.floor(next() * 7);
        const offsets = new Set<number>();

        while (offsets.size < count - 2) {
            offsets.add(Math.round((0.0001 + next() * 0.9998) * 10_000) / 10_000);
        }

        return [0, ...[...offsets].sort((a, b) => a - b), 1].map((offset) => [offset, pick(values)]);
    };
    const effect = (role: Role): Tagged => {
        const repeat =
            role === 'partner'
                ? pick<number | 'indefinite'>(['indefinite', 'indefinite', 20, 40])
                : role === 'repeating'
                  ? pick([2, 3, 5, 8, 15, 16])
                  : 1;
        const dur =
            role === 'partner'
                ? pick([400, 450, 600, 800, 1000])
                : role === 'repeating'
                  ? pick([400, 450, 600, 1000, 3000])
                  : pick([1, 20, 57, 100, 399, 400, 1000, 3000]);
        const delay = pick([0, 0, 0, 100, 300, 1000, 2000]);
        const kind = pick(['fade', 'rotate', 'scale'] as const);

        if (kind === 'fade') {
            return { kind, keyframes: frames([0, 0.1, 0.5, 0.9, 1]), dur, repeat, delay, role };
        }

        if (kind === 'rotate') {
            return { kind, keyframes: frames([-360, -30, 0, 2, 30, 360]), dur, repeat, delay, role };
        }

        const by = pick([0.5, 1.05, 1.5, 2]);

        return { kind, by: [by, pick([by, 1, 2])], dur, autoRev: next() < 0.5, repeat, delay, role };
    };
    const group = (role: Role, count: number) => Array.from({ length: count }, () => animation(effect(role)));

    // The extra field travels with the effect through the repair, which only changes its times.
    return [
        ...group('partner', 1 + Math.floor(next() * 2)),
        ...group('repeating', Math.floor(next() * 3)),
        ...group('beat', 1 + Math.floor(next() * 3)),
    ];
}

describe('the rule looking further is the rule (the check the tests below rest on)', () => {
    it('gives the verdict of the module at 16 cycles, for 600 slides, as they are and as the repair leaves them', () => {
        let refusedSlides = 0;
        const codes = new Set<string>();

        for (let seed = 1; seed <= 600; seed++) {
            // Every third slide also has steps that run on entry: some calm, some busy, some beside the fades.
            const slide = parts(slideFor(seed), seed % 3 === 0 ? blinks(1 + (seed % 8), 100 + (seed % 5) * 60) : []);
            const calm = calmMotion(slide);

            expect(refusedLooking(slide, SCENE_LIMITS.motionMaxCycles), `seed ${seed}`).toEqual(refused(slide));

            const after = { ...slide, animations: calm.animations, onEnter: calm.onEnter, hotspots: calm.hotspots };

            expect(refusedLooking(after, SCENE_LIMITS.motionMaxCycles), `seed ${seed}: calmed`).toEqual(refused(after));

            // And the events of every effect themselves, not only what the verdict makes of them.
            for (const { effect } of [...slide.animations, ...after.animations]) {
                expect(eventsLooking(effect, SCENE_LIMITS.motionMaxCycles), `seed ${seed}`).toEqual(
                    effectEvents(effect),
                );
            }

            if (refused(slide).length > 0) {
                refusedSlides++;
            }

            for (const problem of refused(slide)) {
                codes.add(problem.split(' ')[0]!);
            }
        }

        // Many of them are refused, with every code, so that the agreement means something.
        expect(refusedSlides).toBeGreaterThan(200);
        expect(codes).toEqual(new Set(['flash_rate', 'shake_rate', 'steps_dense']));
    });

    it('agrees at the edges: 15, 16 and 17 cycles, a cycle under the floor, every kind of effect', () => {
        const slides = [
            ...[15, 16, 17].map((cycles) =>
                parts([animation(fade(PULSE, 400, cycles)), animation(fade(FLICKER, 1400, 1, 6400))]),
            ),
            ...[15, 16, 17].map((cycles) =>
                parts([animation(rotate(ZIGZAG, 400, cycles)), animation(rotate(SHAKE7, 1400, 1, 6400))]),
            ),
            ...[15, 16, 17].map((cycles) =>
                parts([animation(grow(2, 400, cycles, true)), animation(rotate(SHAKE7, 1400, 1, 6400))]),
            ),
            // A repeating cycle under the floor is the floor's to refuse: the rate rule does not look at it.
            parts([animation(fade(DIP, 100, 'indefinite'))]),
            parts([animation(fade(DIP, 100, 3)), animation(fade(PULSE, 400, 'indefinite'))]),
            parts([animation(fade(DIP, 100, 1)), animation(fade(DIP, 100, 1, 50))]),
        ];

        for (const [index, slide] of slides.entries()) {
            expect(refusedLooking(slide, SCENE_LIMITS.motionMaxCycles), `slide ${index}`).toEqual(refused(slide));

            for (const { effect } of slide.animations) {
                expect(eventsLooking(effect, SCENE_LIMITS.motionMaxCycles), `slide ${index}`).toEqual(
                    effectEvents(effect),
                );
            }
        }

        // The under-floor effect is skipped by both (analysed, it would be 20 events a second). The 17th cycle of a Pulse is
        // not looked at by the rule (it passes) but is by the copy at 400 (it does not): the blind spot, and nothing else.
        expect(refused(slides[9]!)).toEqual([]);
        expect(refused(slides[2]!)).toEqual([]);
        expect(refusedTruly(slides[2]!)).toEqual(['flash_rate animations.1.effect']);
        expect(refusedTruly(slides[1]!)).toEqual([]);
    });

    it('looks further when asked to: a flicker that begins after the 16 cycles is seen at 400', () => {
        // 16 cycles of a 400 ms Pulse end at 6400 ms; a flicker beginning at 6400 ms clashes with the Pulse that goes on.
        const slide = parts([animation(fade(PULSE, 400, 'indefinite')), animation(fade(FLICKER, 1400, 1, 6400))]);

        expect(refusedLooking(slide, 16)).toEqual([]);
        expect(refusedLooking(slide, 400)).toEqual(['flash_rate animations.1.effect']);
        expect(refusedTruly(slide)).toEqual(['flash_rate animations.1.effect']);
    });
});

describe('an effect that repeats a few times beside an effect that goes on is kept within the looked-at part too (M-2)', () => {
    const pulse = animation(fade(PULSE, 400, 'indefinite'));

    it('the reviewer’s fade: an endless Pulse of 400 ms and a flicker repeated twice. It is left out, not cut to one 43 s cycle', () => {
        const flicker = animation(fade(FLICKER, 400, 2));
        const slide = parts([pulse, flicker]);
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate animations.1.effect']);
        // What the repair used to make of it: the slowing cut the two cycles to one of 43.4 s, whose swings fall long after
        // the 16 cycles that are looked at. The rule accepts that; looking at 400 cycles shows what the child would see.
        const old = parts([pulse, animation(fade(FLICKER, 43_400, 1))]);

        expect(refused(old)).toEqual([]);
        expect(refusedTruly(old)).toEqual(['flash_rate animations.1.effect']);

        expect(calm.animations).toEqual([pulse]);
        expect(calm.animations[0]).toBe(pulse);
        expect(refusedTruly(parts(calm.animations))).toEqual([]);
        expect(calm.changes).toEqual([
            expect.objectContaining({
                layer: 'l1',
                kind: 'left_out',
                detail: expect.stringMatching(/left out: within the first 16 cycles .*not put after them/),
            }),
        ]);
    });

    it('a repeating effect that fits is slowed within the looked-at part, a whole window before its end', () => {
        // A Pulse of 1 s is looked at for 16 s. The flicker of 16 cycles of 400 ms is slowed to 2334 ms, 3 cycles of them.
        const partner = animation(fade(PULSE, 1000, 'indefinite'));
        const flicker = animation(fade(FLICKER, 400, 16));
        const calm = calmMotion(parts([partner, flicker]));
        const result = calm.animations[1]!.effect;

        expect(calm.animations[0]).toBe(partner);
        expect(result).toMatchObject({ kind: 'fade', dur: 2334, repeat: 3, delay: 0 });
        expect(lastEvent(result)).toBeLessThanOrEqual(16 * 1000 - SCENE_LIMITS.flashWindowMs);
        expect(refusedTruly(parts(calm.animations))).toEqual([]);
        expect(calm.changes).toEqual([
            expect.objectContaining({
                kind: 'slowed',
                detail: expect.stringMatching(
                    /repeated 3 times, not 16.*ends within the first 16 cycles .*not after them/,
                ),
            }),
        ]);
    });

    it('a turn that repeats is treated the same way: slowed within the looked-at part, or left out', () => {
        const shake = rotate(SHAKE7, 400, 3);
        const slow = calmMotion(parts([animation(rotate(ZIGZAG, 1000, 'indefinite')), animation(shake)]));
        const fast = calmMotion(parts([animation(rotate(ZIGZAG, 400, 'indefinite')), animation(shake)]));

        expect(slow.animations[1]!.effect).toMatchObject({ kind: 'rotate', dur: 1750, repeat: 1, delay: 0 });
        expect(refusedTruly(parts(slow.animations))).toEqual([]);
        // Beside a turn of 400 ms there is no room at any speed within the 6.4 s that are looked at.
        expect(fast.animations).toHaveLength(1);
        expect(kinds(fast.changes)).toEqual(['left_out']);
        expect(refusedTruly(parts(fast.animations))).toEqual([]);
    });

    it('is left out, not started after the looked-at part, when it would only fit there', () => {
        // Three cycles of a dip of 400 ms beside an endless Pulse of 400 ms: no cycle within the 6.4 s works, and the
        // Pulse is no quieter at 6.4 s. Started there (what "wait for the turn" used to do) the dips clash with it unseen.
        const dips = animation(fade(DIP, 400, 3));
        const slide = parts([pulse, dips]);
        const calm = calmMotion(slide);
        const old = parts([pulse, animation(fade(DIP, 400, 3, 6400))]);

        expect(refused(slide)).toEqual(['flash_rate animations.1.effect']);
        expect(refused(old)).toEqual([]);
        expect(refusedTruly(old)).toEqual(['flash_rate animations.1.effect']);
        expect(calm.animations).toEqual([pulse]);
        expect(kinds(calm.changes)).toEqual(['left_out']);
    });

    describe('when the others lie at its start (on-entry toggles), it waits for its turn, within the looked-at part', () => {
        // Six toggles in the first half second are as many as a second may hold. A ramp up from invisible has its first
        // swing at its very start, whatever its speed: slowing it cannot help, only starting it later.
        const toggles = blinks(6, 100);
        const ramp = animation(fade(RAMP, 400, 3));

        it('it starts a second later, as it was otherwise, and is truly fine', () => {
            const partner = animation(fade(PULSE, 2000, 'indefinite', 2000));
            const slide = parts([partner, ramp], toggles);
            const calm = calmMotion(slide);

            expect(refused(slide)).toEqual(['flash_rate onEnter']);
            expect(calm.animations[0]).toBe(partner);
            expect(calm.onEnter).toBe(toggles);
            expect(calm.animations[1]!.effect).toEqual({ ...ramp.effect, delay: 1000 });
            // It ends a whole window before the end of the 32 s that are looked at of the Pulse, and the note says so.
            expect(lastEvent(calm.animations[1]!.effect)).toBeLessThanOrEqual(
                2000 + 16 * 2000 - SCENE_LIMITS.flashWindowMs,
            );
            expect(refusedTruly({ ...slide, animations: calm.animations })).toEqual([]);
            expect(calm.changes).toEqual([
                expect.objectContaining({
                    kind: 'delayed',
                    detail: expect.stringMatching(/starts 1000 ms later, at 1000 ms.*ends within the first 16 cycles/),
                }),
            ]);
        });

        it('it is left out when its turn would come after the looked-at part, not started there', () => {
            // The Pulse of 1 s starts at 2 s and is looked at until 18 s; a turn at 18 s was what the repair made of it.
            const partner = animation(fade(PULSE, 1000, 'indefinite', 2000));
            const slide = parts([partner, animation(fade(RAMP, 400, 5))], toggles);
            const calm = calmMotion(slide);
            const old = parts([partner, animation(fade(RAMP, 400, 5, 18_000))], toggles);

            expect(refused(slide)).toEqual(['flash_rate onEnter']);
            expect(refused(old)).toEqual([]);
            expect(refusedTruly(old)).not.toEqual([]);
            expect(calm.animations).toEqual([partner]);
            expect(kinds(calm.changes)).toEqual(['left_out']);
            expect(refusedTruly({ ...slide, animations: calm.animations })).toEqual([]);
        });
    });
});

describe('where "an effect that goes on" begins and ends', () => {
    const beat = animation(fade(FLICKER, 400, 1));

    it('exactly 16 cycles end in view: the beat waits for them to end. 17 cycles go on: it is left out', () => {
        const ends = calmMotion(parts([animation(fade(PULSE, 400, 16)), beat]));
        const goes = calmMotion(parts([animation(fade(PULSE, 400, 17)), beat]));

        // 16 x 400 ms end at 6400 ms, with the last fall back to full opacity: the beat starts there, not before.
        expect(ends.animations).toHaveLength(2);
        expect(ends.animations[1]!.effect.delay).toBeGreaterThanOrEqual(6400);
        expect(refused(parts(ends.animations))).toEqual([]);
        expect(ends.changes.map((change) => change.detail).join(' ')).not.toContain('first 16 cycles');
        // The 17th cycle begins after the 16 that are looked at: the effect goes on, and nothing is put after them.
        expect(goes.animations).toHaveLength(1);
        expect(kinds(goes.changes)).toEqual(['left_out']);
        expect(refusedTruly(parts(goes.animations))).toEqual([]);
    });

    it('a size change that goes back takes two durations to the cycle, so its looked-at part is twice as long', () => {
        // 16 cycles of 800 ms are looked at, to 12 800 ms: a beat may end by 11 800 ms. The beat's own place, 6 s, is far
        // beyond 5 400 ms, which is where it would have to end beside a turn of the same 400 ms.
        const grows = animation(grow(2, 400, 'indefinite', true));
        const late = rotate(SHAKE7, 400, 1, 6000);
        const calm = calmMotion(parts([grows, animation(late)]));
        const result = calm.animations[1]!.effect;

        expect(calm.animations[0]).toBe(grows);
        expect(result.delay).toBe(6000);
        expect(lastEvent(result)).toBeGreaterThan(16 * 400 - SCENE_LIMITS.flashWindowMs);
        expect(lastEvent(result)).toBeLessThanOrEqual(16 * 800 - SCENE_LIMITS.flashWindowMs);
        expect(refusedTruly(parts(calm.animations))).toEqual([]);
        // Beside a turn of the same 400 ms (16 x 400 = 6400 ms looked at) there is no room for it: left out.
        const turns = calmMotion(parts([animation(rotate(ZIGZAG, 400, 'indefinite')), animation(late)]));

        expect(turns.animations).toHaveLength(1);
        expect(kinds(turns.changes)).toEqual(['left_out']);
    });

    it('the looked-at part begins with the delay of the effect that goes on', () => {
        // A turn of 1 s that begins at 5 s is looked at from 5 s to 21 s. A beat at 16 s fits there, ending by 20 s.
        const partner = animation(rotate(ZIGZAG, 1000, 'indefinite', 5000));
        const calm = calmMotion(parts([partner, animation(rotate(SHAKE7, 400, 1, 16_000))]));
        const result = calm.animations[1]!.effect;

        expect(calm.animations[0]).toBe(partner);
        expect(result.delay).toBeGreaterThanOrEqual(16_000);
        expect(lastEvent(result)).toBeLessThanOrEqual(5000 + 16 * 1000 - SCENE_LIMITS.flashWindowMs);
        expect(refusedTruly(parts(calm.animations))).toEqual([]);
        expect(kinds(calm.changes)).toEqual(['slowed']);
    });
});

describe('any effect the repair sets beside an effect that goes on is truly fine (seeded)', () => {
    it('never crowds a partner that is fine alone, over 2000 slides: single beats and repeating effects', () => {
        const checked: Record<'beat' | 'repeating', number> = { beat: 0, repeating: 0 };
        let repaired = 0;

        for (let seed = 1; seed <= 2000; seed++) {
            const animations = slideFor(seed);
            const calm = calmMotion(parts(animations));

            calm.animations.forEach((value, index) => {
                const role = (value.effect as Tagged).role;

                if (animations.includes(value) || role === 'partner') {
                    return;
                }

                repaired++;
                const earlier = calm.animations
                    .slice(0, index)
                    .filter(
                        (other) =>
                            (other.effect.repeat === 'indefinite' ||
                                other.effect.repeat > SCENE_LIMITS.motionMaxCycles) &&
                            (other.effect.kind === 'fade') === (value.effect.kind === 'fade'),
                    );

                if (earlier.length === 0 || refusedTruly(parts(earlier)).length > 0) {
                    return;
                }

                checked[role as 'beat' | 'repeating']++;
                expect(refusedTruly(parts([...earlier, value])), `seed ${seed}`).toEqual([]);
            });
        }

        // The generator makes repairs beside such partners often enough to mean something, of both kinds.
        expect(repaired).toBeGreaterThan(400);
        expect(checked.beat).toBeGreaterThan(150);
        expect(checked.repeating).toBeGreaterThan(100);
    });
});
