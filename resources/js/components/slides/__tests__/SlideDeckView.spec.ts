import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { loadLottie } from '@/components/slides/lottie';
import { setLottieFetch } from '@/components/slides/lottieData';
import SlideDeckView from '@/components/slides/SlideDeckView.vue';
import { makeImageSlide, makeLottieSlide, makeNarrationMedia } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { fakeLottieFetch, fakeLottiePlayer } from './lottieFakes';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn() }));

let lottie: ReturnType<typeof fakeLottiePlayer>;

function mountDeck() {
    const slides = [
        makeImageSlide(1, {
            narration: makeNarrationMedia(1),
            transcript: 'তিন সারিতে চারটি করে আম।',
            caption: '৩ × ৪',
        }),
        makeLottieSlide(2),
        makeLottieSlide(3, { still_frame: 'first', loop: true }),
    ];

    return mountWithApp(SlideDeckView, {
        locale: 'en',
        props: { slides, lang: 'bn', source: 'slides' },
        attachTo: document.body,
    }).wrapper;
}

describe('SlideDeckView', () => {
    beforeEach(() => {
        lottie = fakeLottiePlayer();
        vi.mocked(loadLottie).mockResolvedValue(lottie.player);
        fakeLottieFetch();
    });

    afterEach(() => {
        setLottieFetch(null);
    });

    it('lists every slide with its picture, caption, alt text as a visible description and narration', async () => {
        const wrapper = mountDeck();
        await flushPromises();
        const items = wrapper.findAll('li');

        expect(wrapper.get('[data-testid="slide-deck-view"]').attributes('aria-label')).toBe('Slides');
        expect(items).toHaveLength(3);
        expect(items[0]!.text()).toContain('Slide 1 of 3');

        const image = items[0]!.get('img');
        expect(image.attributes('alt')).toBe('তিনটি সারিতে চারটি করে আম 1');
        expect(image.attributes('loading')).toBe('lazy');
        expect(items[0]!.get('figcaption').text()).toBe('৩ × ৪');
        expect(items[0]!.get('.slide-description').text()).toBe('About the picture: তিনটি সারিতে চারটি করে আম 1');

        const audio = items[0]!.get('audio');
        expect(audio.attributes('controls')).toBeDefined();
        expect(audio.attributes('preload')).toBe('none');
        expect(audio.attributes('aria-label')).toBe('Narration');
        expect(items[0]!.text()).toContain('তিন সারিতে চারটি করে আম।');
        expect(wrapper.get('ol').attributes('lang')).toBe('bn');
    });

    it('shows animations at their still frame and never plays them until a toggle is pressed', async () => {
        const wrapper = mountDeck();
        await flushPromises();
        lottie.animations.forEach((animation) => animation.fire('DOMLoaded'));
        await flushPromises();

        expect(lottie.loadAnimation).toHaveBeenCalledTimes(2);
        for (const [params] of lottie.loadAnimation.mock.calls) {
            expect(params.autoplay).toBe(false);
        }
        expect(lottie.animations[0]!.goToAndStop).toHaveBeenCalledWith(59, true);
        expect(lottie.animations[1]!.goToAndStop).toHaveBeenCalledWith(0, true);
        for (const animation of lottie.animations) {
            expect(animation.goToAndPlay).not.toHaveBeenCalled();
            expect(animation.play).not.toHaveBeenCalled();
        }
        expect(
            wrapper.findAll('[data-testid="slide-lottie"]').map((view) => view.attributes('data-animation')),
        ).toEqual(['still', 'still']);
    });

    it('plays one animation at a time: its toggle is aria-pressed, and starting another stops it', async () => {
        const wrapper = mountDeck();
        await flushPromises();
        lottie.animations.forEach((animation) => animation.fire('DOMLoaded'));
        await flushPromises();
        const [first, second] = wrapper.findAll('[data-testid="slide-lottie"]');
        const toggle = (view: typeof first) => view!.get('button');

        expect(toggle(first).text()).toBe('Play the picture');
        expect(toggle(first).attributes('aria-pressed')).toBe('false');

        await toggle(first).trigger('click');
        expect(first!.attributes('data-animation')).toBe('playing');
        expect(toggle(first).text()).toBe('Pause');
        expect(toggle(first).attributes('aria-pressed')).toBe('true');

        await toggle(second).trigger('click');
        expect(second!.attributes('data-animation')).toBe('playing');
        expect(first!.attributes('data-animation')).toBe('paused');
        expect(toggle(first).attributes('aria-pressed')).toBe('false');

        await toggle(second).trigger('click');
        expect(second!.attributes('data-animation')).toBe('paused');
    });
});
