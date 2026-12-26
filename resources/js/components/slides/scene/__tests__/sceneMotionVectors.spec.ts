/**
 * The player against the shared motion vectors (tests/Fixtures/scene/motion-cases.json, read by Pest as well).
 *
 * The server (`SceneValidator` / `SceneMotion`) is the authority on which slide may be saved: it refuses with one code
 * and one path, or says ok. This spec feeds the SAME file to the player's two walls and asks:
 *
 * 1. the check (`slideMotionProblems`) says exactly what the server says: nothing, or the one code at the one path;
 * 2. the guard (`parseScene`) plays an ok slide as it is, and never plays a refused one: what the server names is left
 *    out, nothing else of the other parts is touched, and the check finds nothing in what is left.
 */
import { describe, expect, it } from 'vitest';

import { parseScene } from '../sceneGuard';
import { type MotionCode, slideMotionProblems } from '../sceneMotion';
import { SCENE_LIMITS } from '../types';
import { delivered } from './sceneFixtures';
import { type MotionCase, MOTION_CASES, motionCase, motionScene, motionSlide } from './sceneMotionCases';

const NAMED = MOTION_CASES.map((c) => [c.name, c] as const);

/** What the guard makes of a case's slide: the slide, and how many parts it left out. */
function guarded(c: MotionCase) {
    const result = parseScene(delivered(motionScene(c)));

    if (!result.ok) {
        throw new Error(`The guard refused the whole scene of "${c.name}".`);
    }

    return {
        slide: result.parsed.scene.slides[0]!,
        dropped: result.parsed.dropped,
        input: motionSlide(c, { end: true }),
    };
}

describe('the vectors file', () => {
    it('has the cases the algorithm is judged by: every code, the owner’s deck, both sides of the edges', () => {
        const codes = new Set(MOTION_CASES.map((c) => c.expect));
        const count = (code: string) => MOTION_CASES.filter((c) => c.expect === code).length;

        expect([...codes].sort()).toEqual(['flash_rate', 'ok', 'shake_rate', 'steps_dense']);
        expect(MOTION_CASES.length).toBeGreaterThanOrEqual(80);
        expect(['flash_rate', 'shake_rate', 'steps_dense', 'ok'].map(count).every((n) => n >= 5)).toBe(true);
        expect(MOTION_CASES.filter((c) => c.name.startsWith('owner:')).length).toBeGreaterThanOrEqual(8);
        expect(MOTION_CASES.filter((c) => c.name.startsWith('edge:')).length).toBeGreaterThanOrEqual(10);
    });

    it('names every case once, has the harness’s fields and names a path exactly when it is refused', () => {
        expect(new Set(MOTION_CASES.map((c) => c.name)).size).toBe(MOTION_CASES.length);

        for (const c of MOTION_CASES) {
            expect(Object.keys(c)).toEqual([
                'name',
                'note',
                'layer',
                'animations',
                'onEnter',
                'hotspotSteps',
                'expect',
                'path',
            ]);
            expect(typeof c.note, c.name).toBe('string');
            expect(c.path === '', c.name).toBe(c.expect === 'ok');
        }
    });

    it('finds a case by name and fails loudly for a name that is gone', () => {
        expect(motionCase('owner: Pulse, 1000 ms, endless').expect).toBe('ok');
        expect(() => motionCase('no such vector')).toThrow('no such vector');
    });
});

describe('the check says what the server says', () => {
    it.each(NAMED)('%s', (_name, c) => {
        const problems = slideMotionProblems(motionSlide(c)).map((p) => [p.code, p.path]);

        expect(problems).toEqual(c.expect === 'ok' ? [] : [[c.expect, c.path]]);
    });
});

describe('the guard plays what the server accepts, and never what it refuses', () => {
    describe.each(NAMED.filter(([, c]) => c.expect === 'ok'))('%s', (_name, c) => {
        it('is played as it is, with nothing left out', () => {
            const { slide, dropped, input } = guarded(c);

            expect(slide).toEqual(input);
            expect(dropped).toBe(0);
        });
    });

    describe.each(NAMED.filter(([, c]) => c.expect !== 'ok'))('%s', (_name, c) => {
        it('leaves out what the server names, and plays nothing that strobes or shakes', () => {
            const { slide, dropped, input } = guarded(c);

            expect(dropped).toBeGreaterThan(0);
            expect(slideMotionProblems(slide)).toEqual([]);

            const [kind, index, tail] = c.path.split('.');

            if (kind === 'animations') {
                // Everything before the animation the server names is played as it came; that animation goes (and, if the
                // timeline is still too busy without it, the next one that makes it so, until it is not).
                expect(slide.animations.slice(0, Number(index))).toEqual(input.animations.slice(0, Number(index)));
                expect(slide.animations.length).toBeLessThan(input.animations.length);
                expect(input.animations).toEqual(expect.arrayContaining(slide.animations));
                expect(slide.onEnter).toEqual(input.onEnter);
                expect(slide.hotspots).toEqual(input.hotspots);
            } else if (kind === 'onEnter') {
                expect(slide.animations).toEqual(input.animations);
                expect(slide.onEnter.length).toBeLessThan(input.onEnter.length);
                expect(slide.hotspots).toEqual(input.hotspots);
            } else {
                // A tap area keeps its place and its jump; only the steps of the crowded layers are not played.
                expect(tail).toBe('steps');
                expect(slide.animations).toEqual(input.animations);
                expect(slide.onEnter).toEqual(input.onEnter);
                expect(slide.hotspots.map((h) => h.key)).toEqual(input.hotspots.map((h) => h.key));
                slide.hotspots.forEach((h, i) => {
                    expect(h.jump).toEqual({ end: true });

                    if (i === Number(index)) {
                        expect(h.steps.length).toBeLessThan(input.hotspots[i]!.steps.length);
                    } else {
                        expect(h).toEqual(input.hotspots[i]);
                    }
                });
            }
        });
    });
});

describe('what the guard keeps of a refused case (the player is as kind as the rule allows)', () => {
    const kept = (name: string) => guarded(motionCase(name)).slide;

    it('keeps the first three dips and leaves out the fourth, as the server names the fourth', () => {
        const slide = kept('strobe: 4 chained single-cycle dips 100 ms apart');

        expect(slide.animations.map((a) => a.effect.delay)).toEqual([0, 100, 200]);
    });

    it('keeps the first six turns and leaves out the seventh', () => {
        const slide = kept('edge: 7 chained single turns, 100 ms apart');

        expect(slide.animations).toHaveLength(6);
    });

    it('keeps the Pulse and leaves out the six on-enter toggles that would make it a strobe', () => {
        const slide = kept('Pulse plus 6 on-enter toggles within 500 ms');

        expect(slide.animations).toHaveLength(1);
        expect(slide.onEnter).toEqual([]);
    });

    it('keeps the other layer’s steps when only one layer strobes', () => {
        const c = motionCase('steps of different layers do not add up');
        expect(guarded(c).dropped).toBe(0);

        const busy = structuredClone(motionCase('edge: 7 toggles within 600 ms'));
        busy.onEnter = [...busy.onEnter, { at: 0, op: 'show', layer: 'l2' }, { at: 3000, op: 'hide', layer: 'l2' }];
        const { slide } = guarded(busy);

        expect(slide.onEnter).toEqual([
            { at: 0, op: 'show', layer: 'l2' },
            { at: 3000, op: 'hide', layer: 'l2' },
        ]);
    });

    it('keeps a tap area with a jump when its busy steps go, and takes a tap area with nothing left away', () => {
        const busy = motionCase('strobe: 32 show and hide steps 50 ms apart on a tap');
        const withJump = guarded(busy).slide.hotspots;

        expect(withJump).toHaveLength(1);
        expect(withJump[0]!.jump).toEqual({ end: true });
        expect(withJump[0]!.steps).toEqual([]);

        // Without a jump the button would be dead: it is left out, as every button with nothing to do is.
        const scene = motionScene(busy, null);
        const result = parseScene(delivered(scene));

        expect(result.ok && result.parsed.scene.slides[0]!.hotspots).toEqual([]);
    });

    it('does not count what was left out twice: every part is counted once', () => {
        const { dropped, input } = guarded(motionCase('strobe: 32 show and hide steps 50 ms apart on slide entry'));

        expect(dropped).toBe(input.onEnter.length);
    });
});

describe('the contract the vectors were written against', () => {
    it('is the Lottie standard: 6 swings in a second, a swing of a fifth of the opacity', () => {
        expect(SCENE_LIMITS).toMatchObject({
            flashWindowMs: 1000,
            flashMaxTransitions: 6,
            flashMinSwing: 0.2,
            shakeMaxSwings: 6,
            shakeMinSwingDeg: 10,
            shakeMinSwingScale: 0.25,
            stepMaxToggles: 6,
            motionMaxCycles: 16,
            minCycleMs: 400,
        });
    });

    it('has a code for the three ways a layer can be too busy, and nothing else', () => {
        const codes = new Set<MotionCode>(
            MOTION_CASES.filter((c) => c.expect !== 'ok').map((c) => c.expect as MotionCode),
        );

        expect([...codes].sort()).toEqual(['flash_rate', 'shake_rate', 'steps_dense']);
    });
});
