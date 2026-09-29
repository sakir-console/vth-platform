import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';

import { loadLottie } from '@/components/slides/lottie';
import { LOTTIE_MAX_BYTES, setLottieFetch } from '@/components/slides/lottieData';
import LottieView from '@/components/slides/LottieView.vue';
import { mountWithApp } from '@/test-utils/mount';

import { fakeLottieFetch, fakeLottiePlayer, fakeReducedMotion, LOTTIE_JSON } from './lottieFakes';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn() }));

const URL_ONE = '/api/v1/institutes/x/learning/runs/y/media/01JKANM0000000000000000001';
const ALT = 'আমগুলো এক এক করে গোনা হচ্ছে';

let lottie: ReturnType<typeof fakeLottiePlayer>;

function mountView(props: Record<string, unknown> = {}) {
    return mountWithApp(LottieView, {
        locale: 'en',
        props: { url: URL_ONE, alt: ALT, lang: 'bn', stillFrame: 'last', ...props },
        attachTo: document.body,
    }).wrapper;
}

const animationOf = (wrapper: ReturnType<typeof mountView>) =>
    wrapper.get('[data-testid="slide-lottie"]').attributes('data-animation');

describe('LottieView', () => {
    beforeEach(() => {
        lottie = fakeLottiePlayer();
        vi.mocked(loadLottie).mockResolvedValue(lottie.player);
    });

    afterEach(() => {
        setLottieFetch(null);
    });

    it('fetches the data same-origin, then loads it with the SVG renderer from animationData only', async () => {
        const calls = fakeLottieFetch();
        const wrapper = mountView();

        expect(animationOf(wrapper)).toBe('loading');
        await flushPromises();

        expect(calls).toHaveLength(1);
        expect(calls[0]!.url).toBe(URL_ONE);
        expect(calls[0]!.init.credentials).toBe('same-origin');
        expect(lottie.loadAnimation).toHaveBeenCalledTimes(1);

        const params = lottie.loadAnimation.mock.calls[0]![0];
        expect(params.renderer).toBe('svg');
        expect(params.autoplay).toBe(false);
        expect(params.loop).toBe(false);
        expect(params.animationData).toEqual(JSON.parse(LOTTIE_JSON));
        expect(params).not.toHaveProperty('path');
        expect(params).not.toHaveProperty('assetsPath');
        expect(lottie.animations[0]!.setSubframe).toHaveBeenCalledWith(false);
        expect(animationOf(wrapper)).toBe('loading');
    });

    it('stays loading until DOMLoaded and the still frame, then labels the picture by its alt text', async () => {
        fakeLottieFetch();
        const wrapper = mountView();
        await flushPromises();
        const animation = lottie.animations[0]!;

        animation.fire('DOMLoaded');
        await flushPromises();

        expect(animation.goToAndStop).toHaveBeenCalledWith(59, true);
        expect(animationOf(wrapper)).toBe('still');
        const picture = wrapper.get('[role="img"]');
        expect(picture.attributes('aria-label')).toBe(ALT);
        expect(picture.attributes('lang')).toBe('bn');
        expect(picture.get('svg').attributes('aria-hidden')).toBe('true');
        expect(wrapper.findAll('.lottie, .bodymovin')).toHaveLength(0);
        expect(wrapper.find('[data-animation-path], [data-bm-path], [bm-path]').exists()).toBe(false);
    });

    it('plays, pauses and ends as the parent asks, and reports each state', async () => {
        fakeLottieFetch();
        const wrapper = mountView({ play: true });
        await flushPromises();
        const animation = lottie.animations[0]!;

        animation.fire('DOMLoaded');
        await flushPromises();
        expect(animation.goToAndStop).toHaveBeenCalledWith(0, true); // the start frame, since it is about to play
        expect(animation.goToAndPlay).toHaveBeenCalledWith(0, true);
        expect(animationOf(wrapper)).toBe('playing');

        await wrapper.setProps({ play: false });
        expect(animation.pause).toHaveBeenCalled();
        expect(animationOf(wrapper)).toBe('paused');

        await wrapper.setProps({ play: true });
        expect(animation.play).toHaveBeenCalled();
        expect(animationOf(wrapper)).toBe('playing');

        animation.fire('complete');
        await flushPromises();
        expect(animationOf(wrapper)).toBe('ended');
        expect(wrapper.emitted('update:play')?.at(-1)).toEqual([false]);
        expect(wrapper.emitted('state')?.map(([state]) => state)).toEqual(['playing', 'paused', 'playing', 'ended']);
    });

    it('asks the parent to play or pause through its toggle, with aria-pressed', async () => {
        fakeLottieFetch();
        const Host = defineComponent({
            setup() {
                const play = ref(false);

                return () =>
                    h(LottieView, {
                        url: URL_ONE,
                        alt: ALT,
                        controls: true,
                        play: play.value,
                        'onUpdate:play': (value: boolean) => (play.value = value),
                    });
            },
        });
        const wrapper = mountWithApp(Host, { locale: 'en' }).wrapper;
        await flushPromises();
        expect(wrapper.find('button').exists()).toBe(false); // no toggle while loading

        lottie.animations[0]!.fire('DOMLoaded');
        await flushPromises();
        const toggle = wrapper.get('button');
        expect(toggle.text()).toBe('Play the picture');
        expect(toggle.attributes('aria-pressed')).toBe('false');

        await toggle.trigger('click');
        expect(toggle.text()).toBe('Pause');
        expect(toggle.attributes('aria-pressed')).toBe('true');
        expect(animationOf(wrapper)).toBe('playing');

        await toggle.trigger('click');
        expect(animationOf(wrapper)).toBe('paused');
        expect(toggle.attributes('aria-pressed')).toBe('false');
    });

    it.each([
        ['another content type', { type: 'text/html' }],
        ['a status other than 200', { status: 206 }],
        ['a declared length over 1 MiB', { length: String(LOTTIE_MAX_BYTES + 1) }],
        ['a body over 1 MiB', { body: `{"a":"${'x'.repeat(LOTTIE_MAX_BYTES)}"}` }],
        ['a body that is not JSON', { body: '{"v": ' }],
    ])('refuses %s and shows the alt text instead', async (_name, reply) => {
        fakeLottieFetch(reply);
        const wrapper = mountView();
        await flushPromises();

        expect(lottie.loadAnimation).not.toHaveBeenCalled();
        expect(animationOf(wrapper)).toBe('failed');
        expect(wrapper.text()).toContain('The picture cannot be shown right now.');
        expect(wrapper.text()).toContain(ALT);
    });

    it('fails when lottie-web reports data_failed', async () => {
        fakeLottieFetch();
        const wrapper = mountView();
        await flushPromises();

        lottie.animations[0]!.fire('data_failed');
        await flushPromises();

        expect(animationOf(wrapper)).toBe('failed');
        expect(wrapper.text()).toContain(ALT);
    });

    it('gives every animation a freshly parsed object, since lottie-web changes it', async () => {
        fakeLottieFetch();
        mountView();
        mountView();
        await flushPromises();

        const [first, second] = lottie.loadAnimation.mock.calls.map(([params]) => params.animationData);
        expect(first).toEqual(second);
        expect(first).not.toBe(second);
    });

    it('keeps one animation playing on the page: starting one stops the other', async () => {
        fakeLottieFetch();
        const first = mountView({ play: true });
        const second = mountView();
        await flushPromises();
        lottie.animations.forEach((animation) => animation.fire('DOMLoaded'));
        await flushPromises();
        expect(animationOf(first)).toBe('playing');

        await second.setProps({ play: true });

        expect(animationOf(second)).toBe('playing');
        expect(animationOf(first)).toBe('paused');
        expect(first.emitted('update:play')?.at(-1)).toEqual([false]);
    });

    it('goes to its still frame when reduced motion turns on while it plays', async () => {
        const motion = fakeReducedMotion(false);
        fakeLottieFetch();
        const wrapper = mountView({ play: true });
        await flushPromises();
        const animation = lottie.animations[0]!;
        animation.fire('DOMLoaded');
        await flushPromises();

        motion.set(true);
        await flushPromises();

        expect(animation.goToAndStop).toHaveBeenLastCalledWith(59, true);
        expect(animationOf(wrapper)).toBe('still');
        expect(wrapper.emitted('update:play')?.at(-1)).toEqual([false]);
    });

    it('destroys the animation and stops listening on unmount', async () => {
        const motion = fakeReducedMotion(false);
        fakeLottieFetch();
        const wrapper = mountView();
        await flushPromises();
        expect(motion.listenerCount()).toBe(1);

        wrapper.unmount();

        expect(lottie.animations[0]!.destroy).toHaveBeenCalledTimes(1);
        expect(motion.listenerCount()).toBe(0);
    });
});
