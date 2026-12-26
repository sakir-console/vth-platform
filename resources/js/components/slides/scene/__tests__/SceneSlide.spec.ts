import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { mountWithApp } from '@/test-utils/mount';

import { fakeReducedMotion } from '../../__tests__/lottieFakes';
import SceneSlide from '../SceneSlide.vue';
import { SCENE_NEXT_HOTSPOT_KEY, type Scene } from '../types';
import { SCENE_PICTURE_STALL_MS, SCENE_SETTLE_MS } from '../useSceneRuntime';
import {
    arrowScene,
    delivered,
    hotspot,
    layer,
    oneSlideScene,
    pictureUrl,
    robotScene,
    sceneSlide,
    slideOf,
} from './sceneFixtures';

interface FakeAnimation {
    playState: 'running' | 'paused' | 'finished' | 'idle';
    pause: ReturnType<typeof vi.fn>;
    play: ReturnType<typeof vi.fn>;
    cancel: ReturnType<typeof vi.fn>;
}

interface AnimateCall {
    element: HTMLElement;
    keyframes: Keyframe[];
    options: KeyframeAnimationOptions;
    animation: FakeAnimation;
}

/** jsdom has no Web Animations: a stand-in that records every `element.animate`. */
function fakeWebAnimations() {
    const calls: AnimateCall[] = [];
    Object.defineProperty(HTMLElement.prototype, 'animate', {
        configurable: true,
        writable: true,
        value(this: HTMLElement, keyframes: Keyframe[], options: KeyframeAnimationOptions) {
            const animation: FakeAnimation = {
                playState: 'running',
                pause: vi.fn(() => {
                    animation.playState = 'paused';
                }),
                play: vi.fn(() => {
                    animation.playState = 'running';
                }),
                cancel: vi.fn(() => {
                    animation.playState = 'idle';
                }),
            };
            calls.push({ element: this, keyframes, options, animation });

            return animation;
        },
    });

    return calls;
}

function setVisibility(state: 'visible' | 'hidden'): void {
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => state });
    document.dispatchEvent(new Event('visibilitychange'));
}

function mountScene(scene: Scene | ReturnType<typeof delivered> = robotScene(), props: Record<string, unknown> = {}) {
    return mountWithApp(SceneSlide, {
        locale: 'en',
        props: { slide: sceneSlide(scene), ...props },
        attachTo: document.body,
    }).wrapper;
}

const stage = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-stage"]');
const where = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-slide"]').attributes('data-scene-slide');
const spot = (wrapper: VueWrapper, name: string) => wrapper.get(`button[aria-label="${name}"]`);
const live = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-live"]').text();
const layerEl = (wrapper: VueWrapper, key: string) => wrapper.get(`[data-layer="${key}"]`);
const shown = (wrapper: VueWrapper, key: string) =>
    (layerEl(wrapper, key).element as HTMLElement).style.display !== 'none';
const toggle = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-animations-toggle"]');

/**
 * jsdom has no layout: gives the current stage a width (and the page's top left corner), so that a tap on the empty
 * stage can be placed in the slide. One scene pixel of a 1280-wide slide is then `width / 1280` CSS pixels.
 */
function fitStage(wrapper: VueWrapper, width: number): void {
    const element = stage(wrapper).element as HTMLElement;
    Object.defineProperty(element, 'clientWidth', { configurable: true, value: width });
    Object.defineProperty(element, 'clientLeft', { configurable: true, value: 0 });
    Object.defineProperty(element, 'clientTop', { configurable: true, value: 0 });
    element.getBoundingClientRect = () =>
        ({ left: 0, top: 0, right: width, bottom: (width * 9) / 16, width, height: (width * 9) / 16 }) as DOMRect;
}

async function tap(wrapper: VueWrapper, name: string): Promise<void> {
    await spot(wrapper, name).trigger('click');
    await flushPromises();
}

/**
 * A click as a finger or a mouse makes it: a click count (`detail`) of 1. Vue Test Utils' `trigger` cannot set it, and
 * a click from the keyboard or a screen reader (what `trigger('click')` makes) has none.
 */
function clickOf(element: Element, init: MouseEventInit = {}): void {
    element.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1, ...init }));
}

/**
 * jsdom has no Tab key: the elements a browser's Tab would visit inside the scene, in document order, named by their
 * test id (or their tap area's key). What a browser skips, this skips: anything disabled, with a negative tabindex,
 * hidden, or inside an `inert` subtree.
 */
function tabStops(wrapper: VueWrapper): string[] {
    const root = wrapper.element as HTMLElement;
    const found = root.querySelectorAll<HTMLElement>('button, summary, a[href], input, select, textarea, [tabindex]');

    return [...found]
        .filter((element) => {
            const index = element.getAttribute('tabindex');

            return (
                !element.matches(':disabled') &&
                (index === null || Number(index) >= 0) &&
                element.closest('[inert], [hidden]') === null
            );
        })
        .map(
            (element) =>
                element.getAttribute('data-testid') ??
                element.getAttribute('data-hotspot') ??
                element.tagName.toLowerCase(),
        );
}

/** Plays to the question slide, as a child would: Start, Start. */
async function toQuestion(wrapper: VueWrapper): Promise<void> {
    await tap(wrapper, 'Start');
    await tap(wrapper, 'Start');
}

/*
 * jsdom never loads a picture. A finger or a mouse does nothing on a slide whose base picture is still on its way (P3-1),
 * so unless a test says otherwise every picture counts as one the browser already holds (cached or looked ahead): the
 * slide is playable at once, with no placeholder and no extra settle time. The tests about a picture on its way, or
 * lost, switch that off with `picturesAre('on their way')`.
 */
const IMAGE_STATE = ['complete', 'naturalWidth'] as const;
const IMAGE_ORIGINALS = IMAGE_STATE.map(
    (name) => [name, Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, name)] as const,
);

function picturesAre(state: 'held' | 'on their way'): void {
    const held = state === 'held';

    Object.defineProperty(HTMLImageElement.prototype, 'complete', { configurable: true, get: () => held });
    Object.defineProperty(HTMLImageElement.prototype, 'naturalWidth', {
        configurable: true,
        get: () => (held ? 1280 : 0),
    });
}

function restorePictures(): void {
    for (const [name, descriptor] of IMAGE_ORIGINALS) {
        if (descriptor === undefined) {
            Reflect.deleteProperty(HTMLImageElement.prototype, name);
        } else {
            Object.defineProperty(HTMLImageElement.prototype, name, descriptor);
        }
    }
}

describe('SceneSlide', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
        picturesAre('held');
    });

    afterEach(() => {
        vi.useRealTimers();
        restorePictures();
        Reflect.deleteProperty(HTMLElement.prototype, 'animate');
        Reflect.deleteProperty(document, 'visibilityState');
        Reflect.deleteProperty(navigator, 'connection');
    });

    describe('drawing', () => {
        it('draws the start slide’s base picture, then its layers in place, as percentages of the slide', () => {
            const wrapper = mountScene();
            const images = stage(wrapper).findAll('img');

            expect(images[0]!.attributes('src')).toBe(pictureUrl('bases1'));
            expect(images[0]!.attributes('alt')).toBe('');
            expect(images.slice(1).map((image) => image.attributes('src'))).toEqual([
                pictureUrl('picl9'),
                pictureUrl('picl11'),
                pictureUrl('picl13'),
            ]);
            expect(layerEl(wrapper, 'l9').attributes('style')).toContain('left: 31.25%');
            expect(layerEl(wrapper, 'l9').attributes('style')).toContain('top: 27.7778%');
            expect(layerEl(wrapper, 'l9').attributes('style')).toContain('width: 37.5%');
            expect(layerEl(wrapper, 'l9').attributes('style')).toContain('height: 27.7778%');
            expect(stage(wrapper).attributes('style')).toContain('--scene-w: 1280');
            expect(stage(wrapper).attributes('style')).toContain('--scene-h: 720');
        });

        it('names the stage by the slide’s text and describes it on request', () => {
            const wrapper = mountScene();

            expect(stage(wrapper).attributes('role')).toBe('group');
            expect(stage(wrapper).attributes('aria-label')).toBe('Robot mission: the title slide');
            expect(wrapper.get('details.slide-description summary').text()).toBe('About the picture');
            expect(wrapper.get('details.slide-description p').text()).toBe('Robot mission: the title slide');
        });

        it('hides the layers that PowerPoint hides until something shows them', async () => {
            const wrapper = mountScene();
            expect(shown(wrapper, 'l9')).toBe(true);

            await toQuestion(wrapper);

            expect(shown(wrapper, 'l15')).toBe(false);
            expect(shown(wrapper, 'l16')).toBe(false);
            expect(wrapper.findAll('[data-layer]')).toHaveLength(2);
        });

        it('draws no picture from anything but the delivered media map, and no HTML from a label', async () => {
            const scene = delivered();
            scene.slides[0]!.hotspots[0]!.label = '<img src=x onerror=alert(1)>';
            scene.slides[0]!.alt = '<b>bold</b>';
            const wrapper = mountScene(scene);

            expect(wrapper.find('b').exists()).toBe(false);
            expect(wrapper.html()).not.toContain('<img src="x"');
            expect(spot(wrapper, '<img src=x onerror=alert(1)>').element.innerHTML).toBe('');
            expect(wrapper.get('details p').text()).toBe('<b>bold</b>');
            for (const image of wrapper.findAll('img')) {
                expect(image.attributes('src')).toMatch(/^\/api\/v1\/media\//);
            }
        });
    });

    describe('hotspots', () => {
        it('are real buttons named by their label, in reading order, and only where something happens', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);

            const buttons = stage(wrapper).findAll('button');

            expect(buttons.map((button) => button.attributes('aria-label'))).toEqual(['৭৭৮', '৭৬৮', '৮৭৮']);
            buttons.forEach((button) => {
                expect(button.element.tagName).toBe('BUTTON');
                expect(button.attributes('type')).toBe('button');
                expect(button.attributes('tabindex')).toBeUndefined();
            });
            // pictures and layers are not tab stops; the stage can be focused by the player only
            stage(wrapper)
                .findAll('img')
                .forEach((image) => expect(image.attributes('tabindex')).toBeUndefined());
            expect(stage(wrapper).attributes('tabindex')).toBe('-1');
        });

        it('are in the document, and so the tab, order of reading: rows from the top, each row from the left', () => {
            const jump = { to: 'b' };
            const grid: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                // Authored in a scrambled order, with the second box of each row a few pixels off the first.
                slides: [
                    slideOf('a', {
                        hotspots: [
                            hotspot('d', 'bottom right', { x: 700, y: 500, jump }),
                            hotspot('b', 'top right', { x: 700, y: 108, jump }),
                            hotspot('c', 'bottom left', { x: 100, y: 496, jump }),
                            hotspot('a', 'top left', { x: 100, y: 100, jump }),
                        ],
                    }),
                    slideOf('b'),
                ],
            };
            const wrapper = mountScene(grid);
            const names = stage(wrapper)
                .findAll('button')
                .map((button) => button.attributes('aria-label'));

            expect(names).toEqual(['top left', 'top right', 'bottom left', 'bottom right']);
            // Nothing sets a tab index, so the document order is the tab order.
            stage(wrapper)
                .findAll('button')
                .forEach((button) => expect(button.attributes('tabindex')).toBeUndefined());
        });

        it('draws no button for a picture that nothing leads from', () => {
            const wrapper = mountScene();

            expect(stage(wrapper).findAll('button')).toHaveLength(1);
            expect(spot(wrapper, 'Start').attributes('data-hotspot')).toBe('h1');
        });

        it('names a hotspot with no label by a translated fallback', () => {
            const scene = delivered();
            scene.slides[0]!.hotspots[0]!.label = '';
            const wrapper = mountScene(scene);

            expect(stage(wrapper).get('button').attributes('aria-label')).toBe('Button');
        });

        it('place the buttons in percentages of the slide', () => {
            const wrapper = mountScene();

            expect(spot(wrapper, 'Start').attributes('style')).toContain('left: 43.75%');
            expect(spot(wrapper, 'Start').attributes('style')).toContain('width: 12.5%');
        });
    });

    describe('playing', () => {
        it('goes to the next slide on Start, moves focus to the new stage and says where it is', async () => {
            const wrapper = mountScene();
            const start = spot(wrapper, 'Start').element as HTMLElement;
            start.focus();
            expect(document.activeElement).toBe(start);

            await tap(wrapper, 'Start');

            expect(where(wrapper)).toBe('s2');
            expect(stage(wrapper).attributes('aria-label')).toBe('The story of the robots');
            expect(document.activeElement).toBe(stage(wrapper).element);
            expect(live(wrapper)).toBe('Slide 2 of 5');
            expect(wrapper.get('[data-testid="scene-position"]').text()).toBe('Slide 2 of 5');
        });

        it('leaves focus alone when it was not inside the scene', async () => {
            const outside = document.createElement('button');
            document.body.append(outside);
            const wrapper = mountScene();
            outside.focus();

            await tap(wrapper, 'Start');

            expect(document.activeElement).toBe(outside);
            outside.remove();
        });

        it('shows the labelled layer for a wrong answer, announces it, and hides it again after 1.5 s', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);

            await tap(wrapper, '৭৬৮');

            expect(shown(wrapper, 'l15')).toBe(true);
            expect(live(wrapper)).toBe('আবার চেস্টা করো');

            await vi.advanceTimersByTimeAsync(1499);
            expect(shown(wrapper, 'l15')).toBe(true);
            await vi.advanceTimersByTimeAsync(1);
            await flushPromises();
            expect(shown(wrapper, 'l15')).toBe(false);
            expect(where(wrapper)).toBe('s3');
        });

        it('ignores a second tap on the same wrong answer while it is showing', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);
            await tap(wrapper, '৭৬৮');

            await vi.advanceTimersByTimeAsync(1000);
            await tap(wrapper, '৭৬৮');
            await vi.advanceTimersByTimeAsync(500);
            await flushPromises();

            // the first tap's hide still comes at 1.5 s; the second tap did not postpone it
            expect(shown(wrapper, 'l15')).toBe(false);

            // and the hotspot takes taps again as soon as its steps are done
            await tap(wrapper, '৭৬৮');
            expect(shown(wrapper, 'l15')).toBe(true);
        });

        it('shows each wrong answer’s own note and lets both be on screen together', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);

            await tap(wrapper, '৭৬৮');
            await vi.advanceTimersByTimeAsync(300);
            await tap(wrapper, '৮৭৮');

            expect(shown(wrapper, 'l15')).toBe(true);
            expect(shown(wrapper, 'l16')).toBe(true);
            expect(live(wrapper)).toBe('Try again');
        });

        it('announces the same note again for a second wrong answer', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);
            await tap(wrapper, '৭৬৮');
            await vi.advanceTimersByTimeAsync(1500);
            await flushPromises();

            await tap(wrapper, '৭৬৮');

            expect(live(wrapper)).toBe('আবার চেস্টা করো');
        });

        it('jumps on the right answer, and Next, Back and Again behave as their jumps say', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);

            await tap(wrapper, '৭৭৮');
            expect(where(wrapper)).toBe('s4');

            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('s5');
            expect(live(wrapper)).toBe('Slide 5 of 5');

            await tap(wrapper, 'Back');
            expect(where(wrapper)).toBe('s4');
            await tap(wrapper, 'Next');
            await tap(wrapper, 'Again');
            expect(where(wrapper)).toBe('s1');
        });

        it('activates with the keyboard like any button, in tab order', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);
            const first = stage(wrapper).findAll('button')[0]!.element as HTMLElement;

            first.focus();
            expect(document.activeElement).toBe(first);
            // Enter and Space on a button produce a click: that is the one path a hotspot has.
            first.click();
            await flushPromises();

            expect(where(wrapper)).toBe('s4');
        });

        it('reports Continue when a hotspot leaves the scene, and stays on its slide', async () => {
            const wrapper = mountScene(robotScene(), { canContinue: true });
            await toQuestion(wrapper);
            await tap(wrapper, '৭৭৮');
            await tap(wrapper, 'Next');

            await tap(wrapper, 'Finish');

            expect(wrapper.emitted('continue')).toHaveLength(1);
            expect(where(wrapper)).toBe('s5');
        });

        it('starts a different scene afresh when the scene is replaced', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);

            await wrapper.setProps({ slide: sceneSlide(robotScene()) });

            expect(where(wrapper)).toBe('s1');
        });
    });

    describe('animations', () => {
        it('starts one animation per effect on the right picture, with the effects’ own timing', async () => {
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();

            expect(calls).toHaveLength(3);
            expect(calls.map((call) => call.element.getAttribute('data-layer'))).toEqual(['l9', 'l9', 'l13']);
            expect(calls[0]!.options).toMatchObject({
                duration: 1000,
                iterations: Infinity,
                composite: 'add',
                delay: 0,
            });
            expect(calls[0]!.keyframes).toHaveLength(3);
            expect(calls[1]!.options).toMatchObject({ duration: 1000, iterations: 4, composite: 'replace' });
            // a wobble is one animation for the whole cycle, repeated whole
            expect(calls[2]!.keyframes).toHaveLength(4);
            expect(calls[2]!.options).toMatchObject({
                duration: 600,
                delay: 200,
                iterations: 3,
                fill: 'forwards',
                composite: 'add',
            });
            expect(toggle(wrapper).attributes('aria-pressed')).toBe('false');
        });

        it('stops the old slide’s animations and starts the new slide’s on a jump', async () => {
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();
            const firstSlide = [...calls];

            await toQuestion(wrapper);
            await tap(wrapper, '৭৭৮');

            firstSlide.forEach((call) => expect(call.animation.cancel).toHaveBeenCalled());
            expect(calls.slice(3).map((call) => call.element.getAttribute('data-layer'))).toEqual(['l40']);
        });

        it('pauses and resumes them with the toggle, which is a pressed button with a constant name', async () => {
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();
            expect(toggle(wrapper).text()).toBe('Pause animations');

            await toggle(wrapper).trigger('click');

            expect(toggle(wrapper).attributes('aria-pressed')).toBe('true');
            expect(toggle(wrapper).text()).toBe('Pause animations');
            calls.forEach((call) => expect(call.animation.playState).toBe('paused'));

            await toggle(wrapper).trigger('click');

            expect(toggle(wrapper).attributes('aria-pressed')).toBe('false');
            calls.forEach((call) => expect(call.animation.playState).toBe('running'));
            expect(calls).toHaveLength(3);
        });

        it('does not restart an animation that has finished when the child pauses and plays', async () => {
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();
            calls[2]!.animation.playState = 'finished';

            await toggle(wrapper).trigger('click');
            await toggle(wrapper).trigger('click');

            expect(calls[2]!.animation.pause).not.toHaveBeenCalled();
            expect(calls[2]!.animation.play).not.toHaveBeenCalled();
        });

        it('keeps steps running while animations are paused', async () => {
            fakeWebAnimations();
            const wrapper = mountScene();
            await toQuestion(wrapper);
            await toggle(wrapper).trigger('click');

            await tap(wrapper, '৭৬৮');
            expect(shown(wrapper, 'l15')).toBe(true);
            await vi.advanceTimersByTimeAsync(1500);
            await flushPromises();

            expect(shown(wrapper, 'l15')).toBe(false);
        });

        it('starts nothing under reduced motion until the child plays', async () => {
            fakeReducedMotion(true);
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();

            expect(calls).toHaveLength(0);
            expect(toggle(wrapper).attributes('aria-pressed')).toBe('true');

            await toggle(wrapper).trigger('click');

            expect(calls).toHaveLength(3);
            expect(toggle(wrapper).attributes('aria-pressed')).toBe('false');
        });

        it('still shows a wrong answer’s note under reduced motion, for no longer than 2.5 s', async () => {
            fakeReducedMotion(true);
            const scene = delivered();
            scene.slides[2]!.hotspots[0]!.steps = [
                { at: 0, op: 'show', layer: 'l15' },
                { at: 20_000, op: 'hide', layer: 'l15' },
            ];
            const wrapper = mountScene(scene);
            await toQuestion(wrapper);

            await tap(wrapper, '৭৬৮');
            expect(shown(wrapper, 'l15')).toBe(true);
            await vi.advanceTimersByTimeAsync(2500);
            await flushPromises();

            expect(shown(wrapper, 'l15')).toBe(false);
        });

        it('pauses while the page is hidden and goes on when it is back, unless the child paused', async () => {
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();

            setVisibility('hidden');
            await flushPromises();
            calls.forEach((call) => expect(call.animation.playState).toBe('paused'));

            setVisibility('visible');
            await flushPromises();
            calls.forEach((call) => expect(call.animation.playState).toBe('running'));

            await toggle(wrapper).trigger('click');
            setVisibility('hidden');
            setVisibility('visible');
            await flushPromises();
            calls.forEach((call) => expect(call.animation.playState).toBe('paused'));
        });

        it('stops its animations when reduced motion is switched on while it is shown', async () => {
            const motion = fakeReducedMotion(false);
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();
            expect(calls).toHaveLength(3);

            motion.set(true);
            await flushPromises();

            calls.forEach((call) => expect(call.animation.playState).toBe('paused'));
            expect(toggle(wrapper).attributes('aria-pressed')).toBe('true');
        });

        it('lets go of every page listener when it goes away', async () => {
            const motion = fakeReducedMotion(false);
            const removed = vi.spyOn(document, 'removeEventListener');
            const wrapper = mountScene();
            await flushPromises();
            expect(motion.listenerCount()).toBe(1);

            wrapper.unmount();

            expect(motion.listenerCount()).toBe(0);
            const types = removed.mock.calls.map(([type]) => type);
            expect(types.filter((type) => type === 'visibilitychange')).toHaveLength(2);
            expect(types).toContain('fullscreenchange');
        });

        it('pauses when the page asks for it with the pause signal', async () => {
            const calls = fakeWebAnimations();
            const wrapper = mountScene(robotScene(), { pauseSignal: 0 });
            await flushPromises();

            await wrapper.setProps({ pauseSignal: 1 });

            calls.forEach((call) => expect(call.animation.playState).toBe('paused'));
            expect(toggle(wrapper).attributes('aria-pressed')).toBe('true');
        });

        it('cancels its animations when it goes away, and survives a browser without Web Animations', async () => {
            const calls = fakeWebAnimations();
            const wrapper = mountScene();
            await flushPromises();

            wrapper.unmount();
            calls.forEach((call) => expect(call.animation.cancel).toHaveBeenCalled());

            Reflect.deleteProperty(HTMLElement.prototype, 'animate');
            const plain = mountScene();
            await flushPromises();
            expect(plain.find('[data-testid="scene-stage"]').exists()).toBe(true);
        });
    });

    describe('full screen', () => {
        it('fills the page where the Fullscreen API is missing, and leaves it again', async () => {
            const wrapper = mountScene();
            const button = wrapper.get('[data-testid="scene-fullscreen"]');
            expect(button.text()).toBe('Full screen');

            await button.trigger('click');
            await flushPromises();

            expect(wrapper.get('figure').classes()).toEqual(expect.arrayContaining(['scene--full', 'scene--expanded']));
            expect(button.text()).toBe('Exit full screen');

            await button.trigger('click');
            expect(wrapper.get('figure').classes()).not.toContain('scene--full');
            expect(button.text()).toBe('Full screen');
        });

        it('leaves the expanded view with Escape', async () => {
            const wrapper = mountScene();
            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            await stage(wrapper).trigger('keydown', { key: 'Escape' });

            expect(wrapper.get('figure').classes()).not.toContain('scene--full');
        });

        it('asks the browser for full screen on the whole frame when it can', async () => {
            const wrapper = mountScene();
            const frame = wrapper.get('figure').element as HTMLElement;
            const request = vi.fn().mockResolvedValue(undefined);
            Object.defineProperty(frame, 'requestFullscreen', { configurable: true, value: request });

            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            expect(request).toHaveBeenCalledTimes(1);
            expect(wrapper.get('figure').attributes('data-full')).toBe('native');
            expect(wrapper.get('figure').classes()).not.toContain('scene--expanded');
        });

        it('fills the page when the browser refuses full screen', async () => {
            const wrapper = mountScene();
            const frame = wrapper.get('figure').element as HTMLElement;
            Object.defineProperty(frame, 'requestFullscreen', {
                configurable: true,
                value: vi.fn().mockRejectedValue(new TypeError('not allowed')),
            });

            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            expect(wrapper.get('figure').attributes('data-full')).toBe('expanded');
        });
    });

    describe('loading ahead', () => {
        const ahead = (wrapper: VueWrapper) =>
            wrapper.findAll('img.slide-lookahead').map((img) => img.attributes('src'));

        it('loads the pictures of the slides one tap away, and none of the slide it is on', async () => {
            const wrapper = mountScene();

            expect(ahead(wrapper)).toEqual([pictureUrl('bases2')]);

            await tap(wrapper, 'Start');
            expect(ahead(wrapper)).toEqual([pictureUrl('bases3'), pictureUrl('picl15'), pictureUrl('picl16')]);
        });

        it('hides the look-ahead pictures from everyone', () => {
            const wrapper = mountScene();
            const image = wrapper.get('img.slide-lookahead');

            expect(image.attributes('alt')).toBe('');
            expect(image.attributes('aria-hidden')).toBe('true');
            expect(image.attributes('hidden')).toBeDefined();
        });

        it('loads ahead for at most six slides and thirty pictures, however many a slide leads to', () => {
            const targets = Array.from({ length: 10 }, (_, index) => `t${index + 1}`);
            const hub: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'hub',
                slides: [
                    slideOf('hub', {
                        hotspots: targets.map((key, index) =>
                            hotspot(`h${index + 1}`, `Go ${key}`, { x: 20 + index * 100, jump: { to: key } }),
                        ),
                    }),
                    ...targets.map((key) =>
                        slideOf(key, {
                            layers: Array.from({ length: 6 }, (_, number) =>
                                layer(`${key}x${number}`, { media: `pic${key}x${number}` }),
                            ),
                        }),
                    ),
                ],
            };
            const wrapper = mountScene(hub);
            const urls = ahead(wrapper);

            expect(urls).toHaveLength(30);
            expect(new Set(urls).size).toBe(30);
            // The first slides one tap away come first; the seventh and later are not loaded at all.
            expect(urls[0]).toBe(pictureUrl('baset1'));
            expect(urls.some((url) => url?.includes('baset7') || url?.includes('baset10'))).toBe(false);
            // Nothing is loaded twice when two hotspots lead to the same slide.
            const same = mountScene({
                ...hub,
                slides: [
                    slideOf('hub', {
                        hotspots: [
                            hotspot('p', 'One', { jump: { to: 't1' } }),
                            hotspot('q', 'Two', { x: 400, jump: { to: 't1' } }),
                        ],
                    }),
                    ...hub.slides.slice(1),
                ],
            });
            expect(ahead(same).filter((url) => url === pictureUrl('baset1'))).toHaveLength(1);
        });

        it('loads nothing ahead under Save-Data', () => {
            Object.defineProperty(navigator, 'connection', { configurable: true, value: { saveData: true } });
            const wrapper = mountScene();

            expect(ahead(wrapper)).toEqual([]);
        });
    });

    describe('a scene that cannot be played', () => {
        it('shows the start slide’s picture and a translated notice, and throws nothing', () => {
            const scene = delivered();
            (scene as unknown as { v: number }).v = 9;
            const wrapper = mountScene(scene);

            expect(wrapper.get('[data-testid="scene-notice"]').text()).toBe(
                'This interactive slide cannot be played right now. Only its picture is shown.',
            );
            expect(wrapper.get('[data-testid="scene-notice"]').attributes('role')).toBe('status');
            expect(wrapper.get('[data-testid="scene-poster"]').attributes('src')).toBe(pictureUrl('bases1'));
            expect(wrapper.get('[data-testid="scene-poster"]').attributes('alt')).toBe(
                'Robot mission: the title slide',
            );
            expect(wrapper.findAll('button')).toHaveLength(0);
        });

        it('says it in Bangla too', () => {
            const scene = delivered();
            scene.slides = [];
            const wrapper = mountWithApp(SceneSlide, {
                locale: 'bn',
                props: { slide: sceneSlide(scene) },
            }).wrapper;

            expect(wrapper.get('[data-testid="scene-notice"]').text()).toBe(
                'এই স্লাইডটি এখন খেলানো গেল না। শুধু ছবিটি দেখানো হচ্ছে।',
            );
        });

        it('shows only the notice when no picture can be found', () => {
            const scene = delivered();
            scene.media = {};
            const wrapper = mountScene(scene);

            expect(wrapper.find('img').exists()).toBe(false);
            expect(wrapper.find('[data-testid="scene-notice"]').exists()).toBe(true);
        });

        it('copes with a scene that is not an object', () => {
            const slide = sceneSlide();
            (slide as unknown as { scene: unknown }).scene = 'garbage';

            const wrapper = mountWithApp(SceneSlide, { locale: 'en', props: { slide } }).wrapper;

            expect(wrapper.find('[data-testid="scene-notice"]').exists()).toBe(true);
        });

        it('plays the rest of a scene when one part of it is outside the allow-list', async () => {
            const scene = delivered();
            scene.slides[0]!.animations.push({ layer: 'l9', effect: { kind: 'spin' } as never });
            scene.slides[0]!.hotspots.push({ ...hotspot('bad', 'Dead'), jump: null, steps: [] });
            const wrapper = mountScene(scene);

            expect(wrapper.find('[data-testid="scene-notice"]').exists()).toBe(false);
            expect(wrapper.findAll('[data-testid="scene-stage"] button')).toHaveLength(1);
            await tap(wrapper, 'Start');
            expect(where(wrapper)).toBe('s2');
        });
    });

    describe('a button on a layer that is not shown yet', () => {
        const names = (wrapper: VueWrapper) =>
            stage(wrapper)
                .findAll('button')
                .map((button) => button.attributes('aria-label'));

        it('is not drawn at all: it cannot be tapped, focused or found by a screen reader', () => {
            const wrapper = mountScene(arrowScene());

            expect(names(wrapper)).toEqual(['Right answer', 'Reset']);
            expect(wrapper.find('[data-hotspot="next"]').exists()).toBe(false);
            expect(wrapper.html()).not.toContain('aria-label="Next"');
        });

        it('puts the buttons that can be used in reading order without counting the ones that cannot', () => {
            // Without the hidden arrow, `high` starts the first row and `low` (25 px lower) starts the next one.
            const scene: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'q',
                slides: [
                    slideOf('q', {
                        layers: [layer('arrow', { hidden: true })],
                        hotspots: [
                            hotspot('under', 'Under the arrow', {
                                x: 300,
                                y: 100,
                                w: 100,
                                h: 100,
                                layer: 'arrow',
                                jump: { to: 'z' },
                            }),
                            hotspot('low', 'Low', { x: 100, y: 145, w: 100, h: 40, jump: { to: 'z' } }),
                            hotspot('high', 'High', { x: 600, y: 120, w: 100, h: 40, jump: { to: 'z' } }),
                        ],
                    }),
                    slideOf('z'),
                ],
            };
            const wrapper = mountScene(scene);

            expect(names(wrapper)).toEqual(['High', 'Low']);
        });

        it('appears when the right answer shows its layer, is announced with the layer, and works', async () => {
            const wrapper = mountScene(arrowScene());

            await tap(wrapper, 'Right answer');

            expect(shown(wrapper, 'arrow')).toBe(true);
            expect(live(wrapper)).toBe('Well done');
            expect(names(wrapper)).toEqual(['Right answer', 'Reset', 'Next']);

            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('done');
        });

        it('goes away again with its layer, and a focus that was on it moves to the stage, not to the page', async () => {
            const wrapper = mountScene(arrowScene());
            await tap(wrapper, 'Right answer');
            (spot(wrapper, 'Next').element as HTMLElement).focus();
            expect(document.activeElement).toBe(spot(wrapper, 'Next').element);

            (spot(wrapper, 'Reset').element as HTMLElement).click();
            await flushPromises();

            expect(names(wrapper)).toEqual(['Right answer', 'Reset']);
            expect(document.activeElement).toBe(stage(wrapper).element);
        });

        it('takes a tap on the empty stage where it will be as nothing', async () => {
            const wrapper = mountScene(arrowScene());
            fitStage(wrapper, 320);

            // Next sits at x 1000..1200, y 600..680 of 1280 x 720: this is a tap in the middle of it
            await stage(wrapper).trigger('click', { clientX: 275, clientY: 160 });
            await flushPromises();

            expect(where(wrapper)).toBe('q');
        });

        it('announces a revealed layer that has a label, and says nothing for one that has none', async () => {
            const wrapper = mountScene(arrowScene());
            await tap(wrapper, 'Right answer');
            expect(live(wrapper)).toBe('Well done');

            const scene = arrowScene();
            scene.slides[0]!.layers[0]!.label = null;
            const silent = mountScene(scene);
            await tap(silent, 'Right answer');

            expect(shown(silent, 'arrow')).toBe(true);
            expect(live(silent)).toBe('');
        });
    });

    describe('reaching a small button', () => {
        /** Two answers 100 scene px apart (64 tall), the way a list on a quiz slide is. */
        function answers(): Scene {
            return {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'q',
                slides: [
                    slideOf('q', {
                        hotspots: [
                            hotspot('a', 'Answer A', { x: 100, y: 100, w: 240, h: 64, jump: { to: 'a' } }),
                            hotspot('b', 'Answer B', { x: 100, y: 200, w: 240, h: 64, jump: { to: 'b' } }),
                        ],
                    }),
                    slideOf('a'),
                    slideOf('b'),
                ],
            };
        }

        it('gives a tap beside a small button to that button', async () => {
            const wrapper = mountScene(robotScene());
            fitStage(wrapper, 320); // one scene pixel is a quarter of a CSS pixel: Start is 40 x 17 CSS px

            // 11 CSS px above Start's box (y 560): inside the 44 px reach, outside the drawn box
            await stage(wrapper).trigger('click', { clientX: 160, clientY: 560 / 4 - 11 });
            await flushPromises();

            expect(where(wrapper)).toBe('s2');
        });

        it('gives a tap far from every button to none', async () => {
            const wrapper = mountScene(robotScene());
            fitStage(wrapper, 320);

            await stage(wrapper).trigger('click', { clientX: 10, clientY: 10 });
            await flushPromises();

            expect(where(wrapper)).toBe('s1');
        });

        it('runs a tap on a button once, not once for the button and again for the stage', async () => {
            const wrapper = mountScene(robotScene());
            fitStage(wrapper, 320);

            await spot(wrapper, 'Start').trigger('click', { clientX: 160, clientY: 150 });
            await flushPromises();

            expect(where(wrapper)).toBe('s2');
            expect(live(wrapper)).toBe('Slide 2 of 5');
        });

        it('never gives a tap on the drawn box of one answer to its neighbour, whatever reaches there', async () => {
            const wrapper = mountScene(answers());
            fitStage(wrapper, 320);

            // The lower half of answer A's box (y 132..164): B's 44 px reach (from y 144 at this size) covers it.
            await stage(wrapper).trigger('click', { clientX: 70, clientY: 155 / 4 });
            await flushPromises();
            expect(where(wrapper)).toBe('a');
        });

        it('gives a tap between two answers to the nearer one', async () => {
            const wrapper = mountScene(answers());
            fitStage(wrapper, 320);

            // y 185 is 21 below A's box and 15 above B's box
            await stage(wrapper).trigger('click', { clientX: 70, clientY: 185 / 4 });
            await flushPromises();
            expect(where(wrapper)).toBe('b');
        });

        it('draws the smaller box above the bigger one it overlaps, whatever their order', () => {
            const scene: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                slides: [
                    slideOf('a', {
                        hotspots: [
                            // the small one starts higher, so reading order puts it first, under the big one
                            hotspot('small', 'Small', { x: 300, y: 90, w: 100, h: 60, jump: { to: 'b' } }),
                            hotspot('big', 'Big', { x: 100, y: 100, w: 600, h: 300, jump: { to: 'b' } }),
                        ],
                    }),
                    slideOf('b'),
                ],
            };
            const wrapper = mountScene(scene);
            const z = (name: string) => Number((spot(wrapper, name).element as HTMLElement).style.zIndex);

            expect(z('Small')).toBeGreaterThan(z('Big'));
            expect(z('Big')).toBeGreaterThan(0);
        });
    });

    describe('what a live announcement says, and in which language', () => {
        function trophyScene(): Scene {
            const scene = arrowScene();
            scene.slides[1] = slideOf('done', {
                alt: 'All done',
                layers: [layer('trophy', { hidden: true, label: 'You won', x: 500, y: 200 })],
                onEnter: [{ at: 0, op: 'show', layer: 'trophy' }],
            });

            return scene;
        }

        it('marks the region with the interface language, and the words of the lesson with the lesson’s', async () => {
            const wrapper = mountWithApp(SceneSlide, {
                locale: 'bn',
                props: { slide: sceneSlide(trophyScene()), lang: 'en' },
                attachTo: document.body,
            }).wrapper;
            await tap(wrapper, 'Right answer');
            await tap(wrapper, 'Next');

            const region = wrapper.get('[data-testid="scene-live"]');
            const parts = region.findAll('span');

            expect(region.attributes('lang')).toBe('bn');
            expect(parts.map((part) => [part.text().replace(/\.\s*$/, ''), part.attributes('lang')])).toEqual([
                ['স্লাইড ২ / ২', 'bn'],
                ['You won', 'en'],
            ]);
            expect(region.text()).toBe('স্লাইড ২ / ২. You won');
        });

        it('says the position in the interface language when the lesson is in another', async () => {
            const wrapper = mountWithApp(SceneSlide, {
                locale: 'en',
                props: { slide: sceneSlide(robotScene()), lang: 'bn' },
                attachTo: document.body,
            }).wrapper;
            await tap(wrapper, 'Start');

            const region = wrapper.get('[data-testid="scene-live"]');
            expect(region.attributes('lang')).toBe('en');
            expect(region.get('span').attributes('lang')).toBe('en');
            expect(region.text()).toBe('Slide 2 of 5');
        });

        it('leaves the language of a label alone when the lesson’s language is not known', async () => {
            const wrapper = mountScene(arrowScene());
            await tap(wrapper, 'Right answer');

            expect(wrapper.get('[data-testid="scene-live"] span').attributes('lang')).toBeUndefined();
        });
    });

    describe('a phone held upright', () => {
        const resizeTo = (width: number, height: number) => {
            Object.defineProperty(window, 'innerWidth', { configurable: true, value: width });
            Object.defineProperty(window, 'innerHeight', { configurable: true, value: height });
        };
        const hint = (wrapper: VueWrapper) => wrapper.find('[data-testid="scene-rotate-hint"]');
        const original = { width: window.innerWidth, height: window.innerHeight };

        afterEach(() => {
            resizeTo(original.width, original.height);
        });

        it('is told in the tools, in a short sentence, to turn the phone or use full screen', () => {
            resizeTo(360, 640);
            const wrapper = mountScene();

            expect(hint(wrapper).text()).toBe(
                'Turn your phone sideways to see the slide bigger, or press ‘Full screen’.',
            );
            expect(wrapper.get('[data-testid="scene-tools"]').find('[data-testid="scene-rotate-hint"]').exists()).toBe(
                true,
            );
        });

        it('hears it in Bangla for the Bangla interface', () => {
            resizeTo(360, 640);
            const wrapper = mountWithApp(SceneSlide, { locale: 'bn', props: { slide: sceneSlide() } }).wrapper;

            expect(hint(wrapper).text()).toBe('স্লাইড বড় দেখতে ফোনটি পাশ করে ধরো, অথবা ‘পুরো পর্দা’ চাপো।');
            expect(hint(wrapper).element.closest('[lang]')?.getAttribute('lang')).toBe('bn');
        });

        it.each([
            ['a phone on its side', 640, 360],
            ['a tablet', 768, 1024],
            ['a computer', 1280, 720],
        ])('is not told on %s', (_name, width, height) => {
            resizeTo(width, height);

            expect(hint(mountScene()).exists()).toBe(false);
        });

        it('follows the phone as it is turned, and lets go of the window when it goes away', async () => {
            const removed = vi.spyOn(window, 'removeEventListener');
            resizeTo(640, 360);
            const wrapper = mountScene();
            expect(hint(wrapper).exists()).toBe(false);

            resizeTo(360, 640);
            window.dispatchEvent(new Event('resize'));
            await flushPromises();
            expect(hint(wrapper).exists()).toBe(true);

            resizeTo(640, 360);
            window.dispatchEvent(new Event('orientationchange'));
            await flushPromises();
            expect(hint(wrapper).exists()).toBe(false);

            wrapper.unmount();
            expect(removed.mock.calls.map(([type]) => type)).toEqual(
                expect.arrayContaining(['resize', 'orientationchange']),
            );
            removed.mockRestore();
        });

        it('never blocks the game: the buttons and the stage are all there', () => {
            resizeTo(360, 640);
            const wrapper = mountScene();

            expect(stage(wrapper).findAll('button')).toHaveLength(1);
            expect(wrapper.get('[data-testid="scene-fullscreen"]').attributes('disabled')).toBeUndefined();
            expect(hint(wrapper).attributes('role')).toBeUndefined();
        });
    });

    describe('full screen asks for a screen held sideways', () => {
        const orientation = (lock: unknown, unlock = vi.fn()) => {
            Object.defineProperty(screen, 'orientation', { configurable: true, value: { lock, unlock } });

            return unlock;
        };

        afterEach(() => {
            Reflect.deleteProperty(screen, 'orientation');
            Reflect.deleteProperty(document, 'fullscreenElement');
        });

        function nativeFullScreen(wrapper: VueWrapper) {
            const frame = wrapper.get('figure').element as HTMLElement;
            Object.defineProperty(frame, 'requestFullscreen', {
                configurable: true,
                value: vi.fn().mockResolvedValue(undefined),
            });

            return frame;
        }

        it('locks the screen to landscape once full screen is on, and frees it when full screen is left', async () => {
            const lock = vi.fn().mockResolvedValue(undefined);
            const unlock = orientation(lock);
            const wrapper = mountScene();
            nativeFullScreen(wrapper);

            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            expect(wrapper.get('figure').attributes('data-full')).toBe('native');
            expect(lock).toHaveBeenCalledTimes(1);
            expect(lock).toHaveBeenCalledWith('landscape');
            expect(unlock).not.toHaveBeenCalled();

            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();
            expect(unlock).toHaveBeenCalledTimes(1);
        });

        it('frees the screen when the browser leaves full screen by itself (the Back key)', async () => {
            const unlock = orientation(vi.fn().mockResolvedValue(undefined));
            const wrapper = mountScene();
            const frame = nativeFullScreen(wrapper);
            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            Object.defineProperty(document, 'fullscreenElement', { configurable: true, value: null });
            document.dispatchEvent(new Event('fullscreenchange'));
            await flushPromises();

            expect(wrapper.get('figure').attributes('data-full')).toBeUndefined();
            expect(unlock).toHaveBeenCalledTimes(1);
            expect(frame.isConnected).toBe(true);
        });

        it('carries on in full screen when the lock is refused, and does not unlock what it never locked', async () => {
            const unlock = orientation(vi.fn().mockRejectedValue(new DOMException('no', 'NotSupportedError')));
            const wrapper = mountScene();
            nativeFullScreen(wrapper);

            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            expect(wrapper.get('figure').attributes('data-full')).toBe('native');
            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();
            expect(unlock).not.toHaveBeenCalled();
        });

        it('carries on in a browser with no orientation lock at all', async () => {
            const wrapper = mountScene();
            nativeFullScreen(wrapper);

            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            expect(wrapper.get('figure').attributes('data-full')).toBe('native');
        });

        it('does not lock anything when the page only fills the screen (no full screen was granted)', async () => {
            const lock = vi.fn().mockResolvedValue(undefined);
            orientation(lock);
            const wrapper = mountScene();

            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            expect(wrapper.get('figure').attributes('data-full')).toBe('expanded');
            expect(lock).not.toHaveBeenCalled();
        });

        it('frees the screen when the game goes away in full screen', async () => {
            const unlock = orientation(vi.fn().mockResolvedValue(undefined));
            const wrapper = mountScene();
            nativeFullScreen(wrapper);
            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();

            wrapper.unmount();

            expect(unlock).toHaveBeenCalledTimes(1);
        });
    });

    describe('the controls in full screen', () => {
        it('keep Continue, with its question, and Pause on the frame that is shown', async () => {
            const wrapper = mountScene(robotScene(), { canContinue: true });
            await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
            await flushPromises();
            const frame = wrapper.get('figure');

            expect(frame.classes()).toContain('scene--full');
            expect(frame.findAll('button').map((button) => button.attributes('data-testid') ?? '')).toEqual(
                expect.arrayContaining(['scene-animations-toggle', 'scene-fullscreen', 'slide-continue']),
            );

            await frame.get('[data-testid="slide-continue"]').trigger('click');
            expect(frame.find('[data-testid="scene-leave"]').exists()).toBe(true);
        });
    });

    describe('a tap that ends the scene', () => {
        it('goes on to the lesson in the player (canContinue), without a question', async () => {
            const wrapper = mountScene(oneSlideScene(), { canContinue: true });

            await tap(wrapper, 'Finish');

            expect(wrapper.emitted('continue')).toHaveLength(1);
            expect(wrapper.find('[data-testid="scene-leave"]').exists()).toBe(false);
        });

        it('starts the scene again, with a note, where there is no lesson to go on to (the default)', async () => {
            const wrapper = mountScene();
            await toQuestion(wrapper);
            await tap(wrapper, '৭৭৮');
            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('s5');

            await tap(wrapper, 'Finish');

            expect(wrapper.emitted('continue')).toBeUndefined();
            expect(where(wrapper)).toBe('s1');
            expect(wrapper.get('[data-testid="scene-ended-here"]').text()).toBe(
                'The game ends here and the lesson goes on to its next step. The slides start again from the first one.',
            );
            expect(wrapper.find('[data-testid="slide-continue"]').exists()).toBe(false);
        });

        it('says the note in Bangla for the Bangla interface', async () => {
            const wrapper = mountWithApp(SceneSlide, {
                locale: 'bn',
                props: { slide: sceneSlide(oneSlideScene()) },
                attachTo: document.body,
            }).wrapper;

            await tap(wrapper, 'Finish');

            expect(wrapper.get('[data-testid="scene-ended-here"]').text()).toBe(
                'এখানে খেলা শেষ হয় আর পাঠ পরের ধাপে যায়। স্লাইড আবার প্রথম থেকে দেখানো হলো।',
            );
        });
    });

    describe('Continue', () => {
        it('is offered by the player only', () => {
            expect(mountScene().find('[data-testid="slide-continue"]').exists()).toBe(false);
            expect(
                mountScene(robotScene(), { canContinue: true }).find('[data-testid="slide-continue"]').exists(),
            ).toBe(true);
        });

        it('is offered on a scene that cannot be played too, so the child is never stuck', () => {
            const scene = delivered();
            (scene as unknown as { v: number }).v = 9;

            const wrapper = mountScene(scene, { canContinue: true });

            expect(wrapper.find('[data-testid="scene-notice"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="slide-continue"]').exists()).toBe(true);
            expect(mountScene(scene).find('[data-testid="slide-continue"]').exists()).toBe(false);
        });
    });
    describe('chrome', () => {
        it('has a labelled tool group with two 48 px buttons and, for several slides, the position', () => {
            const wrapper = mountScene();
            const tools = wrapper.get('[data-testid="scene-tools"]');

            expect(tools.attributes('role')).toBe('group');
            expect(tools.attributes('aria-label')).toBe('Controls for the interactive slide');
            expect(tools.findAll('button').map((button) => button.text())).toEqual(['Pause animations', 'Full screen']);
            tools.findAll('button').forEach((button) => expect(button.classes()).toContain('slide-button'));
            expect(wrapper.get('[data-testid="scene-position"]').text()).toBe('Slide 1 of 5');
        });

        it('keeps the interface language on its buttons when the lesson is in another', () => {
            const wrapper = mountWithApp(SceneSlide, { locale: 'bn', props: { slide: sceneSlide() } }).wrapper;

            expect(wrapper.get('[data-testid="scene-tools"]').attributes('lang')).toBe('bn');
            expect(wrapper.get('[data-testid="scene-animations-toggle"]').text()).toBe('নড়াচড়া থামানো');
            expect(wrapper.get('[data-testid="scene-position"]').text()).toBe('স্লাইড ১ / ৫');
        });

        it('shows no position for a scene of one slide', () => {
            const scene: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                slides: [
                    slideOf('a', { layers: [layer('x')], hotspots: [hotspot('h', 'Go', { jump: { end: true } })] }),
                ],
            };
            const wrapper = mountScene(scene);

            expect(wrapper.find('[data-testid="scene-position"]').exists()).toBe(false);
        });

        it('keeps one polite status region that is always present', () => {
            const wrapper = mountScene();
            const region = wrapper.get('[data-testid="scene-live"]');

            expect(region.attributes('role')).toBe('status');
            expect(region.attributes('aria-live')).toBe('polite');
            expect(region.classes()).toContain('sr-only');
        });
    });

    describe('the whole-slide "next slide" button of a slide with no jump (background)', () => {
        /**
         * What the converter makes of a quiz slide whose answers only show feedback: the whole-slide button first
         * (PowerPoint's click to advance), and a small answer tile (110 x 64 scene px) that shows a note.
         */
        function clickThrough(): Scene {
            return {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'q',
                slides: [
                    slideOf('q', {
                        alt: 'A question',
                        layers: [layer('note', { hidden: true, label: 'Try again' })],
                        hotspots: [
                            hotspot(SCENE_NEXT_HOTSPOT_KEY, 'Next slide', {
                                x: 0,
                                y: 0,
                                w: 1280,
                                h: 720,
                                jump: { rel: 'next' },
                            }),
                            hotspot('tile', 'Answer', {
                                x: 560,
                                y: 300,
                                w: 110,
                                h: 64,
                                steps: [{ at: 0, op: 'show', layer: 'note' }],
                            }),
                        ],
                    }),
                    slideOf('n', { alt: 'The next slide' }),
                ],
            };
        }

        /** A 360 px phone: the stage is 358 CSS px wide, so a scene pixel is 0.28 CSS px and the tile 31 x 18. */
        const PHONE = 358;
        const css = (scene: number) => (scene * PHONE) / 1280;

        it('is the first button in the document, a real button the keyboard reaches, with a class that says it is background', () => {
            const wrapper = mountScene(clickThrough());
            const buttons = stage(wrapper).findAll('button');

            expect(buttons.map((button) => button.attributes('data-hotspot'))).toEqual([
                SCENE_NEXT_HOTSPOT_KEY,
                'tile',
            ]);
            expect(buttons[0]!.classes()).toContain('scene__hotspot--background');
            expect(buttons[1]!.classes()).not.toContain('scene__hotspot--background');
            // still a focusable button (not disabled, no negative tab index, not hidden from a screen reader)
            expect(buttons[0]!.attributes('tabindex')).toBeUndefined();
            expect(buttons[0]!.attributes('disabled')).toBeUndefined();
            expect(buttons[0]!.attributes('aria-hidden')).toBeUndefined();
            expect(buttons[0]!.attributes('aria-label')).toBe('Next slide');
            (buttons[0]!.element as HTMLButtonElement).focus();
            expect(document.activeElement).toBe(buttons[0]!.element);
        });

        it('goes to the next slide with the keyboard (a click with no pointer), as it always did', async () => {
            const wrapper = mountScene(clickThrough());

            await spot(wrapper, 'Next slide').trigger('click');
            await flushPromises();

            expect(where(wrapper)).toBe('n');
        });

        it('gives a tap beside the small answer to that answer, and the slide stays', async () => {
            const wrapper = mountScene(clickThrough());
            fitStage(wrapper, PHONE);

            // 11 CSS px above the tile: outside its drawn box, inside its 44 px reach
            clickOf(stage(wrapper).element, { clientX: css(615), clientY: css(300) - 11 });
            await flushPromises();

            expect(where(wrapper)).toBe('q');
            expect(shown(wrapper, 'note')).toBe(true);
            // beside it on the left and below it, too (a 31 x 18 px tile is reached up to 44 px across)
            clickOf(stage(wrapper).element, { clientX: css(560) - 5, clientY: css(332) }); // the tile is 31 px wide: 6 px of reach each side
            clickOf(stage(wrapper).element, { clientX: css(615), clientY: css(364) + 11 });
            await flushPromises();
            expect(where(wrapper)).toBe('q');
        });

        it('goes to the next slide when the tap is nowhere near a real button', async () => {
            const wrapper = mountScene(clickThrough());
            fitStage(wrapper, PHONE);

            clickOf(stage(wrapper).element, { clientX: css(100), clientY: css(100) });
            await flushPromises();

            expect(where(wrapper)).toBe('n');
        });

        it('keeps a tap on the answer’s own box with the answer', async () => {
            const wrapper = mountScene(clickThrough());

            clickOf(spot(wrapper, 'Answer').element);
            await flushPromises();

            expect(where(wrapper)).toBe('q');
            expect(shown(wrapper, 'note')).toBe(true);
        });

        it('reads an answer grid in the upper half in rows, with the background button first', () => {
            const grid: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'q',
                slides: [
                    slideOf('q', {
                        layers: [layer('note', { hidden: true })],
                        hotspots: [
                            ...[
                                ['F', 700, 500],
                                ['E', 200, 500],
                                ['D', 700, 300],
                                ['C', 200, 300],
                                ['B', 700, 150],
                                ['A', 200, 150],
                            ].map(([name, x, y]) =>
                                hotspot(`k${String(name).toLowerCase()}`, String(name), {
                                    x: Number(x),
                                    y: Number(y),
                                    w: 200,
                                    h: 100,
                                    steps: [{ at: 0, op: 'show', layer: 'note' }],
                                }),
                            ),
                            hotspot(SCENE_NEXT_HOTSPOT_KEY, 'Next slide', {
                                x: 0,
                                y: 0,
                                w: 1280,
                                h: 720,
                                jump: { rel: 'next' },
                            }),
                        ],
                    }),
                    slideOf('n'),
                ],
            };
            const wrapper = mountScene(grid);

            expect(
                stage(wrapper)
                    .findAll('button')
                    .map((button) => button.attributes('aria-label')),
            ).toEqual(['Next slide', 'A', 'B', 'C', 'D', 'E', 'F']);
        });

        it('shows a mouse that a click anywhere advances, only on a slide that has the background button', () => {
            expect(stage(mountScene(clickThrough())).classes()).toContain('scene__stage--through');
            expect(stage(mountScene(robotScene())).classes()).not.toContain('scene__stage--through');
        });

        it('draws nothing of its own: no tint class, and the same position and size as any other button', () => {
            const wrapper = mountScene(clickThrough());
            const background = spot(wrapper, 'Next slide');

            expect(background.attributes('style')).toContain('left: 0%');
            expect(background.attributes('style')).toContain('width: 100%');
            expect(Number((background.element as HTMLElement).style.zIndex)).toBeLessThan(
                Number((spot(wrapper, 'Answer').element as HTMLElement).style.zIndex),
            );
        });
    });

    describe('a second tap right after a slide change', () => {
        /** Four slides, each with the same "Next" arrow in the same place, as many decks have. */
        function corridor(): Scene {
            const arrow = (key: string) =>
                hotspot(key, 'Next', { x: 1000, y: 600, w: 200, h: 80, jump: { rel: 'next' } });

            return {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                slides: [
                    slideOf('a', { hotspots: [arrow('n1')] }),
                    slideOf('b', { hotspots: [arrow('n2')] }),
                    slideOf('c', { hotspots: [arrow('n3')] }),
                    slideOf('d'),
                ],
            };
        }

        /** A finger or a mouse: a click with a click count of 1. */
        async function finger(wrapper: VueWrapper, name: string): Promise<void> {
            clickOf(spot(wrapper, name).element);
            await flushPromises();
        }

        it('is ignored when it comes 150 ms later, so the slide that was just reached is not skipped', async () => {
            const wrapper = mountScene(corridor());

            await finger(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
            vi.advanceTimersByTime(150);
            await finger(wrapper, 'Next');

            expect(where(wrapper)).toBe('b');
            expect(live(wrapper)).toBe('Slide 2 of 4');
        });

        it('works as soon as the settle time has passed: a deliberate second tap is never lost', async () => {
            const wrapper = mountScene(corridor());

            await finger(wrapper, 'Next');
            vi.advanceTimersByTime(SCENE_SETTLE_MS - 1);
            await finger(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');

            vi.advanceTimersByTime(1);
            await finger(wrapper, 'Next');
            expect(where(wrapper)).toBe('c');

            // and the settle starts again with each slide
            vi.advanceTimersByTime(100);
            await finger(wrapper, 'Next');
            expect(where(wrapper)).toBe('c');
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await finger(wrapper, 'Next');
            expect(where(wrapper)).toBe('d');
        });

        it('does not hold back the first tap on a scene that has just appeared', async () => {
            const wrapper = mountScene(corridor());

            await finger(wrapper, 'Next');

            expect(where(wrapper)).toBe('b');
        });

        it('is never held back when it comes from the keyboard or a screen reader (a click with no pointer)', async () => {
            const wrapper = mountScene(corridor());

            await finger(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
            await spot(wrapper, 'Next').trigger('click');
            await flushPromises();
            expect(where(wrapper)).toBe('c');
            await spot(wrapper, 'Next').trigger('click');
            await flushPromises();
            expect(where(wrapper)).toBe('d');
        });

        it('lets an answer’s feedback appear at once, but holds back the answer that would jump on', async () => {
            const wrapper = mountScene();

            await finger(wrapper, 'Start');
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await finger(wrapper, 'Start');
            expect(where(wrapper)).toBe('s3');

            // a wrong answer (steps only) answers at once; the right one (a jump) waits for the settle
            await finger(wrapper, '৭৬৮');
            expect(shown(wrapper, 'l15')).toBe(true);
            await finger(wrapper, '৭৭৮');
            expect(where(wrapper)).toBe('s3');

            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await finger(wrapper, '৭৭৮');
            expect(where(wrapper)).toBe('s4');
        });

        it('holds back a tap on the empty stage that would take the click-through slide on, too', async () => {
            const pages: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'p1',
                slides: ['p1', 'p2', 'p3'].map((key) =>
                    slideOf(key, {
                        hotspots: [
                            hotspot(SCENE_NEXT_HOTSPOT_KEY, 'Next slide', {
                                x: 0,
                                y: 0,
                                w: 1280,
                                h: 720,
                                jump: { rel: 'next' },
                            }),
                        ],
                    }),
                ),
            };
            const wrapper = mountScene(pages);
            fitStage(wrapper, 640);
            const tapStage = async () => {
                clickOf(stage(wrapper).element, { clientX: 320, clientY: 180 });
                await flushPromises();
            };

            await tapStage();
            expect(where(wrapper)).toBe('p2');
            vi.advanceTimersByTime(150);
            fitStage(wrapper, 640);
            await tapStage();
            expect(where(wrapper)).toBe('p2');

            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            fitStage(wrapper, 640);
            await tapStage();
            expect(where(wrapper)).toBe('p3');
        });

        it('keeps the note “the game ends here” when a tap that came too soon is ignored', async () => {
            const wrapper = mountScene(oneSlideScene());

            await finger(wrapper, 'Finish');
            expect(wrapper.find('[data-testid="scene-ended-here"]').exists()).toBe(true);

            vi.advanceTimersByTime(150);
            await finger(wrapper, 'Finish');
            expect(wrapper.find('[data-testid="scene-ended-here"]').exists()).toBe(true);
            expect(wrapper.emitted('continue')).toBeUndefined();
        });

        it('does not stop a lesson player from going on: a hotspot that ends the scene goes on at once in the player', async () => {
            const wrapper = mountScene(oneSlideScene(), { canContinue: true });

            await finger(wrapper, 'Finish');

            expect(wrapper.emitted('continue')).toHaveLength(1);
        });
    });

    describe('while the slide’s base picture is on its way', () => {
        const loading = (wrapper: VueWrapper) => wrapper.find('[data-testid="scene-loading"]');
        const base = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-base"]');

        beforeEach(() => {
            picturesAre('on their way');
        });

        it('shows no placeholder for a picture that arrives quickly, then a calm one after a moment', async () => {
            const wrapper = mountScene();

            expect(loading(wrapper).exists()).toBe(false);
            vi.advanceTimersByTime(199);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(false);

            vi.advanceTimersByTime(1);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(true);
        });

        it('says so in words, on the stage, as a busy status that is not announced, and keeps the buttons in the document', async () => {
            const wrapper = mountScene();
            vi.advanceTimersByTime(300);
            await flushPromises();
            const note = loading(wrapper);

            expect(note.text()).toBe('Loading the slide…');
            expect(note.attributes('role')).toBe('status');
            expect(note.attributes('aria-busy')).toBe('true');
            expect(note.attributes('lang')).toBe('en');
            expect(stage(wrapper).element.contains(note.element)).toBe(true);
            // the bar is decoration, and the buttons are still there, after the placeholder in the document
            expect(note.get('.scene__loading-bar').attributes('aria-hidden')).toBe('true');
            expect(stage(wrapper).findAll('button')).toHaveLength(1);
            // and the live region of the player is untouched by it
            expect(live(wrapper)).toBe('');
        });

        it('says it in Bangla for the Bangla interface', async () => {
            const wrapper = mountWithApp(SceneSlide, {
                locale: 'bn',
                props: { slide: sceneSlide(robotScene()) },
                attachTo: document.body,
            }).wrapper;
            vi.advanceTimersByTime(300);
            await flushPromises();

            expect(loading(wrapper).text()).toBe('স্লাইড আসছে…');
            expect(loading(wrapper).attributes('lang')).toBe('bn');
        });

        it('goes away when the picture has loaded, and does not come back', async () => {
            const wrapper = mountScene();
            vi.advanceTimersByTime(300);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(true);

            await base(wrapper).trigger('load');
            expect(loading(wrapper).exists()).toBe(false);

            vi.advanceTimersByTime(5000);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(false);
        });

        it('never shows when the picture loads before the moment is up', async () => {
            const wrapper = mountScene();

            vi.advanceTimersByTime(100);
            await base(wrapper).trigger('load');
            vi.advanceTimersByTime(5000);
            await flushPromises();

            expect(loading(wrapper).exists()).toBe(false);
            expect(vi.getTimerCount()).toBe(0);
        });

        it('goes away when the picture failed; a calm sentence and “Try again” take its place (P3-4)', async () => {
            const wrapper = mountScene();
            vi.advanceTimersByTime(300);
            await flushPromises();

            await base(wrapper).trigger('error');

            expect(loading(wrapper).exists()).toBe(false);
            expect(stage(wrapper).text()).toBe('The slide did not arrive.Try again');
            expect(wrapper.find('[data-testid="scene-notice"]').exists()).toBe(false);
            expect(wrapper.find('.scene__notice').exists()).toBe(false);
            // the tap areas and the rest of the player carry on, after "Try again" in the document
            expect(stage(wrapper).findAll('button')).toHaveLength(2);
        });

        it('starts again on the next slide, whose own picture is still on its way', async () => {
            const wrapper = mountScene();
            await base(wrapper).trigger('load');
            await tap(wrapper, 'Start');
            expect(where(wrapper)).toBe('s2');
            expect(loading(wrapper).exists()).toBe(false);

            vi.advanceTimersByTime(300);
            await flushPromises();

            expect(loading(wrapper).exists()).toBe(true);
            await base(wrapper).trigger('load');
            expect(loading(wrapper).exists()).toBe(false);
        });

        it('gives the next slide its own moment: a jump at 150 ms shows no placeholder for it at 200 ms', async () => {
            const wrapper = mountScene();
            vi.advanceTimersByTime(150);
            await tap(wrapper, 'Start');
            expect(where(wrapper)).toBe('s2');

            // 200 ms after the first slide appeared is only 50 ms after the second: the old moment is not the new one
            vi.advanceTimersByTime(50);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(false);
            vi.advanceTimersByTime(149);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(false);

            vi.advanceTimersByTime(1);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(true);
        });

        it('is not cleared by a picture of the slide that was left behind finishing late', async () => {
            const wrapper = mountScene();
            const old = base(wrapper).element;
            await tap(wrapper, 'Start');
            vi.advanceTimersByTime(300);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(true);

            old.dispatchEvent(new Event('load'));
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(true);

            old.dispatchEvent(new Event('error'));
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(true);

            await base(wrapper).trigger('load');
            expect(loading(wrapper).exists()).toBe(false);
        });

        it('does not show for a picture the browser already holds (complete before any load event)', async () => {
            const complete = Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, 'complete');
            const width = Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, 'naturalWidth');
            Object.defineProperty(HTMLImageElement.prototype, 'complete', { configurable: true, get: () => true });
            Object.defineProperty(HTMLImageElement.prototype, 'naturalWidth', { configurable: true, get: () => 1280 });

            try {
                const wrapper = mountScene();
                vi.advanceTimersByTime(2000);
                await flushPromises();
                expect(loading(wrapper).exists()).toBe(false);

                // and for the next slide's picture, held too
                await tap(wrapper, 'Start');
                vi.advanceTimersByTime(2000);
                await flushPromises();
                expect(loading(wrapper).exists()).toBe(false);
            } finally {
                if (complete !== undefined) {
                    Object.defineProperty(HTMLImageElement.prototype, 'complete', complete);
                } else {
                    Reflect.deleteProperty(HTMLImageElement.prototype, 'complete');
                }

                if (width !== undefined) {
                    Object.defineProperty(HTMLImageElement.prototype, 'naturalWidth', width);
                } else {
                    Reflect.deleteProperty(HTMLImageElement.prototype, 'naturalWidth');
                }
            }
        });

        it('lets go of its timer when the game goes away', () => {
            const wrapper = mountScene();
            expect(vi.getTimerCount()).toBeGreaterThan(0);

            wrapper.unmount();

            expect(vi.getTimerCount()).toBe(0);
        });
    });

    describe('a finger waits for the slide’s picture (P3-1)', () => {
        const base = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-base"]');
        const picture = (wrapper: VueWrapper) => stage(wrapper).attributes('data-picture');

        /** Four slides with the same "Next" arrow in the same place, as many decks have. */
        function arrows(): Scene {
            const arrow = (key: string) =>
                hotspot(key, 'Next', { x: 1000, y: 600, w: 200, h: 80, jump: { rel: 'next' } });

            return {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                slides: [
                    slideOf('a', { hotspots: [arrow('n1')] }),
                    slideOf('b', { hotspots: [arrow('n2')] }),
                    slideOf('c', { hotspots: [arrow('n3')] }),
                    slideOf('d'),
                ],
            };
        }

        /** A finger or a mouse (a click count of 1). */
        async function press(wrapper: VueWrapper, name: string): Promise<void> {
            clickOf(spot(wrapper, name).element);
            await flushPromises();
        }

        /** The picture of the slide on show arrives. */
        async function arrive(wrapper: VueWrapper): Promise<void> {
            await base(wrapper).trigger('load');
            await flushPromises();
        }

        beforeEach(() => {
            picturesAre('on their way');
        });

        it('ignores a finger on a button that jumps from the first moment, also before the placeholder shows', async () => {
            const wrapper = mountScene(arrows());
            expect(picture(wrapper)).toBe('loading');

            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('a');

            vi.advanceTimersByTime(5000);
            await flushPromises();
            expect(wrapper.find('[data-testid="scene-loading"]').exists()).toBe(true);
            await press(wrapper, 'Next');
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('a');
        });

        it('ignores a finger on the empty stage that would take a click-through slide on', async () => {
            const pages: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'p1',
                slides: ['p1', 'p2'].map((key) =>
                    slideOf(key, {
                        hotspots: [
                            hotspot(SCENE_NEXT_HOTSPOT_KEY, 'Next slide', {
                                x: 0,
                                y: 0,
                                w: 1280,
                                h: 720,
                                jump: { rel: 'next' },
                            }),
                        ],
                    }),
                ),
            };
            const wrapper = mountScene(pages);
            fitStage(wrapper, 640);

            clickOf(stage(wrapper).element, { clientX: 320, clientY: 180 });
            await flushPromises();
            expect(where(wrapper)).toBe('p1');

            await arrive(wrapper);
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            fitStage(wrapper, 640);
            clickOf(stage(wrapper).element, { clientX: 320, clientY: 180 });
            await flushPromises();
            expect(where(wrapper)).toBe('p2');
        });

        it('holds a button that only shows an answer’s feedback too: the child cannot see what it touches', async () => {
            const wrapper = mountScene();
            // the keyboard goes through the first two slides (not held), the picture of the question is still coming
            await tap(wrapper, 'Start');
            await tap(wrapper, 'Start');
            expect(where(wrapper)).toBe('s3');

            await press(wrapper, '৭৬৮');
            expect(shown(wrapper, 'l15')).toBe(false);
            expect(live(wrapper)).not.toContain('আবার');

            // it arrives: a button that only shows feedback answers at once, with no settle time
            await arrive(wrapper);
            await press(wrapper, '৭৬৮');
            expect(shown(wrapper, 'l15')).toBe(true);
        });

        it('lets the keyboard and a screen reader through at once (a click with no pointer)', async () => {
            const wrapper = mountScene(arrows());

            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('c');
            expect(picture(wrapper)).toBe('loading');
        });

        it('runs nothing and sends nothing for a tap it ignores: the scene is not left, no note is set', async () => {
            const wrapper = mountScene(oneSlideScene(), { canContinue: true });

            await press(wrapper, 'Finish');

            expect(wrapper.emitted('continue')).toBeUndefined();
            expect(wrapper.find('[data-testid="scene-ended-here"]').exists()).toBe(false);

            await arrive(wrapper);
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await press(wrapper, 'Finish');
            expect(wrapper.emitted('continue')).toHaveLength(1);
        });

        it('starts the settle time when the picture arrives: a tap aimed at the slide before cannot hit this one', async () => {
            const wrapper = mountScene(arrows());
            vi.advanceTimersByTime(5000);
            await flushPromises();

            await arrive(wrapper);
            expect(picture(wrapper)).toBe('loaded');
            // the very moment it appears, and until the settle time has passed, a finger jumps nowhere
            await press(wrapper, 'Next');
            vi.advanceTimersByTime(SCENE_SETTLE_MS - 1);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('a');

            vi.advanceTimersByTime(1);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
        });

        it.each([0, 100, 199])(
            'starts the settle time for a picture that arrives by event at %i ms, before any placeholder was shown',
            async (ms) => {
                const wrapper = mountScene(arrows());
                vi.advanceTimersByTime(ms);
                await flushPromises();
                expect(wrapper.find('[data-testid="scene-loading"]').exists()).toBe(false);

                await arrive(wrapper);
                expect(picture(wrapper)).toBe('loaded');
                await press(wrapper, 'Next');
                expect(where(wrapper)).toBe('a');
                vi.advanceTimersByTime(SCENE_SETTLE_MS - 1);
                await press(wrapper, 'Next');
                expect(where(wrapper)).toBe('a');

                vi.advanceTimersByTime(1);
                await press(wrapper, 'Next');
                expect(where(wrapper)).toBe('b');
            },
        );

        it('keeps the “game ends here” note when a finger tap is ignored while the picture is on its way', async () => {
            const wrapper = mountScene(oneSlideScene());

            // the keyboard ends the game: the scene starts again and says so; the first slide's picture is on its way
            await tap(wrapper, 'Finish');
            expect(wrapper.find('[data-testid="scene-ended-here"]').exists()).toBe(true);
            expect(picture(wrapper)).toBe('loading');

            await press(wrapper, 'Finish');

            expect(wrapper.find('[data-testid="scene-ended-here"]').exists()).toBe(true);
        });

        it('starts it again for the next slide, whose picture is slow too, from its arrival and not from the jump', async () => {
            const wrapper = mountScene(arrows());
            await arrive(wrapper);
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
            expect(picture(wrapper)).toBe('loading');

            // long after the jump's own settle time, the picture is still on its way: still nothing
            vi.advanceTimersByTime(3000);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');

            await arrive(wrapper);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('c');
        });

        it('does not hold a picture the browser already holds, and its late load event starts no settle time', async () => {
            picturesAre('held');
            const wrapper = mountScene(arrows());
            await flushPromises();
            expect(picture(wrapper)).toBe('loaded');

            // the load event of a picture that was already here comes after the first tap is possible
            await base(wrapper).trigger('load');
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
            expect(picture(wrapper)).toBe('loaded');

            // after a jump only the jump's own settle time holds; the late load event adds nothing
            await base(wrapper).trigger('load');
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('c');
        });

        it('leaves Pause animations, Full screen and Continue to a finger while the picture is on its way', async () => {
            const wrapper = mountScene(arrows(), { canContinue: true });

            clickOf(toggle(wrapper).element);
            await flushPromises();
            expect(toggle(wrapper).attributes('aria-pressed')).toBe('true');

            clickOf(wrapper.get('[data-testid="scene-fullscreen"]').element);
            await flushPromises();
            expect(wrapper.get('[data-testid="scene-slide"]').attributes('data-full')).toBeDefined();

            clickOf(wrapper.get('[data-testid="slide-continue"]').element);
            await flushPromises();
            expect(wrapper.find('[data-testid="scene-leave"]').exists()).toBe(true);
        });
    });

    describe('a base picture that did not come (P3-4)', () => {
        const base = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-base"]');
        const failed = (wrapper: VueWrapper) => wrapper.find('[data-testid="scene-failed"]');
        const retry = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-retry"]');
        const picture = (wrapper: VueWrapper) => stage(wrapper).attributes('data-picture');
        const loading = (wrapper: VueWrapper) => wrapper.find('[data-testid="scene-loading"]');

        function arrows(): Scene {
            const arrow = (key: string) =>
                hotspot(key, 'Next', { x: 1000, y: 600, w: 200, h: 80, jump: { rel: 'next' } });

            return {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                slides: [
                    slideOf('a', { hotspots: [arrow('n1')] }),
                    slideOf('b', { hotspots: [arrow('n2')] }),
                    slideOf('c'),
                ],
            };
        }

        async function lose(wrapper: VueWrapper): Promise<void> {
            await base(wrapper).trigger('error');
            await flushPromises();
        }

        async function press(wrapper: VueWrapper, name: string): Promise<void> {
            clickOf(spot(wrapper, name).element);
            await flushPromises();
        }

        beforeEach(() => {
            picturesAre('on their way');
        });

        it('says so in a short calm sentence and offers Try again, in the interface language', async () => {
            const wrapper = mountScene(arrows());
            await lose(wrapper);

            expect(picture(wrapper)).toBe('failed');
            expect(failed(wrapper).text()).toContain('The slide did not arrive.');
            expect(retry(wrapper).text()).toBe('Try again');
            expect(failed(wrapper).attributes('lang')).toBe('en');
            expect(stage(wrapper).element.contains(failed(wrapper).element)).toBe(true);
            expect(loading(wrapper).exists()).toBe(false);
            // it is a real button, named by its words, and the sentence is not a notice or a status of its own
            expect(retry(wrapper).element.tagName).toBe('BUTTON');
            expect(retry(wrapper).attributes('type')).toBe('button');
            expect(failed(wrapper).attributes('role')).toBeUndefined();
        });

        it('says it in Bangla for the Bangla interface, spelled চেষ্টা', async () => {
            const wrapper = mountWithApp(SceneSlide, {
                locale: 'bn',
                props: { slide: sceneSlide(arrows()) },
                attachTo: document.body,
            }).wrapper;
            await lose(wrapper);

            expect(failed(wrapper).text()).toContain('স্লাইডটা আসতে পারেনি।');
            expect(retry(wrapper).text()).toBe('আবার চেষ্টা করো');
            expect(failed(wrapper).attributes('lang')).toBe('bn');
        });

        it('comes before the tap areas in the document, so the keyboard reaches Try again first', async () => {
            const wrapper = mountScene(arrows());
            await lose(wrapper);

            const order = stage(wrapper)
                .findAll('button')
                .map((button) => button.attributes('data-testid') ?? button.attributes('data-hotspot'));

            expect(order).toEqual(['scene-retry', 'n1']);
        });

        it('announces the loss once, politely, in the interface language, and not for a second error event', async () => {
            const wrapper = mountScene(arrows());
            expect(live(wrapper)).toBe('');

            // two error events in one breath: told once
            base(wrapper).element.dispatchEvent(new Event('error'));
            base(wrapper).element.dispatchEvent(new Event('error'));
            await flushPromises();

            expect(live(wrapper)).toBe('The slide did not arrive.');
            const region = wrapper.get('[data-testid="scene-live"]');
            expect(region.attributes('aria-live')).toBe('polite');
            expect(region.findAll('span')).toHaveLength(1);
            expect(region.get('span').attributes('lang')).toBe('en');
            // the sentence on the stage is not a second live region
            expect(failed(wrapper).find('[role="status"], [aria-live]').exists()).toBe(false);
        });

        it('is told again when it is lost again after another try, once each time', async () => {
            const wrapper = mountScene(arrows());
            await lose(wrapper);
            expect(live(wrapper)).toBe('The slide did not arrive.');

            await retry(wrapper).trigger('click');
            await flushPromises();
            expect(live(wrapper)).toBe('The slide did not arrive.');
            await lose(wrapper);

            expect(picture(wrapper)).toBe('failed');
            expect(wrapper.get('[data-testid="scene-live"]').findAll('span')).toHaveLength(1);
            expect(live(wrapper)).toBe('The slide did not arrive.');
        });

        it('makes the tap areas and the stage ignore a finger; the handler still takes a click with no pointer (the inert attribute keeps the keyboard off them, P4-2)', async () => {
            const wrapper = mountScene(arrows());
            await lose(wrapper);

            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('a');

            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
        });

        it('makes a tap on the empty stage inert too, whatever it would reach', async () => {
            const pages: Scene = {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'p1',
                slides: ['p1', 'p2'].map((key) =>
                    slideOf(key, {
                        hotspots: [
                            hotspot(SCENE_NEXT_HOTSPOT_KEY, 'Next slide', {
                                x: 0,
                                y: 0,
                                w: 1280,
                                h: 720,
                                jump: { rel: 'next' },
                            }),
                        ],
                    }),
                ),
            };
            const wrapper = mountScene(pages);
            await lose(wrapper);
            fitStage(wrapper, 640);

            clickOf(stage(wrapper).element, { clientX: 320, clientY: 180 });
            await flushPromises();

            expect(where(wrapper)).toBe('p1');
        });

        it('leaves Pause animations, Full screen and Continue to a finger', async () => {
            const wrapper = mountScene(arrows(), { canContinue: true });
            await lose(wrapper);

            clickOf(toggle(wrapper).element);
            await flushPromises();
            expect(toggle(wrapper).attributes('aria-pressed')).toBe('true');

            clickOf(wrapper.get('[data-testid="scene-fullscreen"]').element);
            await flushPromises();
            expect(wrapper.get('[data-testid="scene-slide"]').attributes('data-full')).toBeDefined();

            clickOf(wrapper.get('[data-testid="slide-continue"]').element);
            await flushPromises();
            expect(wrapper.find('[data-testid="scene-leave"]').exists()).toBe(true);
        });

        it('asks for the picture again on Try again: a new image, the placeholder again, and the focus stays on the slide', async () => {
            const wrapper = mountScene(arrows());
            vi.advanceTimersByTime(300);
            await lose(wrapper);
            const lost = base(wrapper).element;
            const source = lost.getAttribute('src');
            expect(source).not.toContain('?');
            (retry(wrapper).element as HTMLElement).focus();
            expect(document.activeElement).toBe(retry(wrapper).element);

            clickOf(retry(wrapper).element);
            await flushPromises();

            expect(failed(wrapper).exists()).toBe(false);
            expect(picture(wrapper)).toBe('loading');
            expect(base(wrapper).element).not.toBe(lost);
            // the same picture under a new address, so a browser cannot join it to a request that still hangs
            expect(base(wrapper).element.getAttribute('src')).toBe(`${source}?try=1`);
            expect(document.activeElement).toBe(stage(wrapper).element);

            // the placeholder shows again after a moment, as for any picture that is slow
            expect(loading(wrapper).exists()).toBe(false);
            vi.advanceTimersByTime(200);
            await flushPromises();
            expect(loading(wrapper).exists()).toBe(true);
        });

        it('plays on as a slide that arrived when the picture comes after a try, with the settle time from then', async () => {
            const wrapper = mountScene(arrows());
            await lose(wrapper);
            await retry(wrapper).trigger('click');
            await flushPromises();
            vi.advanceTimersByTime(2000);

            await base(wrapper).trigger('load');
            await flushPromises();
            expect(picture(wrapper)).toBe('loaded');
            expect(failed(wrapper).exists()).toBe(false);
            expect(loading(wrapper).exists()).toBe(false);

            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('a');
            vi.advanceTimersByTime(SCENE_SETTLE_MS);
            await press(wrapper, 'Next');
            expect(where(wrapper)).toBe('b');
        });

        it('takes a picture the browser already holds after a try without a placeholder', async () => {
            const wrapper = mountScene(arrows());
            await lose(wrapper);

            picturesAre('held');
            await retry(wrapper).trigger('click');
            await flushPromises();
            vi.advanceTimersByTime(2000);
            await flushPromises();

            expect(picture(wrapper)).toBe('loaded');
            expect(loading(wrapper).exists()).toBe(false);
            expect(failed(wrapper).exists()).toBe(false);
        });

        it('keeps the layers and the rest of the slide as they were, and the next slide starts afresh', async () => {
            const wrapper = mountScene();
            await lose(wrapper);

            expect(stage(wrapper).findAll('img.scene__layer').length).toBeGreaterThan(0);
            expect(where(wrapper)).toBe('s1');

            await tap(wrapper, 'Start');
            expect(where(wrapper)).toBe('s2');
            expect(failed(wrapper).exists()).toBe(false);
            expect(picture(wrapper)).toBe('loading');
        });

        it('lets go of its timers when the game goes away', async () => {
            const wrapper = mountScene(arrows());
            await lose(wrapper);

            wrapper.unmount();

            expect(vi.getTimerCount()).toBe(0);
        });
    });

    describe('a base picture that never answers, and the tap areas under the note (round 4)', () => {
        const base = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-base"]');
        const failed = (wrapper: VueWrapper) => wrapper.find('[data-testid="scene-failed"]');
        const retry = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-retry"]');
        const picture = (wrapper: VueWrapper) => stage(wrapper).attributes('data-picture');
        const loading = (wrapper: VueWrapper) => wrapper.find('[data-testid="scene-loading"]');
        const region = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-live"]');
        /** Whether each tap area of the slide on show carries the `inert` attribute. */
        const inerts = (wrapper: VueWrapper) =>
            stage(wrapper)
                .findAll('[data-hotspot]')
                .map((button) => button.attributes('inert') !== undefined);

        /** Three slides with the same "Next" arrow in the same place. */
        function arrows(): Scene {
            const arrow = (key: string) =>
                hotspot(key, 'Next', { x: 1000, y: 600, w: 200, h: 80, jump: { rel: 'next' } });

            return {
                v: 1,
                size: { w: 1280, h: 720 },
                start: 'a',
                slides: [
                    slideOf('a', { hotspots: [arrow('n1')] }),
                    slideOf('b', { hotspots: [arrow('n2')] }),
                    slideOf('c'),
                ],
            };
        }

        /** A finger or a mouse (a click count of 1). */
        async function press(wrapper: VueWrapper, name: string): Promise<void> {
            clickOf(spot(wrapper, name).element);
            await flushPromises();
        }

        /** Time passes with the picture still on its way. */
        async function wait(ms: number): Promise<void> {
            vi.advanceTimersByTime(ms);
            await flushPromises();
        }

        beforeEach(() => {
            picturesAre('on their way');
        });

        describe('stalled (P4-1)', () => {
            it('is called lost at 10 000 ms and not a millisecond before, on the same image, with the same note', async () => {
                expect(SCENE_PICTURE_STALL_MS).toBe(10_000);
                const wrapper = mountScene(arrows());
                const image = base(wrapper).element;

                await wait(SCENE_PICTURE_STALL_MS - 1);
                expect(picture(wrapper)).toBe('loading');
                expect(failed(wrapper).exists()).toBe(false);
                expect(loading(wrapper).exists()).toBe(true);

                await wait(1);
                expect(picture(wrapper)).toBe('failed');
                expect(failed(wrapper).text()).toContain('The slide did not arrive.');
                expect(retry(wrapper).text()).toBe('Try again');
                expect(failed(wrapper).attributes('lang')).toBe('en');
                expect(loading(wrapper).exists()).toBe(false);
                // the request is left running: it is still the very same <img>
                expect(base(wrapper).element).toBe(image);
            });

            it('says so once, politely, and not again for an error event that follows the same stall', async () => {
                const wrapper = mountScene(arrows());
                expect(live(wrapper)).toBe('');

                await wait(SCENE_PICTURE_STALL_MS);
                expect(live(wrapper)).toBe('The slide did not arrive.');
                expect(region(wrapper).attributes('aria-live')).toBe('polite');
                expect(region(wrapper).get('span').attributes('lang')).toBe('en');
                const told = region(wrapper).get('span').element;

                base(wrapper).element.dispatchEvent(new Event('error'));
                await wait(20_000);

                expect(picture(wrapper)).toBe('failed');
                expect(region(wrapper).findAll('span')).toHaveLength(1);
                // a second announcement would be a new element: the region is emptied before it says anything
                expect(region(wrapper).get('span').element).toBe(told);
            });

            it('gives a picture that arrives late the slide back, without ever asking for it again', async () => {
                const wrapper = mountScene(arrows());
                const image = base(wrapper).element;

                // a slow 3G download: still coming after 25 s
                await wait(25_000);
                expect(picture(wrapper)).toBe('failed');
                await press(wrapper, 'Next');
                expect(where(wrapper)).toBe('a');
                expect(base(wrapper).element).toBe(image);

                image.dispatchEvent(new Event('load'));
                await flushPromises();

                expect(picture(wrapper)).toBe('loaded');
                expect(failed(wrapper).exists()).toBe(false);
                expect(loading(wrapper).exists()).toBe(false);
                expect(base(wrapper).element).toBe(image);
                expect(vi.getTimerCount()).toBe(0);
                expect(inerts(wrapper)).toEqual([false]);

                // the settle time starts from its arrival, as for any picture that arrives
                await press(wrapper, 'Next');
                expect(where(wrapper)).toBe('a');
                vi.advanceTimersByTime(SCENE_SETTLE_MS - 1);
                await press(wrapper, 'Next');
                expect(where(wrapper)).toBe('a');
                vi.advanceTimersByTime(1);
                await press(wrapper, 'Next');
                expect(where(wrapper)).toBe('b');
            });

            it('asks again only when Try again is pressed: a new image, and the old image’s late load counts for nothing', async () => {
                const wrapper = mountScene(arrows());
                const first = base(wrapper).element;
                await wait(SCENE_PICTURE_STALL_MS);
                const told = region(wrapper).get('span').element;
                expect(base(wrapper).element).toBe(first);

                await retry(wrapper).trigger('click');
                await flushPromises();
                const second = base(wrapper).element;
                expect(second).not.toBe(first);
                expect(picture(wrapper)).toBe('loading');
                expect(failed(wrapper).exists()).toBe(false);

                // the first request finishes after all: it belongs to an image that is gone
                first.dispatchEvent(new Event('load'));
                await flushPromises();
                expect(picture(wrapper)).toBe('loading');

                // the limit runs from the new try, and a second loss is told again
                await wait(SCENE_PICTURE_STALL_MS - 1);
                expect(picture(wrapper)).toBe('loading');
                await wait(1);
                expect(picture(wrapper)).toBe('failed');
                expect(base(wrapper).element).toBe(second);
                expect(live(wrapper)).toBe('The slide did not arrive.');
                expect(region(wrapper).get('span').element).not.toBe(told);
            });

            it('asks under a new address on every try, so a browser cannot join it to a request that still hangs', async () => {
                const wrapper = mountScene(arrows());
                const first = base(wrapper).element;
                const address = first.getAttribute('src');
                expect(address).toBeTruthy();
                expect(address).not.toContain('?');
                await wait(SCENE_PICTURE_STALL_MS);

                await retry(wrapper).trigger('click');
                await flushPromises();
                expect(base(wrapper).element).not.toBe(first);
                expect(base(wrapper).element.getAttribute('src')).toBe(`${address}?try=1`);
                expect(picture(wrapper)).toBe('loading');

                await wait(SCENE_PICTURE_STALL_MS);
                await retry(wrapper).trigger('click');
                await flushPromises();
                expect(base(wrapper).element.getAttribute('src')).toBe(`${address}?try=2`);
            });

            it('gives the next slide its own plain address after a try, and layers and look-ahead pictures never get one', async () => {
                const wrapper = mountScene(arrows());
                await wait(SCENE_PICTURE_STALL_MS);
                await retry(wrapper).trigger('click');
                await flushPromises();
                expect(base(wrapper).element.getAttribute('src')).toContain('?try=1');
                const lookAhead = wrapper.findAll('img.slide-lookahead').map((image) => image.attributes('src'));
                expect(lookAhead.length).toBeGreaterThan(0);
                expect(lookAhead.every((source) => !source?.includes('?'))).toBe(true);

                base(wrapper).element.dispatchEvent(new Event('load'));
                await flushPromises();
                vi.advanceTimersByTime(SCENE_SETTLE_MS);
                await tap(wrapper, 'Next');
                expect(where(wrapper)).toBe('b');
                expect(base(wrapper).element.getAttribute('src')).not.toContain('?');
            });

            it('takes a late arrival of the first try after another try for nothing, and the picture of the new one for the slide', async () => {
                const wrapper = mountScene(arrows());
                const first = base(wrapper).element;
                await wait(SCENE_PICTURE_STALL_MS);

                await retry(wrapper).trigger('click');
                await flushPromises();
                const second = base(wrapper).element;
                first.dispatchEvent(new Event('load'));
                await flushPromises();
                expect(picture(wrapper)).toBe('loading');

                second.dispatchEvent(new Event('load'));
                await flushPromises();
                expect(picture(wrapper)).toBe('loaded');
                expect(vi.getTimerCount()).toBe(0);
            });

            it('counts the limit from the latest try: an error at 3 s, then Try again, leaves the first limit no say', async () => {
                const wrapper = mountScene(arrows());
                await wait(3000);
                base(wrapper).element.dispatchEvent(new Event('error'));
                await flushPromises();
                expect(picture(wrapper)).toBe('failed');
                // the error ended the wait: nothing is left running
                expect(vi.getTimerCount()).toBe(0);

                await retry(wrapper).trigger('click');
                await flushPromises();
                // the placeholder's delay and the limit, nothing older
                expect(vi.getTimerCount()).toBe(2);

                // 10 s after the first slide appeared is only 7 s after the try
                await wait(SCENE_PICTURE_STALL_MS - 1);
                expect(picture(wrapper)).toBe('loading');
                await wait(1);
                expect(picture(wrapper)).toBe('failed');
            });

            it('gives the next slide its own 10 s: a jump at 5 s is not judged by the first slide’s limit', async () => {
                const wrapper = mountScene(arrows());
                await wait(5000);
                await tap(wrapper, 'Next');
                expect(where(wrapper)).toBe('b');

                // 10 s after the first slide appeared
                await wait(5000);
                expect(picture(wrapper)).toBe('loading');
                expect(failed(wrapper).exists()).toBe(false);
                await wait(SCENE_PICTURE_STALL_MS - 5000 - 1);
                expect(picture(wrapper)).toBe('loading');

                await wait(1);
                expect(picture(wrapper)).toBe('failed');
            });

            it('never calls a picture lost that arrived in time, and leaves no timer behind', async () => {
                const wrapper = mountScene(arrows());
                await wait(SCENE_PICTURE_STALL_MS - 1000);
                await base(wrapper).trigger('load');
                expect(picture(wrapper)).toBe('loaded');
                expect(vi.getTimerCount()).toBe(0);

                await wait(60_000);
                expect(picture(wrapper)).toBe('loaded');
                expect(failed(wrapper).exists()).toBe(false);
                expect(live(wrapper)).toBe('');
            });

            it('starts no timer for a picture the browser already holds, here or after a jump', async () => {
                picturesAre('held');
                const wrapper = mountScene(arrows());
                await flushPromises();
                expect(picture(wrapper)).toBe('loaded');
                expect(vi.getTimerCount()).toBe(0);

                await tap(wrapper, 'Next');
                expect(where(wrapper)).toBe('b');
                expect(picture(wrapper)).toBe('loaded');
                expect(vi.getTimerCount()).toBe(0);

                await wait(SCENE_PICTURE_STALL_MS * 3);
                expect(picture(wrapper)).toBe('loaded');
                expect(failed(wrapper).exists()).toBe(false);
                expect(live(wrapper)).not.toContain('did not arrive');
            });

            it('starts no timer for a picture the browser holds by the time of the next try', async () => {
                const wrapper = mountScene(arrows());
                base(wrapper).element.dispatchEvent(new Event('error'));
                await flushPromises();
                expect(picture(wrapper)).toBe('failed');

                picturesAre('held');
                await retry(wrapper).trigger('click');
                await flushPromises();

                expect(picture(wrapper)).toBe('loaded');
                expect(vi.getTimerCount()).toBe(0);
                await wait(SCENE_PICTURE_STALL_MS * 3);
                expect(picture(wrapper)).toBe('loaded');
            });

            it('leaves no timer behind when the game goes away while the picture is on its way', async () => {
                const wrapper = mountScene(arrows());
                await wait(1000);
                expect(vi.getTimerCount()).toBeGreaterThan(0);

                wrapper.unmount();
                expect(vi.getTimerCount()).toBe(0);

                vi.advanceTimersByTime(60_000);
                expect(vi.getTimerCount()).toBe(0);
            });
        });

        describe('the tap areas under the note (P4-2)', () => {
            /** The robot game on its question slide, whose answer buttons only show feedback. */
            async function onTheQuestion(): Promise<VueWrapper> {
                const wrapper = mountScene(robotScene(), { canContinue: true });
                await toQuestion(wrapper);
                expect(where(wrapper)).toBe('s3');

                return wrapper;
            }

            it('are inert only while the picture is lost: not on its way, not once it has arrived', async () => {
                const wrapper = mountScene(arrows());
                expect(picture(wrapper)).toBe('loading');
                expect(inerts(wrapper)).toEqual([false]);

                base(wrapper).element.dispatchEvent(new Event('error'));
                await flushPromises();
                expect(inerts(wrapper)).toEqual([true]);

                await retry(wrapper).trigger('click');
                await flushPromises();
                expect(picture(wrapper)).toBe('loading');
                expect(inerts(wrapper)).toEqual([false]);

                await base(wrapper).trigger('load');
                expect(picture(wrapper)).toBe('loaded');
                expect(inerts(wrapper)).toEqual([false]);
            });

            it('are inert when the picture has stalled, and reachable again when it arrives late', async () => {
                const wrapper = mountScene(arrows());
                await wait(SCENE_PICTURE_STALL_MS - 1);
                expect(inerts(wrapper)).toEqual([false]);

                await wait(1);
                expect(picture(wrapper)).toBe('failed');
                expect(inerts(wrapper)).toEqual([true]);

                await base(wrapper).trigger('load');
                expect(inerts(wrapper)).toEqual([false]);
            });

            it('are all inert on a slide with the converter’s whole-slide “next” button too (it is first in Tab order)', async () => {
                const quiz: Scene = {
                    v: 1,
                    size: { w: 1280, h: 720 },
                    start: 'q',
                    slides: [
                        slideOf('q', {
                            layers: [layer('note', { hidden: true, label: 'Try again' })],
                            hotspots: [
                                hotspot(SCENE_NEXT_HOTSPOT_KEY, 'Next slide', {
                                    x: 0,
                                    y: 0,
                                    w: 1280,
                                    h: 720,
                                    jump: { rel: 'next' },
                                }),
                                hotspot('tile', 'Answer', {
                                    x: 560,
                                    y: 300,
                                    w: 110,
                                    h: 64,
                                    steps: [{ at: 0, op: 'show', layer: 'note' }],
                                }),
                            ],
                        }),
                        slideOf('n'),
                    ],
                };
                const wrapper = mountScene(quiz, { canContinue: true });
                expect(inerts(wrapper)).toEqual([false, false]);

                await wait(SCENE_PICTURE_STALL_MS);

                expect(inerts(wrapper)).toEqual([true, true]);
                expect(tabStops(wrapper)).toEqual([
                    'scene-retry',
                    'scene-animations-toggle',
                    'scene-fullscreen',
                    'slide-continue',
                    'summary',
                ]);
            });

            it('are all inert, the steps-only answer buttons too, and all of them again after the retry', async () => {
                const wrapper = await onTheQuestion();
                expect(inerts(wrapper)).toEqual([false, false, false]);

                await wait(SCENE_PICTURE_STALL_MS);
                expect(inerts(wrapper)).toEqual([true, true, true]);

                await retry(wrapper).trigger('click');
                await flushPromises();
                expect(inerts(wrapper)).toEqual([false, false, false]);
            });

            it('leave the answer buttons and the controls alone while the picture is only on its way', async () => {
                const wrapper = await onTheQuestion();
                await wait(SCENE_PICTURE_STALL_MS - 1);

                expect(inerts(wrapper)).toEqual([false, false, false]);
                // the keyboard shows an answer's feedback at once, as before
                await tap(wrapper, '৭৬৮');
                expect(shown(wrapper, 'l15')).toBe(true);
                expect(wrapper.get('[data-testid="scene-tools"]').element.closest('[inert]')).toBeNull();
            });

            it('keep Tab on Try again and then the player’s controls, never on a button under the note', async () => {
                const wrapper = mountScene(arrows(), { canContinue: true });
                const controls = ['scene-animations-toggle', 'scene-fullscreen', 'slide-continue', 'summary'];

                // on its way: the tap area first, then the controls
                expect(tabStops(wrapper)).toEqual(['n1', ...controls]);

                await wait(SCENE_PICTURE_STALL_MS);
                expect(picture(wrapper)).toBe('failed');
                expect(tabStops(wrapper)).toEqual(['scene-retry', ...controls]);
                expect(tabStops(wrapper)).not.toContain('n1');

                // Try again and the controls are not inside anything inert
                for (const id of ['scene-retry', 'scene-animations-toggle', 'scene-fullscreen', 'slide-continue']) {
                    expect(wrapper.get(`[data-testid="${id}"]`).element.closest('[inert], [hidden]')).toBeNull();
                }

                // the picture arrives: the tap area is back in the order
                await base(wrapper).trigger('load');
                expect(tabStops(wrapper)).toEqual(['n1', ...controls]);
            });

            it('keep Tab off them after an error too, and after the retry they are back', async () => {
                const wrapper = mountScene(arrows(), { canContinue: true });
                base(wrapper).element.dispatchEvent(new Event('error'));
                await flushPromises();
                expect(tabStops(wrapper).slice(0, 2)).toEqual(['scene-retry', 'scene-animations-toggle']);
                expect(tabStops(wrapper)).not.toContain('n1');

                await retry(wrapper).trigger('click');
                await flushPromises();
                expect(tabStops(wrapper)[0]).toBe('n1');
            });

            it('move a focus that sat on a tap area to the slide when the note comes, so Tab reaches Try again', async () => {
                const wrapper = mountScene(arrows(), { canContinue: true });
                (spot(wrapper, 'Next').element as HTMLElement).focus();
                expect(document.activeElement).toBe(spot(wrapper, 'Next').element);

                await wait(SCENE_PICTURE_STALL_MS);

                expect(picture(wrapper)).toBe('failed');
                expect(document.activeElement).toBe(stage(wrapper).element);
                expect(tabStops(wrapper)[0]).toBe('scene-retry');
            });

            it('move the focus of an error the same way', async () => {
                const wrapper = mountScene(arrows());
                (spot(wrapper, 'Next').element as HTMLElement).focus();

                base(wrapper).element.dispatchEvent(new Event('error'));
                await flushPromises();

                expect(document.activeElement).toBe(stage(wrapper).element);
            });

            it('keep a focus that sat on the player’s controls where it is', async () => {
                const wrapper = mountScene(arrows(), { canContinue: true });
                (toggle(wrapper).element as HTMLElement).focus();

                await wait(SCENE_PICTURE_STALL_MS);
                expect(picture(wrapper)).toBe('failed');
                expect(document.activeElement).toBe(toggle(wrapper).element);

                await base(wrapper).trigger('load');
                expect(document.activeElement).toBe(toggle(wrapper).element);
            });

            it('move a focus that sat on Try again to the slide when the late picture takes the note away', async () => {
                const wrapper = mountScene(arrows());
                await wait(SCENE_PICTURE_STALL_MS);
                (retry(wrapper).element as HTMLElement).focus();
                expect(document.activeElement).toBe(retry(wrapper).element);

                await base(wrapper).trigger('load');

                expect(failed(wrapper).exists()).toBe(false);
                expect(document.activeElement).toBe(stage(wrapper).element);
            });
        });
    });
});
