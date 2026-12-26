import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { h, type VNode } from 'vue';

import type { DeliveredVariantEntry } from '@/api/library';
import SlidePlayer from '@/components/slides/SlidePlayer.vue';
import { makeImageSlide, slidesVariant } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { oneSlideScene, pictureUrl, robotScene, sceneSlide } from '../scene/__tests__/sceneFixtures';
import { SCENE_END_HOLD_MS } from '../scene/useSceneRuntime';

const sceneDeck = (): DeliveredVariantEntry => slidesVariant('primary', [sceneSlide()]);

function mountPlayer(
    variant: DeliveredVariantEntry,
    options: {
        mode?: 'autoplay' | 'manual' | null;
        locale?: 'en' | 'bn';
        slots?: Record<string, string | (() => VNode)>;
    } = {},
) {
    return mountWithApp(SlidePlayer, {
        locale: options.locale ?? 'en',
        props: { variant, lang: 'bn', mode: options.mode ?? null },
        slots: options.slots,
        attachTo: document.body,
    }).wrapper;
}

const el = (wrapper: VueWrapper, testid: string) => wrapper.get(`[data-testid="${testid}"]`);
const attr = (wrapper: VueWrapper, name: string) => el(wrapper, 'slide-player').attributes(name);
const has = (wrapper: VueWrapper, testid: string) => wrapper.find(`[data-testid="${testid}"]`).exists();
const spot = (wrapper: VueWrapper, name: string) => wrapper.get(`button[aria-label="${name}"]`);
const sceneAt = (wrapper: VueWrapper) => el(wrapper, 'scene-slide').attributes('data-scene-slide');

async function tap(wrapper: VueWrapper, name: string): Promise<void> {
    await spot(wrapper, name).trigger('click');
    await flushPromises();
}

describe('SlidePlayer with an interactive scene deck (O-16)', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
    });

    afterEach(() => {
        vi.useRealTimers();
        Reflect.deleteProperty(HTMLElement.prototype, 'animate');
    });

    it('shows the scene at once, with no start card and no choice of mode', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();

        expect(has(wrapper, 'slide-start-autoplay')).toBe(false);
        expect(has(wrapper, 'slide-start-manual')).toBe(false);
        expect(attr(wrapper, 'data-state')).not.toBe('choosing');
        expect(attr(wrapper, 'data-slide')).toBe('1');
        expect(has(wrapper, 'scene-slide')).toBe(true);
        expect(sceneAt(wrapper)).toBe('s1');
        expect(el(wrapper, 'scene-base').attributes('src')).toBe(pictureUrl('bases1'));
        expect(wrapper.emitted('update:mode')).toBeUndefined();
    });

    it('does not play by itself even when the run chose autoplay, and does not touch that choice', async () => {
        const wrapper = mountPlayer(sceneDeck(), { mode: 'autoplay' });
        await flushPromises();

        vi.advanceTimersByTime(10 * 60_000);
        await flushPromises();

        expect(attr(wrapper, 'data-mode')).toBe('manual');
        expect(attr(wrapper, 'data-slide')).toBe('1');
        expect(has(wrapper, 'slide-end')).toBe(false);
        expect(wrapper.emitted('ended')).toBeUndefined();
        expect(wrapper.emitted('update:mode')).toBeUndefined();

        await wrapper.setProps({ mode: 'manual' });
        await wrapper.setProps({ mode: 'autoplay' });
        expect(attr(wrapper, 'data-mode')).toBe('manual');
    });

    it('offers Continue, inside the game, and nothing of the slide and play controls', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();

        const tools = el(wrapper, 'scene-tools');
        expect(tools.findAll('button').map((button) => button.text())).toEqual([
            'Pause animations',
            'Full screen',
            'Continue',
        ]);
        expect(tools.get('[data-testid="slide-continue"]').classes()).toContain('slide-button');
        for (const gone of [
            'slide-controls-scene',
            'slide-previous',
            'slide-next',
            'slide-play-pause',
            'slide-autoplay-toggle',
        ]) {
            expect(has(wrapper, gone)).toBe(false);
        }
        expect(wrapper.findAll('.slide-counter')).toHaveLength(1);
    });

    it('keeps the scene’s own controls in the stage: Pause animations and Full screen', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();

        expect(el(wrapper, 'scene-animations-toggle').text()).toBe('Pause animations');
        expect(el(wrapper, 'scene-fullscreen').text()).toBe('Full screen');
    });

    it('keeps Continue and Pause inside the frame that goes to full screen, so they are there in full screen', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();
        const frame = el(wrapper, 'scene-slide');

        await el(wrapper, 'scene-fullscreen').trigger('click');
        await flushPromises();

        expect(frame.classes()).toContain('scene--full');
        expect(frame.find('[data-testid="slide-continue"]').exists()).toBe(true);
        expect(frame.find('[data-testid="scene-animations-toggle"]').exists()).toBe(true);
    });

    it('lets the child play the game inside the player', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();

        await tap(wrapper, 'Start');
        await tap(wrapper, 'Start');
        await tap(wrapper, '৭৬৮');
        expect(el(wrapper, 'scene-live').text()).toBe('আবার চেস্টা করো');
        await vi.advanceTimersByTimeAsync(1500);
        await tap(wrapper, '৭৭৮');

        expect(sceneAt(wrapper)).toBe('s4');
        expect(attr(wrapper, 'data-slide')).toBe('1');
        expect(has(wrapper, 'slide-end')).toBe(false);
    });

    it('leaves the scene on Continue: the end card, the end event and the focus on the heading', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();
        (el(wrapper, 'slide-continue').element as HTMLElement).focus();

        await el(wrapper, 'slide-continue').trigger('click');
        await el(wrapper, 'scene-leave-yes').trigger('click');
        await flushPromises();

        const heading = el(wrapper, 'slide-end').get('h3');
        expect(attr(wrapper, 'data-state')).toBe('ended');
        expect(heading.text()).toBe('End of the slides');
        expect(document.activeElement).toBe(heading.element);
        expect(wrapper.emitted('ended')).toHaveLength(1);
        expect(has(wrapper, 'scene-slide')).toBe(false);
        expect(has(wrapper, 'slide-continue')).toBe(false);
        expect(has(wrapper, 'slide-autoplay-toggle')).toBe(false);
    });

    it('leaves the scene the same way when a tap ends it', async () => {
        const wrapper = mountPlayer(sceneDeck(), { slots: { end: '<p data-testid="next-step">The next step</p>' } });
        await flushPromises();
        await tap(wrapper, 'Start');
        await tap(wrapper, 'Start');
        await tap(wrapper, '৭৭৮');
        await tap(wrapper, 'Next');

        await tap(wrapper, 'Finish');

        expect(attr(wrapper, 'data-state')).toBe('ended');
        expect(wrapper.emitted('ended')).toHaveLength(1);
        expect(el(wrapper, 'next-step').text()).toBe('The next step');
    });

    it('replays the scene from its start slide', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();
        await tap(wrapper, 'Start');
        await el(wrapper, 'slide-continue').trigger('click');
        await el(wrapper, 'scene-leave-yes').trigger('click');
        await flushPromises();

        await el(wrapper, 'slide-play-pause').trigger('click');
        await flushPromises();

        expect(has(wrapper, 'slide-play-pause')).toBe(false);
        expect(sceneAt(wrapper)).toBe('s1');
        expect(attr(wrapper, 'data-state')).not.toBe('ended');
    });

    describe('leaving the game early', () => {
        const leaveQuestion = (wrapper: VueWrapper) => wrapper.find('[data-testid="scene-leave"]');
        const ended = (wrapper: VueWrapper) => attr(wrapper, 'data-state') === 'ended';

        it('asks once, inline, before the last slide: “Finish the game?” with a No and a Yes', async () => {
            const wrapper = mountPlayer(sceneDeck());
            await flushPromises();
            (el(wrapper, 'slide-continue').element as HTMLElement).focus();

            await el(wrapper, 'slide-continue').trigger('click');
            await flushPromises();

            const question = el(wrapper, 'scene-leave');
            expect(question.text()).toContain('Finish the game?');
            expect(question.attributes('role')).toBe('group');
            expect(question.attributes('aria-label')).toBe('Finish the game?');
            expect(question.findAll('button').map((button) => button.text())).toEqual(['No', 'Yes']);
            // nothing has been left yet, and Continue is replaced by the question
            expect(ended(wrapper)).toBe(false);
            expect(wrapper.emitted('ended')).toBeUndefined();
            expect(has(wrapper, 'slide-continue')).toBe(false);
            // the safe answer has the focus
            expect(document.activeElement).toBe(el(wrapper, 'scene-leave-no').element);
        });

        it('stays in the game on No, gives the focus back to Continue and asks again next time', async () => {
            const wrapper = mountPlayer(sceneDeck());
            await flushPromises();
            await tap(wrapper, 'Start');
            await el(wrapper, 'slide-continue').trigger('click');

            await el(wrapper, 'scene-leave-no').trigger('click');
            await flushPromises();

            expect(leaveQuestion(wrapper).exists()).toBe(false);
            expect(ended(wrapper)).toBe(false);
            expect(sceneAt(wrapper)).toBe('s2');
            expect(document.activeElement).toBe(el(wrapper, 'slide-continue').element);

            await el(wrapper, 'slide-continue').trigger('click');
            expect(leaveQuestion(wrapper).exists()).toBe(true);
        });

        it('takes Escape for No', async () => {
            const wrapper = mountPlayer(sceneDeck());
            await flushPromises();
            await el(wrapper, 'slide-continue').trigger('click');
            await flushPromises();

            await el(wrapper, 'scene-leave-no').trigger('keydown', { key: 'Escape' });
            await flushPromises();

            expect(leaveQuestion(wrapper).exists()).toBe(false);
            expect(ended(wrapper)).toBe(false);
        });

        it('leaves the game on Yes, once', async () => {
            const wrapper = mountPlayer(sceneDeck());
            await flushPromises();
            await el(wrapper, 'slide-continue').trigger('click');

            await el(wrapper, 'scene-leave-yes').trigger('click');
            await flushPromises();

            expect(ended(wrapper)).toBe(true);
            expect(wrapper.emitted('ended')).toHaveLength(1);
        });

        it('withdraws the question when the child plays on instead of answering it', async () => {
            const wrapper = mountPlayer(sceneDeck());
            await flushPromises();
            await el(wrapper, 'slide-continue').trigger('click');
            expect(leaveQuestion(wrapper).exists()).toBe(true);

            await tap(wrapper, 'Start');

            expect(leaveQuestion(wrapper).exists()).toBe(false);
            expect(has(wrapper, 'slide-continue')).toBe(true);
            expect(ended(wrapper)).toBe(false);
        });

        it('asks nothing on the last slide', async () => {
            const wrapper = mountPlayer(sceneDeck());
            await flushPromises();
            for (const name of ['Start', 'Start', '৭৭৮', 'Next']) {
                await tap(wrapper, name);
            }
            expect(sceneAt(wrapper)).toBe('s5');

            await el(wrapper, 'slide-continue').trigger('click');
            await flushPromises();

            expect(leaveQuestion(wrapper).exists()).toBe(false);
            expect(ended(wrapper)).toBe(true);
        });

        it('asks nothing of a scene that is one slide long', async () => {
            const wrapper = mountPlayer(slidesVariant('primary', [sceneSlide(oneSlideScene())]));
            await flushPromises();

            await el(wrapper, 'slide-continue').trigger('click');
            await flushPromises();

            expect(leaveQuestion(wrapper).exists()).toBe(false);
            expect(ended(wrapper)).toBe(true);
        });

        it('asks nothing when the scene leaves by itself, from a button of its own', async () => {
            const wrapper = mountPlayer(slidesVariant('primary', [sceneSlide(oneSlideScene())]));
            await flushPromises();

            await tap(wrapper, 'Finish');

            expect(leaveQuestion(wrapper).exists()).toBe(false);
            expect(ended(wrapper)).toBe(true);
            expect(wrapper.emitted('ended')).toHaveLength(1);
        });

        it('asks in Bangla for the Bangla interface', async () => {
            const wrapper = mountPlayer(sceneDeck(), { locale: 'bn' });
            await flushPromises();

            await el(wrapper, 'slide-continue').trigger('click');

            expect(el(wrapper, 'scene-leave').text()).toContain('খেলা শেষ করবে?');
            expect(el(wrapper, 'scene-leave-yes').text()).toBe('হ্যাঁ');
            expect(el(wrapper, 'scene-leave-no').text()).toBe('না');
        });
    });

    it('does not carry the child out of the game with the arrow keys', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();

        await spot(wrapper, 'Start').trigger('keydown', { key: 'ArrowRight' });
        await el(wrapper, 'scene-stage').trigger('keydown', { key: 'ArrowRight' });
        await el(wrapper, 'scene-stage').trigger('keydown', { key: 'ArrowLeft' });

        expect(attr(wrapper, 'data-state')).not.toBe('ended');
        expect(has(wrapper, 'slide-end')).toBe(false);
        expect(sceneAt(wrapper)).toBe('s1');
    });

    it('names the group around the scene by the deck, as the scene counts its own slides', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();

        const group = wrapper.get('.slide-group');
        expect(group.attributes('role')).toBe('group');
        expect(group.attributes('aria-label')).toBe('Slides');
        expect(el(wrapper, 'scene-stage').attributes('aria-label')).toBe('Robot mission: the title slide');
    });

    it('describes the scene slide the child is on, not only the first, and not twice', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();
        await tap(wrapper, 'Start');

        const descriptions = wrapper.findAll('details.slide-description');
        expect(descriptions).toHaveLength(1);
        expect(descriptions[0]!.get('p').text()).toBe('The story of the robots');
    });

    it('stops the scene’s animations when the page pauses the player before a request', async () => {
        const calls: { playState: string }[] = [];
        Object.defineProperty(HTMLElement.prototype, 'animate', {
            configurable: true,
            writable: true,
            value() {
                const animation = {
                    playState: 'running',
                    pause: () => (animation.playState = 'paused'),
                    play: () => (animation.playState = 'running'),
                    cancel: () => (animation.playState = 'idle'),
                };
                calls.push(animation);

                return animation;
            },
        });
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();
        expect(calls.length).toBeGreaterThan(0);

        (wrapper.vm as unknown as { pause: () => void }).pause();
        await flushPromises();

        calls.forEach((animation) => expect(animation.playState).toBe('paused'));
        expect(el(wrapper, 'scene-animations-toggle').attributes('aria-pressed')).toBe('true');
        expect(wrapper.get('.slide-status').text()).toBe('');
    });

    it('shows a malformed scene as its picture and a notice, and Continue still works', async () => {
        const slide = sceneSlide();
        (slide.scene as unknown as { v: number }).v = 3;
        const wrapper = mountPlayer(slidesVariant('primary', [slide]));
        await flushPromises();

        expect(el(wrapper, 'scene-notice').text()).toContain('cannot be played right now');
        expect(el(wrapper, 'scene-poster').attributes('src')).toBe(pictureUrl('bases1'));
        expect(wrapper.find('details.slide-description').exists()).toBe(false);

        await el(wrapper, 'slide-continue').trigger('click');
        await flushPromises();
        expect(wrapper.emitted('ended')).toHaveLength(1);
    });

    it('asks again for a mode on the next deck that is not a scene', async () => {
        const wrapper = mountPlayer(sceneDeck());
        await flushPromises();

        await wrapper.setProps({ variant: slidesVariant('small_steps', [makeImageSlide(1), makeImageSlide(2)]) });
        await flushPromises();

        expect(attr(wrapper, 'data-state')).toBe('choosing');
        expect(has(wrapper, 'slide-start-autoplay')).toBe(true);
        expect(has(wrapper, 'slide-controls-scene')).toBe(false);
    });

    it('starts a scene at once after a deck that asked for a mode', async () => {
        const wrapper = mountPlayer(slidesVariant('primary', [makeImageSlide(1), makeImageSlide(2)]), {
            mode: 'manual',
        });
        await flushPromises();
        expect(attr(wrapper, 'data-mode')).toBe('manual');

        await wrapper.setProps({ variant: sceneDeck(), mode: 'autoplay' });
        await flushPromises();

        expect(has(wrapper, 'scene-slide')).toBe(true);
        expect(has(wrapper, 'slide-start-autoplay')).toBe(false);
        vi.advanceTimersByTime(120_000);
        await flushPromises();
        expect(has(wrapper, 'scene-slide')).toBe(true);
    });

    it('speaks Bangla in the player’s own controls for the interface language', async () => {
        const wrapper = mountPlayer(sceneDeck(), { locale: 'bn' });
        await flushPromises();

        expect(el(wrapper, 'slide-continue').text()).toBe('এগিয়ে যাওয়া');
        expect(wrapper.get('.slide-group').attributes('aria-label')).toBe('স্লাইড');
    });

    describe('the end card right after the game (P3-3)', () => {
        const card = (wrapper: VueWrapper) => el(wrapper, 'slide-end');
        const held = (wrapper: VueWrapper) => card(wrapper).classes().includes('slide-end-hold');
        const replay = (wrapper: VueWrapper) => el(wrapper, 'slide-play-pause');
        const exposed = (wrapper: VueWrapper) => (wrapper.vm as unknown as { endHeld: boolean }).endHeld;
        const oneSlide = () => slidesVariant('primary', [sceneSlide(oneSlideScene())]);

        /** A button the page puts on the end card, as the learner's run does (its Explain-again copy). */
        function mountWithAction(variant: DeliveredVariantEntry, onAction: () => void) {
            return mountPlayer(variant, {
                slots: { end: () => h('button', { type: 'button', 'data-testid': 'slot-action', onClick: onAction }) },
            });
        }

        it('holds the card and its Replay for SCENE_END_HOLD_MS after a button that ends the scene, then lets go', async () => {
            const wrapper = mountPlayer(oneSlide());
            await flushPromises();

            await tap(wrapper, 'Finish');

            expect(attr(wrapper, 'data-state')).toBe('ended');
            expect(held(wrapper)).toBe(true);
            expect(card(wrapper).attributes('data-held')).toBe('true');
            expect(el(wrapper, 'slide-controls-scene').classes()).toContain('slide-end-hold');
            expect(exposed(wrapper)).toBe(true);
            expect(SCENE_END_HOLD_MS).toBe(600);

            await vi.advanceTimersByTimeAsync(SCENE_END_HOLD_MS - 1);
            expect(held(wrapper)).toBe(true);
            expect(exposed(wrapper)).toBe(true);

            await vi.advanceTimersByTimeAsync(1);
            expect(held(wrapper)).toBe(false);
            expect(card(wrapper).attributes('data-held')).toBeUndefined();
            expect(el(wrapper, 'slide-controls-scene').classes()).not.toContain('slide-end-hold');
            expect(exposed(wrapper)).toBe(false);
            expect(vi.getTimerCount()).toBe(0);
        });

        it('holds it after Continue too, on the last slide and after the question', async () => {
            const wrapper = mountPlayer(sceneDeck());
            await flushPromises();
            await el(wrapper, 'slide-continue').trigger('click');
            await el(wrapper, 'scene-leave-yes').trigger('click');
            await flushPromises();

            expect(attr(wrapper, 'data-state')).toBe('ended');
            expect(held(wrapper)).toBe(true);
            expect(el(wrapper, 'slide-controls-scene').classes()).toContain('slide-end-hold');
        });

        it('holds nothing but a finger: a click with no pointer (keyboard, screen reader) answers at once', async () => {
            const onAction = vi.fn();
            const wrapper = mountWithAction(oneSlide(), onAction);
            await flushPromises();
            await tap(wrapper, 'Finish');
            expect(held(wrapper)).toBe(true);

            // nothing is disabled or hidden: the hold is a hit test, not a state of the buttons
            for (const button of [el(wrapper, 'slot-action'), replay(wrapper)]) {
                expect(button.attributes('disabled')).toBeUndefined();
                expect(button.attributes('aria-disabled')).toBeUndefined();
                expect(button.attributes('aria-hidden')).toBeUndefined();
                expect(button.attributes('tabindex')).toBeUndefined();
                // nor is anything around them inert or hidden from a screen reader (jsdom would still click it)
                expect(button.element.closest('[inert], [aria-hidden="true"], [hidden]')).toBeNull();
            }
            await el(wrapper, 'slot-action').trigger('click');
            expect(onAction).toHaveBeenCalledTimes(1);

            await replay(wrapper).trigger('click');
            await flushPromises();
            expect(attr(wrapper, 'data-state')).not.toBe('ended');
            expect(sceneAt(wrapper)).toBe('a');
        });

        it('lets go at once when the child plays again, and clears its timer', async () => {
            const wrapper = mountPlayer(oneSlide());
            await flushPromises();
            await tap(wrapper, 'Finish');
            expect(exposed(wrapper)).toBe(true);

            await replay(wrapper).trigger('click');
            await flushPromises();

            expect(has(wrapper, 'slide-end')).toBe(false);
            expect(exposed(wrapper)).toBe(false);

            // and the next end holds again, for the whole time
            await tap(wrapper, 'Finish');
            expect(exposed(wrapper)).toBe(true);
            await vi.advanceTimersByTimeAsync(SCENE_END_HOLD_MS - 1);
            expect(exposed(wrapper)).toBe(true);
            await vi.advanceTimersByTimeAsync(1);
            expect(exposed(wrapper)).toBe(false);
        });

        it('clears its timer when the player goes away during the hold', async () => {
            const wrapper = mountPlayer(oneSlide());
            await flushPromises();
            await tap(wrapper, 'Finish');
            expect(exposed(wrapper)).toBe(true);
            // jsdom's own zero-length timer (a focus moving the selection) runs first; what is left is the hold
            await vi.advanceTimersByTimeAsync(0);
            expect(vi.getTimerCount()).toBe(1);

            wrapper.unmount();

            expect(vi.getTimerCount()).toBe(0);
        });

        it('holds the card of a scene that cannot be played too (Continue of its notice), as it also ends the deck', async () => {
            const slide = sceneSlide();
            (slide.scene as unknown as { v: number }).v = 3;
            const wrapper = mountPlayer(slidesVariant('primary', [slide]));
            await flushPromises();

            await el(wrapper, 'slide-continue').trigger('click');
            await flushPromises();

            expect(held(wrapper)).toBe(true);
        });

        it('does not hold the end card of a deck that is not a scene', async () => {
            const timerDelays: unknown[] = [];
            const realSetTimeout = globalThis.setTimeout;
            vi.spyOn(globalThis, 'setTimeout').mockImplementation(((callback: () => void, ms?: number) => {
                timerDelays.push(ms);

                return realSetTimeout(callback, ms);
            }) as typeof setTimeout);
            const wrapper = mountPlayer(slidesVariant('primary', [makeImageSlide(1), makeImageSlide(2)]), {
                mode: 'manual',
            });
            await flushPromises();
            await el(wrapper, 'slide-next').trigger('click');
            await el(wrapper, 'slide-next').trigger('click');
            await flushPromises();

            expect(attr(wrapper, 'data-state')).toBe('ended');
            expect(held(wrapper)).toBe(false);
            expect(card(wrapper).attributes('data-held')).toBeUndefined();
            expect(exposed(wrapper)).toBe(false);
            expect(wrapper.find('.slide-end-hold').exists()).toBe(false);
            expect(timerDelays).not.toContain(SCENE_END_HOLD_MS);
        });

        it('holds nothing when Continue only takes the child to the next slide of a mixed deck', async () => {
            const wrapper = mountPlayer(slidesVariant('primary', [sceneSlide(oneSlideScene()), makeImageSlide(2)]));
            await flushPromises();

            await tap(wrapper, 'Finish');

            expect(attr(wrapper, 'data-state')).not.toBe('ended');
            expect(has(wrapper, 'slide-end')).toBe(false);
            expect(exposed(wrapper)).toBe(false);
            expect(wrapper.find('.slide-end-hold').exists()).toBe(false);
        });
    });

    it('uses the same scene component for every other scene in a variant, read from the delivered shape', async () => {
        const scene = robotScene();
        const wrapper = mountPlayer(slidesVariant('primary', [sceneSlide(scene)]));
        await flushPromises();

        expect(wrapper.findAll('[data-testid="scene-slide"]')).toHaveLength(1);
    });
});
