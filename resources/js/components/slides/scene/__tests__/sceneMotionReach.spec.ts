/**
 * Motion safety can be reached from where the child is: a scene that would make a picture flash or shake more than 3
 * times a second never gets to the browser, whichever door it comes in by (D-244/D-248).
 *
 * - through the delivered slide (`SceneSlide`: the guard first, then the board and its runtime);
 * - straight into the board with a scene that did not pass the guard (the runtime and the effect builder are the
 *   second wall).
 *
 * The owner's deck (Pulse, Teeter, the banner) is played exactly as it was.
 */
import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { mountWithApp } from '@/test-utils/mount';

import { fakeReducedMotion } from '../../__tests__/lottieFakes';
import SceneBoard from '../SceneBoard.vue';
import SceneSlide from '../SceneSlide.vue';
import { effectToAnimation } from '../sceneEffects';
import type { ParsedScene } from '../sceneGuard';
import { crowdedLayers, effectEvents, isCrowded, maxEventsOf, slideMotionProblems, timelineOf } from '../sceneMotion';
import type { Scene, SceneEffect, SceneStep } from '../types';
import { REDUCED_MOTION_STEP_MAX_MS } from '../useSceneRuntime';
import { delivered, hotspot, layer, pictureUrl, sceneSlide, slideOf } from './sceneFixtures';
import { motionCase, motionScene } from './sceneMotionCases';

interface AnimateCall {
    element: HTMLElement;
    keyframes: Keyframe[];
    options: KeyframeAnimationOptions;
}

/** jsdom has no Web Animations: a stand-in that records every `element.animate`. */
function fakeWebAnimations(): AnimateCall[] {
    const calls: AnimateCall[] = [];

    Object.defineProperty(HTMLElement.prototype, 'animate', {
        configurable: true,
        writable: true,
        value(this: HTMLElement, keyframes: Keyframe[], options: KeyframeAnimationOptions) {
            calls.push({ element: this, keyframes, options });

            return { playState: 'running', pause: vi.fn(), play: vi.fn(), cancel: vi.fn() };
        },
    });

    return calls;
}

const step = (at: number, op: 'show' | 'hide', key = 'l1'): SceneStep => ({ at, op, layer: key });

/** What reaches the browser for a layer, as the effects the browser plays (a scale that goes back takes two cycles). */
function playedEffects(calls: AnimateCall[], key: string, effects: SceneEffect[]): SceneEffect[] {
    return calls
        .filter((call) => call.element.getAttribute('data-layer') === key)
        .map((call, index) => {
            const effect = effects[index]!;
            const cycles = effect.kind === 'scale' && effect.autoRev ? 2 : 1;

            return { ...effect, dur: Number(call.options.duration) / cycles };
        });
}

function mountSlide(scene: Scene) {
    return mountWithApp(SceneSlide, {
        locale: 'en',
        props: { slide: sceneSlide(delivered(scene)) },
        attachTo: document.body,
    }).wrapper;
}

/** The board with a scene that did NOT go through the guard: pictures are found by their reference. */
function mountBoard(scene: Scene) {
    const urls = new Map<string, string>();

    scene.slides.forEach((slide) => {
        urls.set(slide.base, pictureUrl(slide.base));
        slide.layers.forEach((l) => urls.set(l.media, pictureUrl(l.media)));
    });

    const parsed: ParsedScene = { scene, urls, dropped: 0 };

    return mountWithApp(SceneBoard, { locale: 'en', props: { parsed }, attachTo: document.body }).wrapper;
}

const layerEl = (wrapper: VueWrapper, key: string) => wrapper.get(`[data-layer="${key}"]`);
const shown = (wrapper: VueWrapper, key: string) =>
    (layerEl(wrapper, key).element as HTMLElement).style.display !== 'none';

describe('a scene that strobes or shakes reaches the child by no door', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        Reflect.deleteProperty(HTMLElement.prototype, 'animate');
    });

    describe.each([
        ['through the delivered slide (the guard, then the board)', mountSlide],
        ['straight into the board (the runtime and the effect builder alone)', mountBoard],
    ] as const)('%s', (_door, mount) => {
        it('starts the effects of a layer that stay calm and none that make it strobe', async () => {
            const calls = fakeWebAnimations();
            const scene = motionScene(motionCase('strobe: 4 chained single-cycle dips 100 ms apart'));

            mount(scene);
            await flushPromises();

            const dips = scene.slides[0]!.animations.map((a) => a.effect);

            expect(calls).toHaveLength(3);
            expect(calls.every((call) => call.element.getAttribute('data-layer') === 'l1')).toBe(true);
            expect(calls.map((call) => call.options.delay)).toEqual([0, 100, 200]);

            const played = playedEffects(calls, 'l1', dips);

            expect(isCrowded(played.flatMap(effectEvents), maxEventsOf(timelineOf(played[0]!)))).toBe(false);
        });

        it('starts nothing for a shake that is a zigzag, and everything for the owner’s Teeter', async () => {
            const calls = fakeWebAnimations();

            mount(motionScene(motionCase('shake: a -360 and +360 zigzag in 400 ms, endless')));
            await flushPromises();
            expect(calls).toHaveLength(0);

            mount(motionScene(motionCase('owner: Teeter, 500 ms, endless')));
            await flushPromises();
            expect(calls).toHaveLength(1);
            expect(calls[0]!.options).toMatchObject({ duration: 500, iterations: Infinity, composite: 'add' });
        });

        it('plays the owner’s Pulse (a fade and a grow on one picture) exactly as the effect builder makes it', async () => {
            const calls = fakeWebAnimations();
            const scene = motionScene(motionCase('owner: Pulse with its 5% grow and back on one layer'));

            mount(scene);
            await flushPromises();

            const effects = scene.slides[0]!.animations.map((a) => a.effect);

            expect(calls).toHaveLength(effects.length);
            effects.forEach((effect, index) => {
                expect(calls[index]!.options).toEqual(effectToAnimation(effect).options);
            });
        });

        it('does not switch a picture on and off on slide entry like a strobe: the steps are not played', async () => {
            const scene = motionScene(motionCase('strobe: 32 show and hide steps 50 ms apart on slide entry'));
            const wrapper = mount(scene);
            await flushPromises();
            const states = [shown(wrapper, 'l1')];

            for (let i = 0; i < 40; i++) {
                vi.advanceTimersByTime(50);
                states.push(shown(wrapper, 'l1'));
            }

            expect(new Set(states)).toEqual(new Set([true]));
        });

        it('does not switch a picture on and off after a tap like a strobe, and the tap still does what it jumps to', async () => {
            const base = motionCase('strobe: 32 show and hide steps 50 ms apart on a tap');
            // "Next" on a one-slide scene goes nowhere, so the slide is not shown afresh and the layer keeps its state.
            const scene = motionScene(base, { rel: 'next' });
            scene.slides[0]!.layers[0]!.hidden = true;
            scene.slides[0]!.hotspots[0]!.label = 'Go';
            const wrapper = mount(scene);
            await flushPromises();

            await wrapper.get('button[aria-label="Go"]').trigger('click');
            await flushPromises();

            const states: boolean[] = [];

            for (let i = 0; i < 40; i++) {
                vi.advanceTimersByTime(50);
                states.push(shown(wrapper, 'l1'));
            }

            expect(new Set(states)).toEqual(new Set([false]));
        });
    });

    it('keeps the banner of the owner’s deck: shown on the tap, gone 1.5 s later', async () => {
        const scene = motionScene(motionCase('owner: the banner on a tap (show, hide 1500 ms later)'), null);
        scene.slides[0]!.layers[0]!.hidden = true;
        scene.slides[0]!.hotspots[0]!.label = 'Go';
        const wrapper = mountSlide(scene);
        await flushPromises();

        expect(shown(wrapper, 'l1')).toBe(false);
        await wrapper.get('button[aria-label="Go"]').trigger('click');
        await flushPromises();
        expect(shown(wrapper, 'l1')).toBe(true);
        vi.advanceTimersByTime(1499);
        await flushPromises();
        expect(shown(wrapper, 'l1')).toBe(true);
        vi.advanceTimersByTime(1);
        await flushPromises();
        expect(shown(wrapper, 'l1')).toBe(false);
    });

    it('squeezes a long list for a child who asked for less motion, and never into a flicker', async () => {
        fakeReducedMotion(true);

        // 7 changes the server accepts (the 7th is 1.5 s after the first); squeezed to 2.5 s the last 6 would meet.
        const steps = [
            step(1501, 'show'),
            step(1601, 'hide'),
            step(1701, 'show'),
            step(1801, 'hide'),
            step(1901, 'show'),
            step(2001, 'hide'),
            step(3000, 'show'),
        ];
        const scene: Scene = {
            v: 1,
            size: { w: 1280, h: 720 },
            start: 's1',
            slides: [
                slideOf('s1', {
                    layers: [layer('l1', { hidden: true })],
                    hotspots: [hotspot('go', 'Go', { steps })],
                }),
            ],
        };
        const wrapper = mountSlide(scene);
        await flushPromises();

        expect(crowdedLayers(steps)).toEqual([]);

        await wrapper.get('button[aria-label="Go"]').trigger('click');
        await flushPromises();

        const changes: number[] = [];
        let state = shown(wrapper, 'l1');

        for (let t = 0; t <= 4000; t += 25) {
            vi.advanceTimersByTime(25);
            await flushPromises();

            if (shown(wrapper, 'l1') !== state) {
                state = !state;
                changes.push(t + 25);
            }
        }

        expect(changes).toEqual([REDUCED_MOTION_STEP_MAX_MS]);
        expect(shown(wrapper, 'l1')).toBe(true);
    });
});

describe('what the check finds, the scene’s own slides never have', () => {
    it('finds nothing in the slides of the vectors that the server accepts, and something in the others', () => {
        const ok = motionScene(motionCase('owner: Pulse, 1000 ms, endless')).slides[0]!;
        const bad = motionScene(motionCase('strobe: one single cycle of 1 ms with 8 keyframes')).slides[0]!;

        expect(slideMotionProblems(ok)).toEqual([]);
        expect(slideMotionProblems(bad).map((p) => p.code)).toEqual(['flash_rate']);
    });
});
