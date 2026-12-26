/**
 * The converter's motion safety (owner decision O-16, D-244/D-248, docs/interactive-slides.md "Flicker and shake"):
 * `calmMotion` leaves a slide that passes exactly as it is, and makes one that does not pass into one that does, by
 * slowing, delaying, spacing or leaving out as little as it can.
 *
 * The rule itself is the player's pure module (`sceneMotion.ts`); the shared vectors
 * (tests/Fixtures/scene/motion-cases.json, also read by Pest against the server's `SceneMotion`) are run through it here
 * as well, so the converter, the player and the server cannot drift apart.
 */
import { describe, expect, it } from 'vitest';

import {
    calmMotion,
    leaveOutWhatIsStillUnsafe,
    type MotionChange,
    type MotionParts,
} from '@/components/authoring/slides/scene/motion';
import { slideMotionProblems } from '@/components/slides/scene/sceneMotion';
import {
    SCENE_LIMITS,
    type SceneAnimation,
    type SceneEffect,
    type SceneHotspot,
    type SceneLayer,
    type SceneStep,
} from '@/components/slides/scene/types';

import vectors from '../../../../../../../tests/Fixtures/scene/motion-cases.json';

// ——— Builders ———

const box = { x: 0, y: 0, w: 100, h: 100 };
const layer = (key: string, over: Partial<SceneLayer> = {}): SceneLayer => ({
    key,
    media: 'p1',
    ...box,
    label: null,
    hidden: false,
    ...over,
});
const tap = (key: string, steps: SceneStep[]): SceneHotspot => ({
    key,
    ...box,
    label: 'ক',
    jump: null,
    steps,
    layer: null,
});
const parts = (over: Partial<MotionParts> = {}): MotionParts => ({
    layers: [layer('l1'), layer('l2')],
    hotspots: [],
    animations: [],
    onEnter: [],
    ...over,
});
const step = (at: number, op: 'show' | 'hide', on = 'l1'): SceneStep => ({ at, op, layer: on });
/** `count` alternating show and hide steps, `gap` ms apart, the first a show. */
const blinks = (count: number, gap: number, from = 0, on = 'l1'): SceneStep[] =>
    Array.from({ length: count }, (_, index) => step(from + index * gap, index % 2 === 0 ? 'show' : 'hide', on));
const animation = (effect: SceneEffect, on = 'l1'): SceneAnimation => ({ layer: on, effect });

const PULSE: [number, number][] = [
    [0, 1],
    [0.2, 0.5],
    [0.8, 0.5],
    [1, 1],
];
const TEETER: [number, number][] = [
    [0, 0],
    [0.1, 2],
    [0.2, 2],
    [0.4, -2],
    [0.6, 2],
    [0.8, -2],
    [1, 0],
];
/** Seven strokes of 30 degrees to and fro: 7 swings in one cycle. */
const SHAKE: [number, number][] = [
    [0, 0],
    [1 / 7, 30],
    [2 / 7, -30],
    [3 / 7, 30],
    [4 / 7, -30],
    [5 / 7, 30],
    [6 / 7, -30],
    [1, 0],
];
const DIP: [number, number][] = [
    [0, 1],
    [0.5, 0],
    [1, 1],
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
const calmed = (calm: ReturnType<typeof calmMotion>, from: MotionParts): MotionParts => ({
    layers: from.layers,
    hotspots: calm.hotspots,
    animations: calm.animations,
    onEnter: calm.onEnter,
});
const kinds = (changes: readonly MotionChange[]) => changes.map((change) => change.kind);

// ——— What must stay true of any result ———

const sameEffectShape = (a: SceneEffect, b: SceneEffect): boolean =>
    a.kind === b.kind &&
    (a.kind === 'scale'
        ? b.kind === 'scale' && a.autoRev === b.autoRev && JSON.stringify(a.by) === JSON.stringify(b.by)
        : JSON.stringify(a.kind === 'fade' || a.kind === 'rotate' ? a.keyframes : null) ===
          JSON.stringify(b.kind === 'fade' || b.kind === 'rotate' ? b.keyframes : null));

/** The toggles of one layer in one list, in order: the last of several steps at one instant, no step that repeats the state. */
function togglesOf(steps: readonly SceneStep[], on: string): SceneStep[] {
    const kept: SceneStep[] = [];

    steps
        .map((value, index) => ({ value, index }))
        .filter(({ value }) => value.layer === on)
        .sort((a, b) => a.value.at - b.value.at || a.index - b.index)
        .forEach(({ value }) => {
            if (kept.length > 0 && kept[kept.length - 1]!.at === value.at) {
                kept[kept.length - 1] = value;
            } else {
                kept.push(value);
            }
        });

    return kept.filter((value, index) => index === 0 || value.op !== kept[index - 1]!.op);
}

/**
 * Why `next` (an animation of the result) cannot be the old animation `old` after the repair; null when it can. These are
 * the promises about one effect: the same picture, the same kind of effect with the same keyframes (or size and "and
 * back"), changed only in `dur` / `repeat` / `delay` and only in the right direction (never faster, never earlier, never
 * more cycles), within the format, a repeating cycle not under the floor, and one that was not changed is the same object.
 */
function notTheSameEffect(old: SceneAnimation, next: SceneAnimation): string | null {
    const a = old.effect;
    const b = next.effect;

    if (old.layer !== next.layer) {
        return 'another picture';
    }

    if (!sameEffectShape(a, b)) {
        return 'another kind of effect, or other keyframes';
    }

    if (b.dur < a.dur) {
        return `faster (a cycle of ${b.dur} ms, was ${a.dur} ms)`;
    }

    if (b.dur > SCENE_LIMITS.maxMs) {
        return `a cycle of ${b.dur} ms is beyond the format`;
    }

    if (b.delay < a.delay) {
        return `earlier (a delay of ${b.delay} ms, was ${a.delay} ms)`;
    }

    if (b.delay > SCENE_LIMITS.maxMs) {
        return `a delay of ${b.delay} ms is beyond the format`;
    }

    if (b.repeat === 'indefinite') {
        if (a.repeat !== 'indefinite') {
            return 'repeats for ever, was finite';
        }
    } else if (!(Number.isInteger(b.repeat) && b.repeat >= 1)) {
        return `a repeat of ${b.repeat}`;
    } else if (a.repeat !== 'indefinite' && b.repeat > a.repeat) {
        return `more cycles (${b.repeat}, was ${a.repeat})`;
    }

    if ((b.repeat === 'indefinite' || b.repeat > 1) && b.dur < SCENE_LIMITS.minCycleMs) {
        return `a repeating cycle under the floor (${b.dur} ms)`;
    }

    if (a === b && next !== old) {
        return 'an untouched effect is not the same object';
    }

    return null;
}

/**
 * Whether the effects of the result are the effects before it, some left out, in the same order, each a permitted change
 * (`notTheSameEffect`) of the one it stands for. Which old effect a new one stands for is not read off its kind: two old
 * effects of one kind (say, two size changes by the same factor, of which the first was left out) can both be the one it
 * stands for, and the right one is the one that gives every other effect a partner too. So all the ways of pairing the
 * result with the old effects in their order are tried (memoised), and the check passes when one of them keeps every
 * promise. Null when so; else why not.
 */
function effectsNotKept(before: readonly SceneAnimation[], after: readonly SceneAnimation[]): string | null {
    const why = after.map((next) => before.map((old) => notTheSameEffect(old, next)));
    const memo = new Map<number, boolean>();
    /** Whether `after[i..]` can all be paired with effects of `before[j..]`, in order. */
    const pairs = (i: number, j: number): boolean => {
        if (i === after.length) {
            return true;
        }

        const key = i * (before.length + 1) + j;
        const known = memo.get(key);

        if (known !== undefined) {
            return known;
        }

        let found = false;

        for (let k = j; k < before.length && !found; k++) {
            found = why[i]![k] === null && pairs(i + 1, k + 1);
        }

        memo.set(key, found);

        return found;
    };

    if (pairs(0, 0)) {
        return null;
    }

    const alone = why.findIndex((reasons) => reasons.every((reason) => reason !== null));

    return alone >= 0
        ? `effect ${alone} of the result is no permitted change of any effect before it (${why[alone]!.join('; ')})`
        : 'no way of pairing the effects of the result with those before it, in order, keeps every promise';
}

/**
 * What the converter promises about any result, besides passing the check: nothing is invented (the same kinds of
 * effects with the same keyframes, never faster, never earlier, never more cycles, in the same order; steps of the same
 * layers with the same order of operations, never earlier), everything is within the format's limits, and a part that
 * the rule did not touch is the very same object.
 */
function promisesKept(before: MotionParts, after: MotionParts, label: string): void {
    expect(refused(after), `${label}: still refused`).toEqual([]);

    // Effects: a subsequence of the old ones, changed only in dur / repeat / delay, in the right direction.
    expect(effectsNotKept(before.animations, after.animations), `${label}: the effects`).toBeNull();

    // Steps.
    const lists: [string, readonly SceneStep[], readonly SceneStep[]][] = [
        ['onEnter', before.onEnter, after.onEnter],
        ...before.hotspots.map((hotspot, index): [string, readonly SceneStep[], readonly SceneStep[]] => [
            `hotspot ${index}`,
            hotspot.steps,
            after.hotspots[index]!.steps,
        ]),
    ];

    for (const [name, old, next] of lists) {
        for (const on of new Set([...old, ...next].map((value) => value.layer))) {
            const was = togglesOf(old, on);
            const now = togglesOf(next, on);

            if (
                JSON.stringify(old.filter((value) => value.layer === on)) ===
                JSON.stringify(next.filter((value) => value.layer === on))
            ) {
                continue;
            }

            expect(now.length, `${name} ${on}`).toBeLessThanOrEqual(was.length);
            expect(
                now.map((value) => value.op),
                `${name} ${on}: the order of the operations`,
            ).toEqual(was.slice(0, now.length).map((value) => value.op));

            now.forEach((value, index) => {
                expect(value.at, `${name} ${on}`).toBeGreaterThanOrEqual(was[index]!.at);
                expect(value.at, `${name} ${on}`).toBeLessThanOrEqual(SCENE_LIMITS.maxMs);
                expect(index === 0 || value.at > now[index - 1]!.at, `${name} ${on}: strictly later`).toBe(true);
            });
        }
    }

    // Buttons: the same, with their own words, jumps and boxes.
    expect(
        after.hotspots.map(({ steps: _steps, ...rest }) => rest),
        label,
    ).toEqual(before.hotspots.map(({ steps: _steps, ...rest }) => rest));
}

// ——— The tests ———

describe("a slide that already passes is left exactly as it is (the owner's deck)", () => {
    it('returns the very same arrays and no change for Pulse, Teeter, a banner on a tap and a reveal on entry', () => {
        const slide = parts({
            hotspots: [tap('h1', [step(0, 'show', 'l2'), step(1500, 'hide', 'l2')])],
            animations: [
                animation(fade(PULSE, 1000, 'indefinite')),
                animation(grow(1.05, 500, 'indefinite', true)),
                animation(rotate(TEETER, 500, 'indefinite'), 'l2'),
            ],
            onEnter: [step(500, 'show', 'l2')],
        });
        const calm = calmMotion(slide);

        expect(calm.changes).toEqual([]);
        expect(calm.hotspots).toBe(slide.hotspots);
        expect(calm.animations).toBe(slide.animations);
        expect(calm.onEnter).toBe(slide.onEnter);
    });

    it('keeps a Pulse at the fastest cycle the floor allows (400 ms: six swings in the busiest second)', () => {
        const slide = parts({ animations: [animation(fade(PULSE, 400, 'indefinite'))] });

        expect(refused(slide)).toEqual([]);
        expect(calmMotion(slide).animations).toBe(slide.animations);
    });

    it('does not touch show and hide at one instant: the last wins and it is one toggle', () => {
        const slide = parts({
            onEnter: Array.from({ length: 20 }, (_, index) => step(0, index % 2 === 0 ? 'hide' : 'show')),
        });

        expect(calmMotion(slide).onEnter).toBe(slide.onEnter);
    });
});

describe('the shared vectors (tests/Fixtures/scene/motion-cases.json)', () => {
    interface Vector {
        name: string;
        layer: { hidden: boolean; w: number; h: number };
        animations: SceneAnimation[];
        onEnter: SceneStep[];
        hotspotSteps: SceneStep[][];
        expect: 'ok' | 'flash_rate' | 'shake_rate' | 'steps_dense';
        path: string;
    }

    const all = vectors as unknown as Vector[];
    const slideOf = (vector: Vector): MotionParts => {
        const copy = structuredClone(vector);

        return {
            layers: [
                layer('l1', { w: copy.layer.w, h: copy.layer.h, hidden: copy.layer.hidden }),
                layer('l2', { w: 100, h: 100 }),
            ],
            hotspots: copy.hotspotSteps.map((steps, index) => tap(`h${index + 1}`, steps)),
            animations: copy.animations,
            onEnter: copy.onEnter,
        };
    };

    it('are all there (82 at the time of writing, every code)', () => {
        expect(all.length).toBeGreaterThanOrEqual(80);
        expect(new Set(all.map((vector) => vector.expect))).toEqual(
            new Set(['ok', 'flash_rate', 'shake_rate', 'steps_dense']),
        );
    });

    it.each(all.map((vector) => [vector.name, vector] as const))('%s: the check says what the server says', (_n, v) => {
        expect(refused(slideOf(v))).toEqual(v.expect === 'ok' ? [] : [`${v.expect} ${v.path}`]);
    });

    it.each(all.map((vector) => [vector.name, vector] as const))(
        '%s: the converter leaves it, or makes it pass',
        (_n, v) => {
            const slide = slideOf(v);
            const calm = calmMotion(slide);

            if (v.expect === 'ok') {
                expect(calm.changes).toEqual([]);
                expect(calm.hotspots).toBe(slide.hotspots);
                expect(calm.animations).toBe(slide.animations);
                expect(calm.onEnter).toBe(slide.onEnter);

                return;
            }

            expect(calm.changes.length).toBeGreaterThan(0);
            promisesKept(slide, calmed(calm, slide), v.name);

            // And a result is a fixed point: judged again it needs nothing.
            const again = calmMotion(calmed(calm, slide));

            expect(again.changes).toEqual([]);
            expect(again.animations).toEqual(calm.animations);
            expect(again.onEnter).toEqual(calm.onEnter);
        },
    );
});

describe('an effect that is too fast alone is slowed to the shortest cycle that is not', () => {
    const alone = (effect: SceneEffect) => parts({ animations: [animation(effect)] });
    const durOf = (calm: ReturnType<typeof calmMotion>) => calm.animations[0]!.effect.dur;

    it('seven 30 degree strokes in 400 ms: 7 swings must span a second, 6/7 of the cycle: 1167 ms, and not 1166', () => {
        const slide = alone(rotate(SHAKE, 400, 'indefinite'));
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['shake_rate animations.0.effect']);
        expect(durOf(calm)).toBe(1167);
        expect(calm.changes).toEqual([
            expect.objectContaining({
                layer: 'l1',
                kind: 'slowed',
                detail: expect.stringContaining('400 ms to 1167 ms'),
            }),
        ]);
        expect(refused(calmed(calm, slide))).toEqual([]);
        expect(refused(alone(rotate(SHAKE, 1166, 'indefinite')))).toEqual(['shake_rate animations.0.effect']);
        expect(calm.animations[0]!.effect).toMatchObject({ kind: 'rotate', keyframes: SHAKE, repeat: 'indefinite' });
    });

    it('a fixed number of cycles runs proportionally fewer, so it takes about as long (10 x 400 ms = 3 x 1167 ms)', () => {
        const calm = calmMotion(alone(rotate(SHAKE, 400, 10)));

        expect(calm.animations[0]!.effect).toMatchObject({ dur: 1167, repeat: 3 });
        expect(calm.changes[0]!.detail).toContain('repeated 3 times, not 10');
        // Slowed so far that it is a single cycle: the repeat stops at 1, never 0.
        expect(calmMotion(alone(rotate(SHAKE, 400, 2))).animations[0]!.effect).toMatchObject({
            dur: 1167,
            repeat: 1,
        });
    });

    it('a single cycle shorter than the floor is slowed too (the floor only holds for a repeating cycle)', () => {
        expect(alone(rotate(SHAKE, 399, 1)).animations).toHaveLength(1);
        expect(calmMotion(alone(rotate(SHAKE, 399, 1))).animations[0]!.effect).toMatchObject({ dur: 1167, repeat: 1 });
    });

    it('8 keyframes of 1 and 0 in 400 ms, endless (vector): one swing per keyframe, slowed until 6 fit in a second', () => {
        const flicker: [number, number][] = [
            [0, 1],
            [1 / 7, 0],
            [2 / 7, 1],
            [3 / 7, 0],
            [4 / 7, 1],
            [5 / 7, 0],
            [6 / 7, 1],
            [1, 0],
        ];
        const slide = alone(fade(flicker, 400, 'indefinite'));
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate animations.0.effect']);
        expect(refused(calmed(calm, slide))).toEqual([]);
        // The shortest: one millisecond less is refused again.
        expect(refused(alone(fade(flicker, durOf(calm) - 1, 'indefinite')))).toEqual([
            'flash_rate animations.0.effect',
        ]);
        expect(durOf(calm)).toBeGreaterThan(400);
    });

    it('a size change that pulses too fast is slowed the same way', () => {
        // Each grows to double and back in 40 ms: 2 swings. Three in a row are 6 (allowed), four are 8.
        const chain = Array.from({ length: 4 }, (_, index) => animation(grow(2, 20, 1, true, index * 100)));
        const slide = parts({ animations: chain });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['shake_rate animations.3.effect']);
        expect(refused(calmed(calm, slide))).toEqual([]);
        promisesKept(slide, calmed(calm, slide), 'chain of size changes');
    });

    it('leaves out an effect that is too fast at any speed (keyframes 0.0001 apart), and keeps the others', () => {
        const hopeless: [number, number][] = [
            [0, 0],
            [0.0001, 1],
            [0.0002, 0],
            [0.0003, 1],
            [0.0004, 0],
            [0.0005, 1],
            [0.0006, 0],
            [1, 0],
        ];
        const keep = animation(fade(PULSE, 1000, 'indefinite'), 'l2');
        const slide = parts({ animations: [animation(fade(hopeless, 1000, 1)), keep] });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate animations.0.effect']);
        expect(calm.animations).toEqual([keep]);
        expect(calm.animations[0]).toBe(keep);
        expect(kinds(calm.changes)).toEqual(['left_out']);
        expect(calm.changes[0]!.detail).toContain('left out');
        expect(refused(calmed(calm, slide))).toEqual([]);
    });
});

describe('effects that clash with the others of their picture', () => {
    it('24 single dips 100 ms apart: every dip is kept as it is and starts later, three a second, in order', () => {
        const chain = Array.from({ length: 24 }, (_, index) => animation(fade(DIP, 100, 1, index * 100)));
        const slide = parts({ animations: chain });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate animations.3.effect']);
        expect(calm.animations).toHaveLength(24);
        expect(calm.animations.map((value) => value.effect.dur)).toEqual(Array(24).fill(100));
        expect(calm.animations.map((value) => value.effect.delay)).toEqual(
            Array.from({ length: 24 }, (_, index) => Math.floor(index / 3) * 1000 + (index % 3) * 100),
        );
        // The first three are the very same objects: nothing was changed there.
        expect(calm.animations.slice(0, 3)).toEqual(chain.slice(0, 3));
        // One note for the layer, not one for each of the 21 dips.
        expect(calm.changes).toEqual([
            expect.objectContaining({
                layer: 'l1',
                kind: 'delayed',
                detail: expect.stringContaining('and 20 more like it'),
            }),
        ]);
        promisesKept(slide, calmed(calm, slide), '24 dips');
    });

    it('two endless Pulses on one picture: the first stays, the second slows down (an effect that goes on slows first)', () => {
        const first = animation(fade(PULSE, 400, 'indefinite'));
        const second = animation(fade(PULSE, 400, 'indefinite', 100));
        const slide = parts({ animations: [first, second] });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate animations.1.effect']);
        expect(calm.animations[0]).toBe(first);
        expect(calm.animations[1]!.effect.dur).toBeGreaterThan(400);
        expect(calm.animations[1]!.effect.delay).toBe(100);
        expect(kinds(calm.changes)).toEqual(['slowed']);
        promisesKept(slide, calmed(calm, slide), 'two pulses');
    });

    it('a turn and a size change of one picture are counted together, a fade beside them is counted apart', () => {
        const turns = Array.from({ length: 4 }, (_, index) =>
            animation(
                rotate(
                    [
                        [0, 0],
                        [0.5, 30],
                        [1, 0],
                    ],
                    100,
                    1,
                    index * 100,
                ),
            ),
        );
        const slide = parts({
            animations: [
                ...turns,
                animation(grow(2, 400, 'indefinite', true)),
                animation(fade(PULSE, 400, 'indefinite')),
            ],
        });
        const calm = calmMotion(slide);

        expect(refused(slide).length).toBeGreaterThan(0);
        promisesKept(slide, calmed(calm, slide), 'turns, size change and fade');
        // The fade is not touched by the shaking of its picture.
        expect(calm.animations.at(-1)).toBe(slide.animations.at(-1));
    });

    it("pictures do not add up: a strobe on one is mended, the other's Pulse is the same object", () => {
        const pulse = animation(fade(PULSE, 400, 'indefinite'), 'l2');
        const slide = parts({
            animations: [pulse, ...Array.from({ length: 6 }, (_, index) => animation(fade(DIP, 100, 1, index * 100)))],
        });
        const calm = calmMotion(slide);

        expect(calm.animations[0]).toBe(pulse);
        expect(calm.changes.every((change) => change.layer === 'l1')).toBe(true);
        promisesKept(slide, calmed(calm, slide), 'two layers');
    });
});

describe('how an effect that is both too fast and in the way is mended', () => {
    const flicker: [number, number][] = [
        [0, 1],
        [1 / 7, 0],
        [2 / 7, 1],
        [3 / 7, 0],
        [4 / 7, 1],
        [5 / 7, 0],
        [6 / 7, 1],
        [1, 0],
    ];

    it('a single beat that is too fast alone and clashes with the others gets its own shortest cycle and then waits', () => {
        const dips = [animation(fade(DIP, 100, 1, 0)), animation(fade(DIP, 100, 1, 100))];
        const beat = animation(fade(flicker, 400, 1, 150));
        const alone = calmMotion(parts({ animations: [beat] })).animations[0]!.effect;
        const slide = parts({ animations: [...dips, beat] });
        const calm = calmMotion(slide);
        const result = calm.animations[2]!.effect;

        expect(refused(slide)).toEqual(['flash_rate animations.2.effect']);
        expect(calm.animations[0]).toBe(dips[0]);
        expect(calm.animations[1]).toBe(dips[1]);
        expect(result.dur).toBe(alone.dur);
        expect(result.dur).toBeGreaterThan(400);
        expect(result.delay).toBeGreaterThan(150);
        expect(kinds(calm.changes)).toEqual(['slowed']);
        expect(calm.changes[0]!.detail).toMatch(
            new RegExp(
                `slowed from a cycle of 400 ms to ${result.dur} ms; its fade starts ${result.delay - 150} ms later`,
            ),
        );
        promisesKept(slide, calmed(calm, slide), 'too fast and in the way');
    });

    it('an effect that repeats with a cycle under the floor is for the floor to fix: not analysed, not touched', () => {
        // The server refuses it as cycle_short; the builder never makes one. The rate rule leaves it alone.
        const under = animation(fade(DIP, 100, 'indefinite'), 'l2');
        const slide = parts({
            animations: [under, ...Array.from({ length: 6 }, (_, index) => animation(fade(DIP, 100, 1, index * 100)))],
        });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate animations.4.effect']);
        expect(calm.animations[0]).toBe(under);
        expect(calm.changes.every((change) => change.layer === 'l1')).toBe(true);
    });
});

describe('show and hide steps', () => {
    it('32 alternating steps 50 ms apart on entry: all kept, six to a second, the first six where they were', () => {
        const strobe = blinks(32, 50);
        const slide = parts({ onEnter: strobe });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['steps_dense onEnter']);
        expect(calm.onEnter).toHaveLength(32);
        expect(calm.onEnter.map((value) => value.at)).toEqual(
            Array.from({ length: 32 }, (_, index) => Math.floor(index / 6) * 1000 + (index % 6) * 50),
        );
        // The same operations in the same order, so the picture ends as it did.
        expect(calm.onEnter.map((value) => value.op)).toEqual(strobe.map((value) => value.op));
        expect(calm.changes).toEqual([
            expect.objectContaining({
                layer: 'l1',
                kind: 'spaced',
                detail: expect.stringContaining('when the slide appears'),
            }),
        ]);
        expect(calm.hotspots).toBe(slide.hotspots);
    });

    it('16 steps 100 ms apart on a tap: 0 to 500, 1000 to 1500, 2000 to 2300; another tap and another picture are untouched', () => {
        const calmTap = tap('h1', blinks(16, 100));
        const otherTap = tap('h2', blinks(4, 100));
        const otherLayer = [...blinks(6, 100, 0, 'l2')];
        const slide = parts({ hotspots: [calmTap, otherTap, tap('h3', otherLayer)] });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['steps_dense hotspots.0.steps']);
        expect(calm.hotspots[0]!.steps.map((value) => value.at)).toEqual([
            ...[0, 100, 200, 300, 400, 500],
            ...[1000, 1100, 1200, 1300, 1400, 1500],
            ...[2000, 2100, 2200, 2300],
        ]);
        expect(calm.hotspots[1]).toBe(otherTap);
        expect(calm.hotspots[2]).toBe(slide.hotspots[2]);
        // The tap itself is the same button: only its steps changed.
        expect(calm.hotspots[0]).toEqual({ ...calmTap, steps: calm.hotspots[0]!.steps });
    });

    it('of several steps at one instant the last wins, and a step that repeats the state is not kept when a layer is spaced', () => {
        // Per instant two steps, the last alternating: 15 toggles 50 ms apart, behind 15 steps that the later ones undo.
        const noisy: SceneStep[] = [];

        for (let index = 0; index < 15; index++) {
            noisy.push(
                step(index * 50, index % 2 === 0 ? 'hide' : 'show'),
                step(index * 50, index % 2 === 0 ? 'show' : 'hide'),
            );
        }

        // (a repeat of the state in between: "show" after "show" at 1 s)
        const slide = parts({ onEnter: [...noisy, step(900, 'show'), step(900, 'show')] });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['steps_dense onEnter']);
        expect(calm.onEnter.length).toBeLessThan(slide.onEnter.length);
        expect(calm.onEnter.map((value) => value.op)).toEqual(togglesOf(slide.onEnter, 'l1').map((value) => value.op));
        promisesKept(slide, calmed(calm, slide), 'noisy steps');
    });

    it('a step list that would end after 60 s leaves out the last steps, and says so', () => {
        const slide = parts({ onEnter: blinks(12, 10, 59_000) });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['steps_dense onEnter']);
        // 59000 ... 59050 (six), 60000 (the 7th), and the 8th would be at 60010: out of the format.
        expect(calm.onEnter.map((value) => value.at)).toEqual([59_000, 59_010, 59_020, 59_030, 59_040, 59_050, 60_000]);
        expect(kinds(calm.changes)).toEqual(['left_out']);
        expect(calm.changes[0]!.detail).toContain('the last 5 were left out');
        expect(refused(calmed(calm, slide))).toEqual([]);
    });

    it("on-enter toggles keep their instants and the layer's Pulse gives way to them", () => {
        const toggles = blinks(6, 80);
        const slide = parts({ animations: [animation(fade(PULSE, 400, 'indefinite'))], onEnter: toggles });
        const calm = calmMotion(slide);

        expect(refused(slide)).toEqual(['flash_rate onEnter']);
        expect(calm.onEnter).toBe(toggles);
        expect(calm.animations[0]!.effect.dur).toBeGreaterThan(400);
        expect(kinds(calm.changes)).toEqual(['slowed']);
        promisesKept(slide, calmed(calm, slide), 'toggles beside a Pulse');
    });
});

describe('the last resort', () => {
    it('leaves out what the check still names, and says so', () => {
        const unsafe = parts({
            hotspots: [tap('h1', blinks(32, 50))],
            animations: [animation(fade(PULSE, 400, 'indefinite')), animation(fade(PULSE, 400, 'indefinite', 100))],
            onEnter: blinks(12, 50),
        });
        const result = leaveOutWhatIsStillUnsafe(unsafe, []);

        expect(refused(unsafe).length).toBeGreaterThan(0);
        expect(refused({ ...unsafe, ...result })).toEqual([]);
        expect(result.changes.length).toBeGreaterThan(0);
        expect(result.changes.every((change) => change.kind === 'left_out')).toBe(true);
        // The tap area stays when it has nothing but steps and they were all left out? It goes (no dead button).
        expect(result.hotspots).toEqual([]);
    });

    it('returns a slide that passes as it is', () => {
        const slide = parts({ animations: [animation(fade(PULSE, 1000, 'indefinite'))] });
        const changes: MotionChange[] = [];
        const result = leaveOutWhatIsStillUnsafe(slide, changes);

        expect(result.animations).toBe(slide.animations);
        expect(result.changes).toBe(changes);
    });
});

describe('the check of the promises (promisesKept) still fails for a change that is not allowed', () => {
    // The check used to pair every effect of the result with the first old effect of its kind, and judge only that
    // pair. When an earlier effect of the same kind had been left out, a kept effect was judged against the wrong one and
    // a correct result failed (fuzz seed 97). Now every order-preserving pairing is tried. It must not have become
    // weaker: whatever no pairing can explain still fails. Each case below changes ONE thing.
    const pulse = animation(fade(PULSE, 1000, 'indefinite'));
    const timed = animation(fade(PULSE, 1000, 3, 500));
    const turn = animation(rotate(TEETER, 500, 'indefinite'));
    const changed = (old: SceneAnimation, over: Partial<SceneEffect>): SceneAnimation => ({
        ...old,
        effect: { ...old.effect, ...over } as SceneEffect,
    });
    const kept = (list: SceneAnimation[], after: SceneAnimation[]) => effectsNotKept(list, after);

    it('accepts what the promises allow: slower, later, fewer cycles, some left out, the same objects when untouched', () => {
        expect(kept([pulse, timed, turn], [pulse, timed, turn])).toBeNull();
        expect(kept([pulse, timed, turn], [])).toBeNull();
        expect(kept([pulse, timed, turn], [changed(pulse, { dur: 1167 }), turn])).toBeNull();
        expect(kept([pulse, timed, turn], [changed(timed, { dur: 1500, repeat: 2, delay: 700 })])).toBeNull();
        expect(
            kept([pulse, timed, turn], [changed(timed, { repeat: 1 }), changed(turn, { delay: 60_000 })]),
        ).toBeNull();
    });

    it('pairs an effect with the old one it really is, when an earlier one of its kind was left out (seed 97)', () => {
        const left = animation(grow(0.5, 3000, 3, true, 59_000));
        const stays = animation(grow(0.5, 450, 2, true, 1000));

        // The kept effect is the very same object as the second old one. Paired with the first of its kind it would be
        // "faster" than that one; paired with the second it is untouched.
        expect(kept([left, stays], [stays])).toBeNull();
        // And what is only slower than the second one is also explained by the second, not by the first.
        expect(kept([left, stays], [changed(stays, { dur: 600 })])).toBeNull();
        // The promise is still judged against that second one: faster than it is not allowed.
        expect(kept([left, stays], [changed(stays, { dur: 449 })])).toContain('faster');
    });

    it('still fails for an effect that is faster than every effect it could be', () => {
        expect(kept([pulse], [changed(pulse, { dur: 999 })])).toContain('faster');
        expect(
            kept(
                [animation(grow(2, 3000, 3, true)), animation(grow(2, 450, 2, true))],
                [animation(grow(2, 449, 2, true))],
            ),
        ).toContain('faster');
    });

    it('still fails for an effect that starts earlier, runs more cycles or repeats for ever', () => {
        expect(kept([timed], [changed(timed, { delay: 499 })])).toContain('earlier');
        expect(kept([timed], [changed(timed, { repeat: 4 })])).toContain('more cycles');
        expect(kept([timed], [changed(timed, { repeat: 'indefinite' })])).toContain('for ever');
        expect(kept([timed], [changed(timed, { repeat: 0 })])).toContain('repeat of 0');
        expect(kept([timed], [changed(timed, { repeat: 1.5 })])).toContain('repeat of 1.5');
    });

    it('still fails beyond the format and under the floor of a repeating cycle', () => {
        const slow = animation(fade(PULSE, 59_000, 1, 59_000));

        expect(kept([slow], [changed(slow, { dur: 60_001 })])).toContain('beyond the format');
        expect(kept([slow], [changed(slow, { delay: 60_001 })])).toContain('beyond the format');
        expect(kept([slow], [changed(slow, { dur: 60_000, delay: 60_000 })])).toBeNull();
        // A cycle that repeats must not be under 400 ms (a single cycle may be).
        const brief = animation(fade(PULSE, 300, 'indefinite'));

        expect(kept([brief], [changed(brief, { dur: 300 })])).toContain('under the floor');
        expect(kept([animation(fade(PULSE, 300, 1))], [animation(fade(PULSE, 300, 1))])).toBeNull();
    });

    it('still fails for an effect that was invented, changed, moved to another picture or kept twice', () => {
        expect(kept([], [pulse])).not.toBeNull();
        expect(kept([pulse], [pulse, pulse])).not.toBeNull();
        expect(kept([pulse], [changed(pulse, { keyframes: [...DIP] })])).toContain('other keyframes');
        expect(kept([turn], [animation(fade(PULSE, 500, 'indefinite'))])).not.toBeNull();
        expect(kept([pulse], [{ layer: 'l2', effect: pulse.effect }])).toContain('another picture');
        const size = animation(grow(1.05, 500, 'indefinite', true));

        expect(kept([size], [animation(grow(1.5, 500, 'indefinite', true))])).not.toBeNull();
        expect(kept([size], [animation(grow(1.05, 500, 'indefinite', false))])).not.toBeNull();
    });

    it('still fails for effects in another order, and for an untouched effect that is not the same object', () => {
        expect(kept([pulse, turn], [turn, pulse])).toContain('no way of pairing');
        expect(kept([pulse, turn], [pulse, turn])).toBeNull();
        // An effect nobody changed must come back as the very object it was (the rule leaves a slide that passes alone).
        expect(kept([pulse], [{ layer: 'l1', effect: pulse.effect }])).toContain('same object');
    });

    it('says which effect it is that no old effect explains', () => {
        expect(kept([pulse, turn], [pulse, changed(turn, { dur: 1 })])).toMatch(
            /^effect 1 of the result is no permitted change of any effect before it \(.*faster/,
        );
    });

    it('promisesKept itself fails with it (the whole check, not only its helper)', () => {
        const before = parts({ animations: [pulse, turn] });

        expect(() => promisesKept(before, parts({ animations: [pulse, turn] }), 'same')).not.toThrow();
        expect(() =>
            promisesKept(before, parts({ animations: [pulse, changed(turn, { dur: 400 })] }), 'faster'),
        ).toThrow(/the effects/);
        expect(() => promisesKept(before, parts({ animations: [turn, pulse] }), 'reordered')).toThrow(/the effects/);
    });
});

describe('any slide (seeded fuzz)', () => {
    // A small deterministic generator (mulberry32), so a failure can be repeated.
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

    function slideFor(seed: number): MotionParts {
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
        const effectOf = (): SceneEffect => {
            const repeat = pick<number | 'indefinite'>([1, 1, 2, 3, 5, 20, 1000, 'indefinite']);
            const dur = repeat === 1 ? pick([1, 20, 57, 100, 399, 400, 1000, 5000]) : pick([400, 450, 800, 1000, 3000]);
            const delay = pick([0, 0, 100, 300, 1000, 5000, 59_000]);
            const kind = pick(['fade', 'rotate', 'scale'] as const);

            if (kind === 'fade') {
                return { kind, keyframes: frames([0, 0.1, 0.5, 0.9, 1]), dur, repeat, delay };
            }

            if (kind === 'rotate') {
                return { kind, keyframes: frames([-360, -30, 0, 2, 30, 360]), dur, repeat, delay };
            }

            const by = pick([0.5, 1, 1.05, 1.5, 2]);

            return { kind, by: [by, pick([by, 1, 2])], dur, autoRev: next() < 0.5, repeat, delay };
        };
        const stepsOf = (max: number): SceneStep[] =>
            Array.from({ length: Math.floor(next() * (max + 1)) }, () =>
                step(
                    pick([0, 0, 10, 20, 30, 40, 50, 60, 70, 100, 200, 500, 1000, 5000, 59_900, 60_000]),
                    pick(['show', 'hide'] as const),
                    pick(['l1', 'l2']),
                ),
            );

        return {
            layers: [layer('l1'), layer('l2')],
            hotspots: Array.from({ length: Math.floor(next() * 3) }, (_, index) => tap(`h${index}`, stepsOf(16))),
            animations: Array.from({ length: Math.floor(next() * 11) }, () =>
                animation(effectOf(), pick(['l1', 'l2'])),
            ),
            onEnter: stepsOf(32),
        };
    }

    it('always comes out passing, within the format, and needing nothing more', () => {
        let changed = 0;

        for (let seed = 1; seed <= 250; seed++) {
            const slide = slideFor(seed);
            const calm = calmMotion(slide);
            const after = calmed(calm, slide);

            promisesKept(slide, after, `seed ${seed}`);

            for (const value of calm.animations) {
                for (const time of [value.effect.dur, value.effect.delay]) {
                    expect(Number.isInteger(time) && time >= 0 && time <= SCENE_LIMITS.maxMs, `seed ${seed}`).toBe(
                        true,
                    );
                }
            }

            for (const value of [...calm.onEnter, ...calm.hotspots.flatMap((hotspot) => hotspot.steps)]) {
                expect(value.at >= 0 && value.at <= SCENE_LIMITS.maxMs, `seed ${seed}`).toBe(true);
            }

            const again = calmMotion(after);

            expect(again.changes, `seed ${seed}`).toEqual([]);
            expect(calmMotion(slide), `seed ${seed}: deterministic`).toEqual(calm);

            if (calm.changes.length > 0) {
                changed++;
            }
        }

        // The generator makes crowded slides often enough to mean something, and not only crowded ones.
        expect(changed).toBeGreaterThan(80);
        expect(changed).toBeLessThan(250);
    });
});
