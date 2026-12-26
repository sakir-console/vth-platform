/**
 * The runtime's part of motion safety (D-244/D-248; docs/interactive-slides.md "Flicker and shake"):
 *
 * - the slide it plays is the scene's without what the check names (a second wall behind the guard, for a scene
 *   handed to it directly);
 * - steps due at the same instant run in one go;
 * - reduced motion cuts every wait to 2.5 s, and what that squeeze piles up is played as the layer's last step alone,
 *   so a list the server accepted is never replayed faster than it was written.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { watch } from 'vue';

import { crowdedLayers, isCrowded, slideMotionProblems } from '../sceneMotion';
import type { Scene, SceneAnimation, SceneStep } from '../types';
import {
    REDUCED_MOTION_STEP_MAX_MS,
    type SceneEnvironment,
    type SceneRuntime,
    useSceneRuntime,
} from '../useSceneRuntime';
import { hotspot, layer, slideOf } from './sceneFixtures';
import { motionCase, motionScene } from './sceneMotionCases';

function setup(scene: Scene, options: { reduced?: boolean } = {}) {
    const reduced = options.reduced ?? false;
    let onHide: () => void = () => undefined;
    let onShow: () => void = () => undefined;
    const environment: SceneEnvironment = {
        saveData: () => false,
        reducedMotion: () => reduced,
        onReducedMotionChange: () => () => undefined,
        pageHidden: () => false,
        onHidden: (listener) => {
            onHide = listener;

            return () => undefined;
        },
        onVisible: (listener) => {
            onShow = listener;

            return () => undefined;
        },
    };
    /** Every timer the runtime asks for: how long, and what it does. */
    const timers: { ms: number; callback: () => void }[] = [];
    const runtime = useSceneRuntime({
        scene: () => scene,
        environment,
        timers: {
            setTimeout: (callback, ms) => {
                timers.push({ ms, callback });

                return setTimeout(callback, ms);
            },
            clearTimeout: (handle) => clearTimeout(handle as ReturnType<typeof setTimeout>),
            now: () => Date.now(),
        },
    });

    return { runtime, timers, hide: () => onHide(), show: () => onShow() };
}

/**
 * What a child sees change: once per instant and layer, the net change of whether the layer is shown (several steps
 * at one instant are one picture). Starts when it is created; times are milliseconds from then.
 */
function watching(runtime: SceneRuntime) {
    const start = Date.now();
    const state = new Map<string, boolean>(); // layer -> shown, as of the last instant that was settled
    let pending: { at: number; shown: Map<string, boolean> } | null = null;
    const changes: { t: number; layer: string; shown: boolean }[] = [];
    let before = new Set(runtime.visible.value);

    const settle = () => {
        if (pending === null) {
            return;
        }

        pending.shown.forEach((shown, key) => {
            if ((state.get(key) ?? false) !== shown) {
                changes.push({ t: pending!.at, layer: key, shown });
                state.set(key, shown);
            }
        });
        pending = null;
    };

    before.forEach((key) => state.set(key, true));

    watch(
        runtime.visible,
        (now) => {
            const t = Date.now() - start;

            if (pending !== null && pending.at !== t) {
                settle();
            }

            pending ??= { at: t, shown: new Map() };

            for (const key of new Set([...before, ...now])) {
                pending.shown.set(key, now.has(key));
            }

            before = new Set(now);
        },
        { flush: 'sync' },
    );

    return {
        changes: () => {
            settle();

            return changes;
        },
        times: (key: string) => {
            settle();

            return changes.filter((change) => change.layer === key).map((change) => change.t);
        },
    };
}

const step = (at: number, op: 'show' | 'hide', key = 'l1'): SceneStep => ({ at, op, layer: key });
const on = (key: string, effect: SceneAnimation['effect']): SceneAnimation => ({ layer: key, effect });

/** A scene of one slide with three hidden layers and one button (`go`) that runs `steps`, or `onEnter` on entry. */
function sceneWith(
    steps: SceneStep[],
    onEnter: SceneStep[] = [],
    extra: Partial<Parameters<typeof slideOf>[1]> = {},
): Scene {
    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: 's1',
        slides: [
            slideOf('s1', {
                layers: [layer('l1', { hidden: true }), layer('l2', { hidden: true }), layer('l3', { hidden: true })],
                hotspots: [hotspot('go', 'Go', { steps })],
                onEnter,
                ...extra,
            }),
        ],
    };
}

describe('the slide the runtime plays', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('is the scene’s own slide, the very object, when it passes the motion check', () => {
        const scene = sceneWith([step(0, 'show')], [step(0, 'show', 'l2')]);
        const { runtime } = setup(scene);

        expect(runtime.slide.value).toBe(scene.slides[0]);
    });

    it('leaves a strobing animation out and keeps the owner’s Pulse beside it', () => {
        const scene = motionScene(motionCase('strobe: 4 chained single-cycle dips 100 ms apart'));
        const { runtime } = setup(scene);

        expect(runtime.slide.value.animations).toHaveLength(3);
        expect(slideMotionProblems(runtime.slide.value)).toEqual([]);
        expect(scene.slides[0]!.animations).toHaveLength(4);

        const pulse = motionScene(motionCase('owner: Pulse, 1000 ms, endless'));

        expect(setup(pulse).runtime.slide.value).toBe(pulse.slides[0]);
    });

    it('does not play on-enter steps that make a layer strobe: nothing is shown or hidden, no timer is set', () => {
        const scene = motionScene(motionCase('strobe: 32 show and hide steps 50 ms apart on slide entry'));
        const { runtime, timers } = setup(scene);

        expect(runtime.slide.value.onEnter).toEqual([]);
        expect(timers).toEqual([]);
        // Both layers of the case are on the slide from the start: the strobe never switched the first one off.
        expect([...runtime.visible.value].sort()).toEqual(['l1', 'l2']);
    });

    it('does not play the steps of a tap that would strobe a layer, but the tap still jumps', () => {
        const scene = motionScene(motionCase('strobe: 32 show and hide steps 50 ms apart on a tap'), { end: true });
        const onContinue = vi.fn();
        const { runtime, timers } = setup(scene);
        const again = useSceneRuntime({ scene: () => scene, onContinue });

        expect(runtime.slide.value.hotspots[0]!.steps).toEqual([]);
        expect(runtime.activate('h1')).toBe('ran');
        expect(timers).toEqual([]);
        expect(again.activate('h1')).toBe('ran');
        expect(onContinue).toHaveBeenCalledOnce();
    });

    it('has no button left for a tap whose only steps strobe, as the guard has none', () => {
        const scene = motionScene(motionCase('strobe: 32 show and hide steps 50 ms apart on a tap'), null);
        const { runtime } = setup(scene);

        expect(runtime.slide.value.hotspots).toEqual([]);
        expect(runtime.activate('h1')).toBe('none');
    });

    it('judges each slide on its own and plays the others as they are', () => {
        const hostile = motionScene(motionCase('strobe: 4 chained single-cycle dips 100 ms apart')).slides[0]!;
        const fine = slideOf('s2', {
            layers: [layer('l1')],
            animations: [on('l1', motionCase('owner: Pulse, 1000 ms, endless').animations[0]!.effect)],
        });
        const scene: Scene = { v: 1, size: { w: 1280, h: 720 }, start: 's1', slides: [hostile, fine] };
        const { runtime } = setup({
            ...scene,
            slides: [{ ...hostile, hotspots: [hotspot('next', 'Next', { jump: { to: 's2' } })] }, fine],
        });

        expect(runtime.slide.value.animations).toHaveLength(3);
        runtime.activate('next');
        expect(runtime.slide.value).toBe(fine);
    });
});

describe('steps due at the same instant', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('share one timer, and one timer applies them all, in the order of the list', () => {
        const { runtime, timers } = setup(
            sceneWith([
                step(500, 'show', 'l1'),
                step(900, 'show', 'l3'),
                step(500, 'show', 'l2'),
                step(500, 'hide', 'l1'),
            ]),
        );

        runtime.activate('go');

        expect(timers.map((t) => t.ms)).toEqual([500, 900]);

        // Running the one timer of 500 ms by hand: both of its layers change in that single call.
        timers[0]!.callback();

        expect([...runtime.visible.value]).toEqual(['l2']);
    });

    it('keep the order of the list when it is the only thing that tells them apart', () => {
        const { runtime } = setup(sceneWith([step(300, 'hide'), step(300, 'show')], [step(0, 'show')]));

        runtime.activate('go');
        vi.advanceTimersByTime(300);

        expect([...runtime.visible.value]).toEqual(['l1']);
    });

    it('show a layer that is shown and hidden at one instant never, and announce nothing for it', () => {
        const scene = sceneWith([step(300, 'show', 'l1'), step(300, 'hide', 'l1')], [], {
            layers: [layer('l1', { hidden: true, label: 'Well done' })],
        });
        const { runtime } = setup(scene);

        runtime.activate('go');
        vi.advanceTimersByTime(300);

        expect([...runtime.visible.value]).toEqual([]);
        expect(runtime.announcement.value).toBeNull();
    });

    it('announce a layer once when it is shown among steps due at that instant', () => {
        const scene = sceneWith([step(300, 'hide', 'l1'), step(300, 'show', 'l1')], [], {
            layers: [layer('l1', { hidden: true, label: 'Well done' })],
        });
        const { runtime } = setup(scene);

        runtime.activate('go');
        vi.advanceTimersByTime(300);

        expect([...runtime.visible.value]).toEqual(['l1']);
        expect(runtime.announcement.value).toMatchObject({ text: 'Well done' });
    });

    it('treat the steps of a tap that are due at once the same way', () => {
        const scene = sceneWith([step(0, 'show', 'l1'), step(0, 'hide', 'l1')], [], {
            layers: [layer('l1', { hidden: true, label: 'Well done' })],
        });
        const { runtime } = setup(scene);

        runtime.activate('go');

        expect([...runtime.visible.value]).toEqual([]);
        expect(runtime.announcement.value).toBeNull();
    });

    it('count as one running list for the tap that started them', () => {
        const { runtime } = setup(
            sceneWith([step(300, 'show', 'l1'), step(300, 'show', 'l2'), step(800, 'hide', 'l1')]),
        );

        expect(runtime.activate('go')).toBe('ran');
        vi.advanceTimersByTime(300);
        expect(runtime.activate('go')).toBe('ignored');
        vi.advanceTimersByTime(500);
        expect(runtime.activate('go')).toBe('ran');
    });

    it('wait for the page to come back, with the time they had left', () => {
        const { runtime, hide, show } = setup(sceneWith([step(800, 'show', 'l1'), step(800, 'show', 'l2')]));

        runtime.activate('go');
        vi.advanceTimersByTime(300);
        hide();
        vi.advanceTimersByTime(60_000);
        expect([...runtime.visible.value]).toEqual([]);
        show();
        vi.advanceTimersByTime(499);
        expect([...runtime.visible.value]).toEqual([]);
        vi.advanceTimersByTime(1);
        expect([...runtime.visible.value].sort()).toEqual(['l1', 'l2']);
    });
});

describe('reduced motion and a list the server accepted', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    /** Taps `go` and lets the whole list run; answers what the child saw. */
    function seen(steps: SceneStep[], reduced: boolean, onEnter = false) {
        const { runtime } = setup(sceneWith(onEnter ? [] : steps, onEnter ? steps : []), { reduced });
        const view = watching(runtime);

        if (!onEnter) {
            runtime.activate('go');
        }

        vi.advanceTimersByTime(120_000);

        return { view, runtime };
    }

    /** Six toggles in the last second before the cut, and a seventh later: a list the server accepts. */
    const PILE = [
        step(1501, 'show'),
        step(1601, 'hide'),
        step(1701, 'show'),
        step(1801, 'hide'),
        step(1901, 'show'),
        step(2001, 'hide'),
        step(3000, 'show'),
    ];

    it('has a list that the check accepts, and that squeezed to 2.5 s would not be', () => {
        expect(crowdedLayers(PILE)).toEqual([]);
        expect(crowdedLayers(PILE.map((s) => ({ ...s, at: Math.min(s.at, REDUCED_MOTION_STEP_MAX_MS) })))).toEqual([
            'l1',
        ]);
    });

    it('plays that list as written when motion is not reduced, 7 changes, each as far from the others as written', () => {
        const { view } = seen(PILE, false);

        expect(view.times('l1')).toEqual([1501, 1601, 1701, 1801, 1901, 2001, 3000]);
        expect(isCrowded(view.times('l1'), 6)).toBe(false);
    });

    it('plays that list as its last step alone, at the cut, when motion is reduced: it ends where it ends', () => {
        const { view, runtime } = seen(PILE, true);

        expect(view.times('l1')).toEqual([REDUCED_MOTION_STEP_MAX_MS]);
        expect([...runtime.visible.value]).toEqual(['l1']);
    });

    it('does the same for the steps that run on entry', () => {
        const { view } = seen(PILE, true, true);

        expect(view.times('l1')).toEqual([REDUCED_MOTION_STEP_MAX_MS]);
    });

    it('squeezes only the layer that the squeeze crowds, and leaves the others as written', () => {
        const { view } = seen(
            [...PILE, step(1000, 'show', 'l2'), step(2000, 'hide', 'l2'), step(9000, 'show', 'l3')],
            true,
        );

        expect(view.times('l1')).toEqual([REDUCED_MOTION_STEP_MAX_MS]);
        expect(view.times('l2')).toEqual([1000, 2000]);
        expect(view.times('l3')).toEqual([REDUCED_MOTION_STEP_MAX_MS]);
    });

    it('keeps the last state when steps beyond the cut are in the other order in the list', () => {
        // The list says: hide at 4 s, show at 3 s. In time order the layer ends hidden; squeezed it must too.
        for (const reduced of [false, true]) {
            const { runtime } = seen([step(4000, 'hide'), step(3000, 'show')], reduced);

            expect([...runtime.visible.value], `reduced: ${reduced}`).toEqual([]);
        }
    });

    it('keeps the banner of the owner’s deck as it was: shown at once, gone after 1.5 s, in both modes', () => {
        for (const reduced of [false, true]) {
            const { view } = seen([step(0, 'show'), step(1500, 'hide')], reduced);

            expect(view.times('l1'), `reduced: ${reduced}`).toEqual([0, 1500]);
        }
    });

    it('never makes a wait longer than 2.5 s, and still plays a plain long wait at the cut', () => {
        const { view } = seen([step(0, 'show'), step(40_000, 'hide')], true);

        expect(view.times('l1')).toEqual([0, REDUCED_MOTION_STEP_MAX_MS]);
    });

    it('is never faster than the list the server accepted, whatever it is (400 random lists, both modes)', () => {
        let seed = 99;
        const random = () => {
            seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;

            return seed / 4294967296;
        };
        const pick = <T>(list: readonly T[]): T => list[Math.floor(random() * list.length)]!;
        let tried = 0;
        let squeezed = 0;

        for (let round = 0; round < 400; round++) {
            const steps = Array.from({ length: 1 + Math.floor(random() * 16) }, () =>
                step(
                    pick([0, 0, 120, 300, 520, 800, 1100, 1400, 1700, 2000, 2400, 2600, 3000, 3300, 5000, 12_000]),
                    pick(['show', 'hide'] as const),
                    pick(['l1', 'l2', 'l3']),
                ),
            );

            if (crowdedLayers(steps).length > 0) {
                continue;
            }

            tried += 1;

            // What the list leaves behind when it has run, in the order the player runs it.
            const final = new Map<string, boolean>();
            steps
                .map((s, index) => ({ s, index }))
                .sort((a, b) => a.s.at - b.s.at || a.index - b.index)
                .forEach(({ s }) => final.set(s.layer, s.op === 'show'));

            for (const reduced of [false, true]) {
                const { view, runtime } = seen(steps, reduced);

                for (const key of ['l1', 'l2', 'l3']) {
                    expect(isCrowded(view.times(key), 6), `${JSON.stringify(steps)} reduced=${reduced} ${key}`).toBe(
                        false,
                    );
                    expect(runtime.visible.value.has(key), `${JSON.stringify(steps)} reduced=${reduced} ${key}`).toBe(
                        final.get(key) ?? false,
                    );
                }

                if (reduced && steps.some((s) => s.at > REDUCED_MOTION_STEP_MAX_MS)) {
                    squeezed += 1;
                }
            }
        }

        expect(tried).toBeGreaterThan(100);
        expect(squeezed).toBeGreaterThan(50);
    });
});
