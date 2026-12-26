import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { Scene, SceneSlide } from '../types';
import {
    REDUCED_MOTION_STEP_MAX_MS,
    SCENE_SETTLE_MS,
    type SceneEnvironment,
    type SceneRuntime,
    useSceneRuntime,
} from '../useSceneRuntime';
import { arrowScene, hotspot, layer, robotScene, slideOf } from './sceneFixtures';

function setup(scene: Scene = robotScene(), options: { reduced?: boolean; hidden?: boolean } = {}) {
    let reduced = options.reduced ?? false;
    let onReduce: (reduce: boolean) => void = () => undefined;
    let onHide: () => void = () => undefined;
    let onShow: () => void = () => undefined;
    const environment: SceneEnvironment = {
        saveData: () => false,
        reducedMotion: () => reduced,
        onReducedMotionChange: (listener) => {
            onReduce = listener;

            return () => undefined;
        },
        pageHidden: () => options.hidden ?? false,
        onHidden: (listener) => {
            onHide = listener;

            return () => undefined;
        },
        onVisible: (listener) => {
            onShow = listener;

            return () => undefined;
        },
    };
    const onContinue = vi.fn();
    const runtime = useSceneRuntime({
        scene: () => scene,
        environment,
        onContinue,
        timers: {
            setTimeout: (callback, ms) => setTimeout(callback, ms),
            clearTimeout: (handle) => clearTimeout(handle as ReturnType<typeof setTimeout>),
            now: () => Date.now(),
        },
    });

    return {
        runtime,
        onContinue,
        reduce(value: boolean) {
            reduced = value;
            onReduce(value);
        },
        hide: () => onHide(),
        show: () => onShow(),
    };
}

const advance = (ms: number) => vi.advanceTimersByTime(ms);
const visibleKeys = (runtime: SceneRuntime) => [...runtime.visible.value].sort();
const where = (runtime: SceneRuntime) => runtime.slide.value.key;

/** Waits until a slide has settled (a tap on a button that jumps is held back for a moment after a slide change). */
const settle = () => advance(SCENE_SETTLE_MS);

/** Walks to a slide by its jumps, as a child would: taps with a pause between them, longer than the settle time. */
function walkTo(runtime: SceneRuntime, ...taps: string[]): void {
    taps.forEach((tap, index) => {
        if (index > 0) {
            settle();
        }

        runtime.activate(tap);
    });
}

describe('useSceneRuntime', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('starts on the start slide with its hidden layers off and the others on', () => {
        const scene = robotScene();
        scene.start = 's3';
        const { runtime } = setup(scene);

        expect(where(runtime)).toBe('s3');
        expect(runtime.index.value).toBe(2);
        expect(runtime.total.value).toBe(5);
        expect(visibleKeys(runtime)).toEqual([]);

        const first = setup();
        expect(first.runtime.index.value).toBe(0);
        expect(visibleKeys(first.runtime)).toEqual(['l11', 'l13', 'l9']);
    });

    describe('jumps', () => {
        it('goes to a named slide and remembers where it came from', () => {
            const { runtime } = setup();

            expect(runtime.activate('h1')).toBe('ran');

            expect(where(runtime)).toBe('s2');
            expect(runtime.history.value).toEqual([0]);
        });

        it('goes to the next and previous slide, and stays at the ends', () => {
            const { runtime } = setup();
            walkTo(runtime, 'h1', 'h2', 'h18');
            expect(where(runtime)).toBe('s4');

            settle();
            runtime.activate('h30');
            expect(where(runtime)).toBe('s5');

            runtime.jump({ rel: 'next' });
            expect(where(runtime)).toBe('s5');

            runtime.jump({ rel: 'previous' });
            expect(where(runtime)).toBe('s4');

            const first = setup();
            first.runtime.jump({ rel: 'previous' });
            expect(where(first.runtime)).toBe('s1');
            expect(first.runtime.history.value).toEqual([]);
        });

        it('goes to the first and last slide', () => {
            const { runtime } = setup();

            runtime.jump({ rel: 'last' });
            expect(where(runtime)).toBe('s5');

            settle();
            runtime.activate('h51');
            expect(where(runtime)).toBe('s1');
        });

        it('goes back to the slide viewed before, and two backs swap the last two slides', () => {
            const { runtime } = setup();
            walkTo(runtime, 'h1', 'h2');
            expect(where(runtime)).toBe('s3');

            runtime.jump({ rel: 'back' });
            expect(where(runtime)).toBe('s2');
            runtime.jump({ rel: 'back' });
            expect(where(runtime)).toBe('s3');
            runtime.jump({ rel: 'back' });
            expect(where(runtime)).toBe('s2');
        });

        it('does nothing for back when no slide was viewed before', () => {
            const { runtime } = setup();
            const visits = runtime.visits.value;

            runtime.jump({ rel: 'back' });

            expect(where(runtime)).toBe('s1');
            expect(runtime.visits.value).toBe(visits);
        });

        it('ignores a jump to a slide that is not in the scene', () => {
            const { runtime } = setup();

            runtime.jump({ to: 'nowhere' });

            expect(where(runtime)).toBe('s1');
        });

        it('shows the same slide afresh when a jump lands on it', () => {
            const { runtime } = setup();
            walkTo(runtime, 'h1', 'h2');
            runtime.activate('h20');
            expect(visibleKeys(runtime)).toEqual(['l15']);
            const visits = runtime.visits.value;

            runtime.jump({ to: 's3' });

            expect(runtime.visits.value).toBe(visits + 1);
            expect(visibleKeys(runtime)).toEqual([]);
            expect(runtime.history.value).toEqual([0, 1]);
        });

        it('leaves the scene with end, once per tap, and stays where it is', () => {
            const { runtime, onContinue } = setup();
            runtime.jump({ rel: 'last' });

            settle();
            runtime.activate('h52');

            expect(onContinue).toHaveBeenCalledTimes(1);
            expect(where(runtime)).toBe('s5');

            runtime.activate('h52');
            expect(onContinue).toHaveBeenCalledTimes(2);
        });

        it('lists the slides one tap away, without the current one', () => {
            const { runtime } = setup();
            expect(runtime.reachable.value).toEqual([1]);

            runtime.jump({ rel: 'last' });
            // back has nowhere to go yet; first leads to slide 0; end leads nowhere
            expect(runtime.history.value).toEqual([0]);
            expect(runtime.reachable.value.sort()).toEqual([0]);
        });

        it('keeps no more than 200 slides of history', () => {
            const { runtime } = setup();

            for (let i = 0; i < 250; i++) {
                runtime.jump({ to: i % 2 === 0 ? 's2' : 's1' });
            }

            expect(runtime.history.value).toHaveLength(200);
        });
    });

    describe('settling after a slide change', () => {
        /** `a` leads to `b`; `b` has a button that shows a note and jumps on, a plain jump and an answer. */
        function corridor(): Scene {
            return {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                slides: [
                    slideOf('a', { hotspots: [hotspot('go', 'Go', { jump: { to: 'b' } })] }),
                    slideOf('b', {
                        layers: [layer('note', { hidden: true, label: 'Well done' })],
                        hotspots: [
                            hotspot('both', 'Both', {
                                jump: { to: 'c' },
                                steps: [{ at: 0, op: 'show', layer: 'note' }],
                            }),
                            hotspot('plain', 'Plain', { jump: { rel: 'next' } }),
                            hotspot('answer', 'Answer', { steps: [{ at: 0, op: 'show', layer: 'note' }] }),
                        ],
                    }),
                    slideOf('c', { hotspots: [hotspot('end', 'End', { jump: { rel: 'next' } })] }),
                    slideOf('d'),
                ],
            };
        }

        it('ignores a tap on a button that jumps for SCENE_SETTLE_MS after the slide changed, then lets it through', () => {
            const { runtime } = setup(corridor());
            expect(runtime.activate('go')).toBe('ran');
            expect(where(runtime)).toBe('b');

            advance(150);
            expect(runtime.activate('plain')).toBe('ignored');
            expect(where(runtime)).toBe('b');
            expect(runtime.history.value).toEqual([0]);

            advance(SCENE_SETTLE_MS - 150 - 1);
            expect(runtime.activate('plain')).toBe('ignored');
            expect(where(runtime)).toBe('b');

            advance(1);
            expect(runtime.activate('plain')).toBe('ran');
            expect(where(runtime)).toBe('c');
        });

        it('is about 350 ms', () => {
            expect(SCENE_SETTLE_MS).toBe(350);
        });

        it('does not hold back the first tap of a scene that has just begun', () => {
            const { runtime } = setup(corridor());

            expect(runtime.activate('go')).toBe('ran');
            expect(where(runtime)).toBe('b');
        });

        it('starts again with every slide change, a deliberate tap after the settle always works', () => {
            const { runtime } = setup(corridor());
            runtime.activate('go');
            advance(SCENE_SETTLE_MS);
            runtime.activate('plain');
            expect(where(runtime)).toBe('c');

            advance(SCENE_SETTLE_MS - 1);
            expect(runtime.activate('end')).toBe('ignored');
            advance(1);
            expect(runtime.activate('end')).toBe('ran');
            expect(where(runtime)).toBe('d');
        });

        it('never holds back the keyboard or an assistive technology', () => {
            const { runtime } = setup(corridor());
            runtime.activate('go');

            expect(runtime.activate('plain', 'keyboard')).toBe('ran');
            expect(where(runtime)).toBe('c');
            expect(runtime.activate('end', 'keyboard')).toBe('ran');
            expect(where(runtime)).toBe('d');
        });

        it('answers at once with a button that does not jump: feedback is instant', () => {
            const { runtime } = setup(corridor());
            runtime.activate('go');

            expect(runtime.activate('answer')).toBe('ran');
            expect(visibleKeys(runtime)).toEqual(['note']);
            expect(runtime.announcement.value?.text).toBe('Well done');
        });

        it('runs none of a button’s steps when its jump is held back: the jump and its feedback go together', () => {
            const { runtime } = setup(corridor());
            runtime.activate('go');

            expect(runtime.activate('both')).toBe('ignored');
            expect(visibleKeys(runtime)).toEqual([]);
            expect(runtime.announcement.value).toBeNull();

            // and the ignored tap left nothing running: after the settle the button works, once
            advance(SCENE_SETTLE_MS);
            expect(runtime.activate('both')).toBe('ran');
            expect(where(runtime)).toBe('c');
        });

        it('leaves a jump of the program alone: only a tap is held back', () => {
            const { runtime } = setup(corridor());

            runtime.jump({ rel: 'next' });
            runtime.jump({ rel: 'next' });
            runtime.jump({ rel: 'next' });

            expect(where(runtime)).toBe('d');
        });

        it('does not start from a scene that was just built, but does after restart() (a game played again)', () => {
            const { runtime } = setup(corridor());
            runtime.activate('go');
            advance(SCENE_SETTLE_MS);

            runtime.restart();
            expect(where(runtime)).toBe('a');
            expect(runtime.activate('go')).toBe('ignored');
            expect(where(runtime)).toBe('a');

            advance(SCENE_SETTLE_MS);
            expect(runtime.activate('go')).toBe('ran');
        });

        it('does not count a jump that leaves the scene as a change of slide', () => {
            const { runtime, onContinue } = setup(robotScene());
            runtime.jump({ rel: 'last' });
            advance(SCENE_SETTLE_MS);

            runtime.activate('h52');
            runtime.activate('h52');

            expect(onContinue).toHaveBeenCalledTimes(2);
            expect(where(runtime)).toBe('s5');
        });

        it('does not hold a tap forever when the clock was set back', () => {
            const { runtime } = setup(corridor());
            runtime.activate('go');
            vi.setSystemTime(Date.now() - 60 * 60 * 1000);

            expect(runtime.activate('plain')).toBe('ran');
            expect(where(runtime)).toBe('c');
        });

        it('does not turn a slide that is shown again into a free tap: it settles like any change', () => {
            const { runtime } = setup(corridor());
            runtime.activate('go');
            advance(SCENE_SETTLE_MS);
            runtime.jump({ to: 'b' });

            expect(runtime.activate('plain')).toBe('ignored');
            advance(SCENE_SETTLE_MS);
            expect(runtime.activate('plain')).toBe('ran');
        });

        describe('when the slide’s picture arrives (markShown, P3-1)', () => {
            it('starts the settle time again from that moment, however long after the jump the picture came', () => {
                const { runtime } = setup(corridor());
                runtime.activate('go');
                advance(5000);
                expect(runtime.activate('plain')).toBe('ran');
                expect(where(runtime)).toBe('c');
                advance(5000);

                runtime.markShown();

                expect(runtime.activate('end')).toBe('ignored');
                advance(SCENE_SETTLE_MS - 1);
                expect(runtime.activate('end')).toBe('ignored');
                expect(where(runtime)).toBe('c');
                advance(1);
                expect(runtime.activate('end')).toBe('ran');
                expect(where(runtime)).toBe('d');
            });

            it('holds the first slide of a scene that no jump has changed too', () => {
                const { runtime } = setup(corridor());
                advance(2000);

                runtime.markShown();

                expect(runtime.activate('go')).toBe('ignored');
                advance(SCENE_SETTLE_MS);
                expect(runtime.activate('go')).toBe('ran');
            });

            it('holds a pointer tap on a button that jumps only: the keyboard and a button with no jump are not held', () => {
                const { runtime } = setup(corridor());
                runtime.activate('go');
                advance(2000);

                runtime.markShown();

                expect(runtime.activate('answer')).toBe('ran');
                expect(visibleKeys(runtime)).toEqual(['note']);
                expect(runtime.activate('plain', 'keyboard')).toBe('ran');
                expect(where(runtime)).toBe('c');
            });

            it('does not change the slide, the layers or the history', () => {
                const { runtime } = setup(corridor());
                runtime.activate('go');
                const visits = runtime.visits.value;
                const history = [...runtime.history.value];

                runtime.markShown();

                expect(where(runtime)).toBe('b');
                expect(runtime.visits.value).toBe(visits);
                expect(runtime.history.value).toEqual(history);
            });
        });
    });

    describe('steps', () => {
        function onQuestion() {
            const setupResult = setup();
            walkTo(setupResult.runtime, 'h1', 'h2');

            return setupResult;
        }

        it('shows a layer at once and hides it after 1.5 s, announcing its label', () => {
            const { runtime } = onQuestion();

            runtime.activate('h20');

            expect(visibleKeys(runtime)).toEqual(['l15']);
            expect(runtime.announcement.value?.text).toBe('আবার চেস্টা করো');

            advance(1499);
            expect(visibleKeys(runtime)).toEqual(['l15']);
            advance(1);
            expect(visibleKeys(runtime)).toEqual([]);
        });

        it('announces a repeated label again, with a new id', () => {
            const { runtime } = onQuestion();
            runtime.activate('h20');
            const first = runtime.announcement.value;
            advance(1500);

            runtime.activate('h20');

            expect(runtime.announcement.value?.text).toBe(first?.text);
            expect(runtime.announcement.value?.id).not.toBe(first?.id);
        });

        it('ignores a tap on a hotspot while its steps are running, and accepts it again afterwards', () => {
            const { runtime } = onQuestion();

            expect(runtime.activate('h20')).toBe('ran');
            advance(1000);
            expect(runtime.activate('h20')).toBe('ignored');
            advance(499);
            expect(runtime.activate('h20')).toBe('ignored');
            advance(1);
            expect(visibleKeys(runtime)).toEqual([]);

            expect(runtime.activate('h20')).toBe('ran');
            expect(visibleKeys(runtime)).toEqual(['l15']);
        });

        it('lets another hotspot run its own steps while the first one is running', () => {
            const { runtime } = onQuestion();

            runtime.activate('h20');
            advance(500);
            expect(runtime.activate('h21')).toBe('ran');

            expect(visibleKeys(runtime)).toEqual(['l15', 'l16']);
            advance(1000);
            expect(visibleKeys(runtime)).toEqual(['l16']);
            advance(500);
            expect(visibleKeys(runtime)).toEqual([]);
        });

        it('runs steps in the order of their times, and the ones at 0 ms inside the tap', () => {
            const scene = robotScene();
            scene.slides[2]!.hotspots[0]!.steps = [
                { at: 400, op: 'hide', layer: 'l15' },
                { at: 0, op: 'show', layer: 'l15' },
                { at: 200, op: 'show', layer: 'l16' },
            ];
            const { runtime } = setup(scene);
            walkTo(runtime, 'h1', 'h2');

            runtime.activate('h20');
            expect(visibleKeys(runtime)).toEqual(['l15']);
            advance(200);
            expect(visibleKeys(runtime)).toEqual(['l15', 'l16']);
            advance(200);
            expect(visibleKeys(runtime)).toEqual(['l16']);
        });

        it('drops steps that are still waiting when the slide changes, and forgets that they were running', () => {
            const { runtime } = onQuestion();
            runtime.activate('h20');

            settle();
            runtime.activate('h18');
            expect(where(runtime)).toBe('s4');
            advance(5000);
            expect(visibleKeys(runtime)).toEqual(['l40']);

            runtime.jump({ rel: 'back' });
            expect(where(runtime)).toBe('s3');
            expect(visibleKeys(runtime)).toEqual([]);
            expect(runtime.activate('h20')).toBe('ran');
        });

        it('does not announce a layer that is already visible, or a hide', () => {
            const scene = robotScene();
            scene.slides[2]!.layers[0]!.hidden = false;
            const { runtime } = setup(scene);
            walkTo(runtime, 'h1', 'h2');
            expect(runtime.announcement.value).toBeNull();

            runtime.activate('h20');
            expect(runtime.announcement.value).toBeNull();
            advance(1500);
            expect(runtime.announcement.value).toBeNull();
        });

        it('answers none for a hotspot that is not on this slide', () => {
            const { runtime } = setup();

            expect(runtime.activate('h20')).toBe('none');
            expect(runtime.activate('nope')).toBe('none');
        });

        it('runs a hotspot’s steps and then its jump', () => {
            const scene = robotScene();
            scene.slides[0]!.hotspots[0]!.steps = [{ at: 0, op: 'hide', layer: 'l9' }];
            const { runtime } = setup(scene);

            runtime.activate('h1');

            expect(where(runtime)).toBe('s2');
        });
    });

    describe('a hotspot on a layer', () => {
        it('cannot be used while its layer is hidden, and can once the layer is shown', () => {
            const { runtime } = setup(arrowScene());
            const arrow = runtime.slide.value.hotspots.find((candidate) => candidate.key === 'next')!;

            expect(runtime.isActive(arrow)).toBe(false);
            expect(runtime.activate('next')).toBe('none');
            expect(where(runtime)).toBe('q');
            expect(runtime.history.value).toEqual([]);

            runtime.activate('answer');
            expect(visibleKeys(runtime)).toEqual(['arrow']);
            expect(runtime.isActive(arrow)).toBe(true);
            expect(runtime.activate('next')).toBe('ran');
            expect(where(runtime)).toBe('done');
        });

        it('is inert again when a step hides its layer', () => {
            const { runtime } = setup(arrowScene());
            runtime.activate('answer');
            runtime.activate('hide');

            expect(visibleKeys(runtime)).toEqual([]);
            expect(runtime.activate('next')).toBe('none');
            expect(where(runtime)).toBe('q');
        });

        it('is active at once when its layer is shown from the start', () => {
            const scene = arrowScene();
            scene.slides[0]!.layers[0]!.hidden = false;
            const { runtime } = setup(scene);

            expect(runtime.activate('next')).toBe('ran');
            expect(where(runtime)).toBe('done');
        });

        it('becomes active when the slide itself shows its layer after a wait', () => {
            const scene = arrowScene();
            scene.slides[0]!.onEnter = [{ at: 2000, op: 'show', layer: 'arrow' }];
            const { runtime } = setup(scene);

            expect(runtime.activate('next')).toBe('none');
            advance(2000);
            expect(runtime.activate('next')).toBe('ran');
        });

        it('is not worth loading ahead any less: the slide it leads to is still one tap away', () => {
            const { runtime } = setup(arrowScene());

            expect(runtime.reachable.value).toEqual([1]);
        });

        it('says what a revealed layer says, and nothing for a layer without a label', () => {
            const { runtime } = setup(arrowScene());

            runtime.activate('answer');
            expect(runtime.announcement.value).toMatchObject({ text: 'Well done' });

            const silent = arrowScene();
            silent.slides[0]!.layers[0]!.label = null;
            const second = setup(silent);
            second.runtime.activate('answer');

            expect(visibleKeys(second.runtime)).toEqual(['arrow']);
            expect(second.runtime.announcement.value).toBeNull();
        });
    });

    describe('onEnter', () => {
        function withOnEnter(): Scene {
            const scene = robotScene();
            scene.slides[1] = slideOf('s2', {
                layers: [
                    layer('a', { hidden: true, label: 'First note' }),
                    layer('b', { hidden: true, label: 'Second note' }),
                    layer('c', {}),
                ],
                onEnter: [
                    { at: 0, op: 'show', layer: 'a' },
                    { at: 300, op: 'show', layer: 'b' },
                    { at: 600, op: 'hide', layer: 'c' },
                ],
                hotspots: [hotspot('h2', 'Again', { jump: { to: 's2' } })],
            });

            return scene;
        }

        it('runs when the slide appears, at 0 ms at once and the others later', () => {
            const { runtime } = setup(withOnEnter());

            runtime.activate('h1');

            expect(visibleKeys(runtime)).toEqual(['a', 'c']);
            expect(runtime.announcement.value?.text).toBe('First note');
            advance(300);
            expect(visibleKeys(runtime)).toEqual(['a', 'b', 'c']);
            advance(300);
            expect(visibleKeys(runtime)).toEqual(['a', 'b']);
        });

        it('runs again when the slide is shown again, from a clean state', () => {
            const { runtime } = setup(withOnEnter());
            runtime.activate('h1');
            advance(1000);

            runtime.activate('h2');

            expect(visibleKeys(runtime)).toEqual(['a', 'c']);
            advance(299);
            expect(visibleKeys(runtime)).toEqual(['a', 'c']);
        });

        it('runs on the start slide when the runtime is created', () => {
            const scene = withOnEnter();
            scene.start = 's2';
            const { runtime } = setup(scene);

            expect(visibleKeys(runtime)).toEqual(['a', 'c']);
        });
    });

    describe('pause and resume', () => {
        it('freezes waiting steps while the page is hidden and lets them go on when it is back', () => {
            const { runtime, hide, show } = setup();
            walkTo(runtime, 'h1', 'h2');
            runtime.activate('h20');
            advance(1000);

            hide();
            advance(60_000);
            expect(visibleKeys(runtime)).toEqual(['l15']);
            expect(runtime.pageHidden.value).toBe(true);

            show();
            advance(499);
            expect(visibleKeys(runtime)).toEqual(['l15']);
            advance(1);
            expect(visibleKeys(runtime)).toEqual([]);
            expect(runtime.pageHidden.value).toBe(false);
        });

        it('starts a step that is scheduled while frozen when it thaws', () => {
            const { runtime, show, hide } = setup(robotScene(), { hidden: true });
            walkTo(runtime, 'h1', 'h2');
            expect(runtime.animationsRunning.value).toBe(false);

            runtime.activate('h20');
            advance(5000);
            expect(visibleKeys(runtime)).toEqual(['l15']);

            show();
            advance(1500);
            expect(visibleKeys(runtime)).toEqual([]);
            hide();
        });

        it('runs animations unless the child paused them or the page is hidden', () => {
            const { runtime, hide, show } = setup();
            expect(runtime.animationsPaused.value).toBe(false);
            expect(runtime.animationsRunning.value).toBe(true);

            runtime.toggleAnimations();
            expect(runtime.animationsPaused.value).toBe(true);
            expect(runtime.animationsRunning.value).toBe(false);

            runtime.toggleAnimations();
            hide();
            expect(runtime.animationsRunning.value).toBe(false);
            show();
            expect(runtime.animationsRunning.value).toBe(true);
        });

        it('keeps the child’s pause when the page comes back, and keeps steps running while paused', () => {
            const { runtime, hide, show } = setup();
            walkTo(runtime, 'h1', 'h2');

            runtime.setAnimationsPaused(true);
            runtime.activate('h20');
            hide();
            show();
            expect(runtime.animationsRunning.value).toBe(false);

            advance(1500);
            expect(visibleKeys(runtime)).toEqual([]);
        });
    });

    describe('reduced motion', () => {
        it('does not start animations by itself, but the child may start them', () => {
            const { runtime } = setup(robotScene(), { reduced: true });

            expect(runtime.reducedMotion.value).toBe(true);
            expect(runtime.animationsPaused.value).toBe(true);
            expect(runtime.animationsRunning.value).toBe(false);

            runtime.toggleAnimations();
            expect(runtime.animationsRunning.value).toBe(true);
        });

        it('stops animations when reduced motion is switched on while a slide is shown', () => {
            const { runtime, reduce } = setup();
            expect(runtime.animationsRunning.value).toBe(true);

            reduce(true);

            expect(runtime.reducedMotion.value).toBe(true);
            expect(runtime.animationsRunning.value).toBe(false);

            reduce(false);
            expect(runtime.animationsRunning.value).toBe(false);
        });

        it('still runs steps, but never waits longer than 2.5 s', () => {
            const scene = robotScene();
            scene.slides[2]!.hotspots[0]!.steps = [
                { at: 0, op: 'show', layer: 'l15' },
                { at: 10_000, op: 'hide', layer: 'l15' },
            ];
            const { runtime } = setup(scene, { reduced: true });
            walkTo(runtime, 'h1', 'h2');

            runtime.activate('h20');
            expect(visibleKeys(runtime)).toEqual(['l15']);

            advance(REDUCED_MOTION_STEP_MAX_MS - 1);
            expect(visibleKeys(runtime)).toEqual(['l15']);
            advance(1);
            expect(visibleKeys(runtime)).toEqual([]);
        });

        it('keeps shorter waits as they are', () => {
            const { runtime } = setup(robotScene(), { reduced: true });
            walkTo(runtime, 'h1', 'h2');

            runtime.activate('h20');
            advance(1499);
            expect(visibleKeys(runtime)).toEqual(['l15']);
            advance(1);
            expect(visibleKeys(runtime)).toEqual([]);
        });
    });

    it('goes back to the start with an empty history on restart', () => {
        const { runtime } = setup();
        walkTo(runtime, 'h1', 'h2', 'h18');

        runtime.restart();

        expect(where(runtime)).toBe('s1');
        expect(runtime.history.value).toEqual([]);
        expect(visibleKeys(runtime)).toEqual(['l11', 'l13', 'l9']);
    });

    it('stops every timer on dispose', () => {
        const { runtime } = setup();
        walkTo(runtime, 'h1', 'h2');
        runtime.activate('h20');

        runtime.dispose();
        advance(5000);

        expect(visibleKeys(runtime)).toEqual(['l15']);
    });

    it('never throws for a slide without layers, hotspots or animations', () => {
        const scene: Scene = { v: 1, size: { w: 1280, h: 720 }, start: 'a', slides: [slideOf('a') as SceneSlide] };
        const { runtime } = setup(scene);

        expect(runtime.reachable.value).toEqual([]);
        expect(runtime.activate('x')).toBe('none');
        runtime.jump({ rel: 'next' });
        expect(where(runtime)).toBe('a');
    });
});
