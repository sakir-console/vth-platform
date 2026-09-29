import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, type Mock, vi } from 'vitest';

import type { DeliveredSlide, DeliveredVariantEntry } from '@/api/library';
import { loadLottie } from '@/components/slides/lottie';
import { setLottieFetch } from '@/components/slides/lottieData';
import SlidePlayer from '@/components/slides/SlidePlayer.vue';
import { ADVANCE_GAP_MS } from '@/components/slides/useSlidePlayback';
import {
    blocksVariant,
    everyBlock,
    makeImageSlide,
    makeLottieSlide,
    makeNarrationMedia,
    slidesVariant,
} from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { fakeLottieFetch, fakeLottiePlayer, fakeReducedMotion } from './lottieFakes';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn() }));

const TRANSCRIPT = 'তিন সারিতে চারটি করে আম। মোট বারোটি।';

function narrated(index: number, hold_ms = 3000): DeliveredSlide {
    return makeImageSlide(index, { hold_ms, narration: makeNarrationMedia(index), transcript: TRANSCRIPT });
}

const silent = (index: number, hold_ms = 3000) => makeImageSlide(index, { hold_ms });
const deck = (...slides: DeliveredSlide[]) => slidesVariant('primary', slides);

let lottie: ReturnType<typeof fakeLottiePlayer>;
let mediaPlay: Mock<() => Promise<void>>;

function mountPlayer(
    variant: DeliveredVariantEntry,
    options: {
        mode?: 'autoplay' | 'manual' | null;
        labels?: Record<string, string>;
        slots?: Record<string, string>;
    } = {},
) {
    return mountWithApp(SlidePlayer, {
        locale: 'en',
        props: { variant, lang: 'bn', mode: options.mode ?? null, labels: options.labels },
        slots: options.slots,
        attachTo: document.body,
    }).wrapper;
}

const el = (wrapper: VueWrapper, testid: string) => wrapper.get(`[data-testid="${testid}"]`);
const attr = (wrapper: VueWrapper, name: string) => el(wrapper, 'slide-player').attributes(name);
const narrationState = (wrapper: VueWrapper) => el(wrapper, 'slide-narration').attributes('data-narration');

async function click(wrapper: VueWrapper, testid: string): Promise<void> {
    await el(wrapper, testid).trigger('click');
    await flushPromises();
}

describe('SlidePlayer', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
        mediaPlay = vi.fn<() => Promise<void>>().mockResolvedValue(undefined);
        vi.spyOn(HTMLMediaElement.prototype, 'play').mockImplementation(mediaPlay);
        vi.spyOn(HTMLMediaElement.prototype, 'pause').mockImplementation(() => undefined);
        lottie = fakeLottiePlayer();
        vi.mocked(loadLottie).mockResolvedValue(lottie.player);
        fakeLottieFetch();
    });

    afterEach(() => {
        vi.useRealTimers();
        setLottieFetch(null);
    });

    it('offers the start card first, as a labelled slide show region', async () => {
        const wrapper = mountPlayer(deck(narrated(1), silent(2)), {
            labels: { startTitle: 'How shall we watch?', startAutoplay: 'Play it for me', startManual: 'My own pace' },
        });
        const region = el(wrapper, 'slide-player');

        expect(region.element.tagName).toBe('SECTION');
        expect(region.attributes('aria-roledescription')).toBe('slide show');
        expect(region.attributes('aria-label')).toBe('Slides');
        expect(attr(wrapper, 'data-state')).toBe('choosing');
        expect(attr(wrapper, 'data-source')).toBe('slides');
        expect(el(wrapper, 'slide-start-autoplay').text()).toBe('Play it for me');
        expect(el(wrapper, 'slide-start-manual').text()).toBe('My own pace');
        expect(wrapper.text()).toContain('How shall we watch?');
        expect(wrapper.find('[data-testid="slide-next"]').exists()).toBe(false);
        expect(mediaPlay).not.toHaveBeenCalled();

        await click(wrapper, 'slide-start-manual');

        expect(wrapper.emitted('update:mode')).toEqual([['manual']]);
        expect(attr(wrapper, 'data-mode')).toBe('manual');
        expect(attr(wrapper, 'data-slide')).toBe('1');
        const group = wrapper.get('[role="group"]');
        expect(group.attributes('aria-label')).toBe('Slide 1 of 2');
        expect(document.activeElement).toBe(group.element);
    });

    it('labels the controls in every state and derives data-state', async () => {
        const wrapper = mountPlayer(deck(narrated(1), silent(2)));

        await click(wrapper, 'slide-start-autoplay');
        expect(attr(wrapper, 'data-state')).toBe('playing');
        expect(el(wrapper, 'slide-play-pause').text()).toBe('Pause');
        expect(el(wrapper, 'slide-previous').text()).toBe('Previous slide');
        expect(el(wrapper, 'slide-next').text()).toBe('Next slide');

        await click(wrapper, 'slide-play-pause');
        expect(attr(wrapper, 'data-state')).toBe('paused');
        expect(el(wrapper, 'slide-play-pause').text()).toBe('Play');

        await click(wrapper, 'slide-next');
        await click(wrapper, 'slide-next');
        expect(attr(wrapper, 'data-state')).toBe('ended');
        expect(el(wrapper, 'slide-play-pause').text()).toBe('Replay');
    });

    it('exposes the autoplay switch with aria-pressed and a constant label, and the counter politeness per mode', async () => {
        const wrapper = mountPlayer(deck(silent(1), silent(2)));
        await click(wrapper, 'slide-start-autoplay');
        const toggle = el(wrapper, 'slide-autoplay-toggle');
        const counter = wrapper.get('.slide-counter');

        expect(toggle.attributes('aria-pressed')).toBe('true');
        expect(toggle.text()).toBe('Play by itself');
        expect(counter.attributes('aria-live')).toBe('off');
        expect(counter.text()).toBe('Slide 1 of 2');

        await click(wrapper, 'slide-autoplay-toggle');

        expect(toggle.attributes('aria-pressed')).toBe('false');
        expect(toggle.text()).toBe('Play by itself');
        expect(counter.attributes('aria-live')).toBe('polite');
        expect(wrapper.emitted('update:mode')).toEqual([['autoplay'], ['manual']]);
        vi.advanceTimersByTime(60_000);
        await flushPromises();
        expect(attr(wrapper, 'data-slide')).toBe('1');
    });

    it('uses Bengali digits in the counter and slide labels in Bangla', async () => {
        const wrapper = mountWithApp(SlidePlayer, {
            locale: 'bn',
            props: { variant: deck(silent(1), silent(2)), lang: 'bn', mode: 'manual' },
        }).wrapper;
        await flushPromises();

        expect(wrapper.get('[role="group"]').attributes('aria-label')).toBe('স্লাইড ১ / ২');
        expect(el(wrapper, 'slide-player').attributes('aria-roledescription')).toBe('স্লাইড শো');
    });

    it('keeps Previous and Next focusable with aria-disabled at the ends, never disabled', async () => {
        const wrapper = mountPlayer(deck(silent(1), silent(2)), { mode: 'manual' });
        await flushPromises();
        const previous = el(wrapper, 'slide-previous');

        expect(previous.attributes('aria-disabled')).toBe('true');
        expect(previous.attributes('disabled')).toBeUndefined();
        (previous.element as HTMLElement).focus();
        await click(wrapper, 'slide-previous');
        expect(attr(wrapper, 'data-slide')).toBe('1');
        expect(document.activeElement).toBe(previous.element);

        await click(wrapper, 'slide-next');
        expect(previous.attributes('aria-disabled')).toBeUndefined();
        await click(wrapper, 'slide-next');
        const next = el(wrapper, 'slide-next');
        expect(next.attributes('aria-disabled')).toBe('true');
        expect(next.attributes('disabled')).toBeUndefined();
        await click(wrapper, 'slide-next');
        expect(attr(wrapper, 'data-state')).toBe('ended');
    });

    it('moves focus to the end card heading when Next reaches it', async () => {
        const wrapper = mountPlayer(deck(silent(1)), { mode: 'manual', labels: { endTitle: 'All done here' } });
        await flushPromises();
        (el(wrapper, 'slide-next').element as HTMLElement).focus();

        await click(wrapper, 'slide-next');

        const heading = el(wrapper, 'slide-end').get('h3');
        expect(heading.text()).toBe('All done here');
        expect(heading.attributes('tabindex')).toBe('-1');
        expect(document.activeElement).toBe(heading.element);
        expect(wrapper.emitted('ended')).toHaveLength(1);
    });

    it('announces the end of autoplay without moving focus, then Replay focuses slide 1', async () => {
        const wrapper = mountPlayer(deck(silent(1), silent(2)));
        await click(wrapper, 'slide-start-autoplay');
        const playPause = el(wrapper, 'slide-play-pause').element as HTMLElement;
        playPause.focus();

        vi.advanceTimersByTime(2 * (3000 + ADVANCE_GAP_MS));
        await flushPromises();

        expect(attr(wrapper, 'data-state')).toBe('ended');
        expect(document.activeElement).toBe(playPause);
        expect(wrapper.get('[role="status"]').text()).toBe('End of the slides');
        expect(el(wrapper, 'slide-end').get('h3').text()).toBe('End of the slides');

        await click(wrapper, 'slide-play-pause');

        expect(attr(wrapper, 'data-slide')).toBe('1');
        expect(attr(wrapper, 'data-state')).toBe('playing');
        expect(document.activeElement).toBe(wrapper.get('[role="group"]').element);
    });

    it('moves slides with the arrow keys only while focus is inside the player and not in a form field', async () => {
        const wrapper = mountPlayer(deck(silent(1), silent(2)), {
            mode: 'manual',
            slots: { end: '<label>Note <input data-field="note" /></label>' },
        });
        await flushPromises();

        document.body.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
        await flushPromises();
        expect(attr(wrapper, 'data-slide')).toBe('1');

        await wrapper.get('[role="group"]').trigger('keydown', { key: 'ArrowRight' });
        expect(attr(wrapper, 'data-slide')).toBe('2');
        await el(wrapper, 'slide-next').trigger('keydown', { key: 'ArrowLeft' });
        expect(attr(wrapper, 'data-slide')).toBe('1');

        await click(wrapper, 'slide-next');
        await click(wrapper, 'slide-next');
        await wrapper.get('[data-field="note"]').trigger('keydown', { key: 'ArrowLeft' });
        expect(attr(wrapper, 'data-state')).toBe('ended');
    });

    it('keeps focus in the player when the slide that held it is replaced', async () => {
        const wrapper = mountPlayer(deck(silent(1), silent(2)), { mode: 'manual' });
        await flushPromises();
        const summary = wrapper.get('.slide-description summary');
        (summary.element as HTMLElement).focus();

        await summary.trigger('keydown', { key: 'ArrowRight' });
        await flushPromises();

        expect(attr(wrapper, 'data-slide')).toBe('2');
        expect(document.activeElement).toBe(wrapper.get('[role="group"]').element);
    });

    it('shows a narrated slide’s whole transcript before, during and after its narration until captions are hidden', async () => {
        const wrapper = mountPlayer(deck(narrated(1), silent(2)), { mode: 'manual' });
        await flushPromises();
        const caption = () => wrapper.find('[data-testid="slide-caption"]');

        expect(caption().text()).toBe(TRANSCRIPT);
        expect(caption().get('p').attributes('lang')).toBe('bn');

        await click(wrapper, 'slide-play-pause');
        await el(wrapper, 'slide-narration').trigger('playing');
        expect(caption().text()).toBe(TRANSCRIPT);

        await el(wrapper, 'slide-narration').trigger('ended');
        expect(caption().text()).toBe(TRANSCRIPT);

        await wrapper.get('button:not([data-testid])').trigger('click');
        expect(caption().exists()).toBe(false);
        expect(wrapper.get('button:not([data-testid])').text()).toBe('Show the words');

        await wrapper.get('button:not([data-testid])').trigger('click');
        expect(caption().text()).toBe(TRANSCRIPT);
    });

    it('mirrors the narration state on its one audio element, which never preloads', async () => {
        const wrapper = mountPlayer(deck(narrated(1), silent(2)), { mode: 'manual' });
        await flushPromises();
        const audio = el(wrapper, 'slide-narration');

        expect(wrapper.findAll('audio:not(.slide-lookahead)')).toHaveLength(1);
        expect(audio.attributes('preload')).toBe('none');
        expect(audio.attributes('controls')).toBeUndefined();
        expect(audio.attributes('src')).toBe(makeNarrationMedia(1).url);
        expect(narrationState(wrapper)).toBe('idle');

        await click(wrapper, 'slide-play-pause');
        expect(narrationState(wrapper)).toBe('loading');
        expect(mediaPlay).toHaveBeenCalledTimes(1);

        await audio.trigger('playing');
        expect(narrationState(wrapper)).toBe('playing');
        expect(attr(wrapper, 'data-state')).toBe('playing');

        await click(wrapper, 'slide-play-pause');
        expect(narrationState(wrapper)).toBe('paused');

        await click(wrapper, 'slide-play-pause');
        await audio.trigger('playing');
        await audio.trigger('ended');
        expect(narrationState(wrapper)).toBe('ended');
        expect(attr(wrapper, 'data-state')).toBe('paused');
    });

    it('pauses and keeps the transcript when the browser refuses to play the narration', async () => {
        mediaPlay.mockRejectedValue(new DOMException('blocked', 'NotAllowedError'));
        const wrapper = mountPlayer(deck(narrated(1), silent(2)));

        await click(wrapper, 'slide-start-autoplay');

        expect(narrationState(wrapper)).toBe('failed');
        expect(attr(wrapper, 'data-state')).toBe('paused');
        expect(wrapper.get('[role="status"]').text()).toBe(
            'The narration cannot play right now. Its words are shown below.',
        );
        expect(el(wrapper, 'slide-caption').text()).toBe(TRANSCRIPT);
        vi.advanceTimersByTime(60_000);
        await flushPromises();
        expect(attr(wrapper, 'data-slide')).toBe('1');
    });

    it('loads the current picture eagerly and looks ahead only in autoplay without Save-Data', async () => {
        const slides = [narrated(1), narrated(2), silent(3)];
        const manual = mountPlayer(deck(...slides), { mode: 'manual' });
        await flushPromises();

        expect(manual.get('.slide-figure__image').attributes('loading')).toBe('eager');
        expect(manual.findAll('.slide-lookahead')).toHaveLength(0);

        const auto = mountPlayer(deck(...slides), { mode: 'autoplay' });
        await flushPromises();
        const ahead = auto.get('img.slide-lookahead');
        expect(ahead.attributes('src')).toBe((slides[1] as Extract<DeliveredSlide, { kind: 'image' }>).visual.url);
        expect(ahead.attributes('alt')).toBe('');
        const nextNarration = auto.get('audio.slide-lookahead');
        expect(nextNarration.attributes('src')).toBe(makeNarrationMedia(2).url);
        expect(nextNarration.attributes('preload')).toBe('none');

        const current = el(auto, 'slide-narration').element as HTMLAudioElement;
        Object.defineProperty(current, 'duration', { value: 20, configurable: true });
        Object.defineProperty(current, 'currentTime', { value: 15.5, configurable: true, writable: true });
        await el(auto, 'slide-narration').trigger('timeupdate');
        expect(nextNarration.attributes('preload')).toBe('auto');

        Object.defineProperty(navigator, 'connection', { value: { saveData: true }, configurable: true });
        try {
            const saving = mountPlayer(deck(...slides), { mode: 'autoplay' });
            await flushPromises();
            expect(saving.findAll('.slide-lookahead')).toHaveLength(0);
        } finally {
            Reflect.deleteProperty(navigator, 'connection');
        }
    });

    it('starts a Lottie by itself in manual mode, and keeps it still after Pause and Next', async () => {
        const alone = mountPlayer(deck(makeLottieSlide(1)));
        await click(alone, 'slide-start-manual');
        lottie.animations[0]!.fire('DOMLoaded');
        await flushPromises();

        expect(el(alone, 'slide-lottie').attributes('data-animation')).toBe('playing');
        expect(attr(alone, 'data-state')).toBe('playing');
        expect(narrationState(alone)).toBe('idle');
        alone.unmount();

        const wrapper = mountPlayer(deck(narrated(1), makeLottieSlide(2)), { mode: 'manual' });
        await flushPromises();
        await click(wrapper, 'slide-play-pause'); // Play: the narration starts
        await el(wrapper, 'slide-narration').trigger('playing');
        await click(wrapper, 'slide-play-pause'); // Pause holds the player paused
        await click(wrapper, 'slide-next');
        lottie.animations.at(-1)!.fire('DOMLoaded');
        await flushPromises();

        expect(el(wrapper, 'slide-lottie').attributes('data-animation')).toBe('still');
        expect(attr(wrapper, 'data-state')).toBe('paused');

        await click(wrapper, 'slide-play-pause');
        expect(el(wrapper, 'slide-lottie').attributes('data-animation')).toBe('playing');
    });

    it('shows a Lottie still under reduced motion until "Play the picture", also when reduced motion turns on mid-deck', async () => {
        const motion = fakeReducedMotion(true);
        const wrapper = mountPlayer(deck(makeLottieSlide(1), makeLottieSlide(2, { loop: true })), { mode: 'manual' });
        await flushPromises();
        lottie.animations[0]!.fire('DOMLoaded');
        await flushPromises();

        expect(el(wrapper, 'slide-lottie').attributes('data-animation')).toBe('still');
        const toggle = el(wrapper, 'slide-lottie').get('button');
        expect(toggle.text()).toBe('Play the picture');
        await toggle.trigger('click');
        await flushPromises();
        expect(el(wrapper, 'slide-lottie').attributes('data-animation')).toBe('playing');

        motion.set(false);
        await click(wrapper, 'slide-next');
        lottie.animations.at(-1)!.fire('DOMLoaded');
        await flushPromises();
        expect(el(wrapper, 'slide-lottie').attributes('data-animation')).toBe('playing');

        motion.set(true);
        await flushPromises();
        expect(el(wrapper, 'slide-lottie').attributes('data-animation')).toBe('still');
        expect(el(wrapper, 'slide-lottie').get('button').text()).toBe('Play the picture');
    });

    it('destroys the animation of a slide that leaves', async () => {
        const wrapper = mountPlayer(deck(makeLottieSlide(1), silent(2)), { mode: 'manual' });
        await flushPromises();
        const animation = lottie.animations[0]!;

        await click(wrapper, 'slide-next');

        expect(animation.destroy).toHaveBeenCalledTimes(1);
        expect(wrapper.find('[data-testid="slide-lottie"]').exists()).toBe(false);
    });

    it('pauses when the page is hidden and stays paused when it comes back', async () => {
        const wrapper = mountPlayer(deck(silent(1), silent(2)), { mode: 'autoplay' });
        await flushPromises();
        const visibility = vi.spyOn(document, 'visibilityState', 'get').mockReturnValue('hidden');

        document.dispatchEvent(new Event('visibilitychange'));
        await flushPromises();
        expect(attr(wrapper, 'data-state')).toBe('paused');

        visibility.mockReturnValue('visible');
        document.dispatchEvent(new Event('visibilitychange'));
        vi.advanceTimersByTime(60_000);
        await flushPromises();
        expect(attr(wrapper, 'data-state')).toBe('paused');
        expect(attr(wrapper, 'data-slide')).toBe('1');
    });

    it('lets the parent pause it before a request, and starts a later deck at slide 1 in the kept mode', async () => {
        const wrapper = mountPlayer(deck(silent(1), silent(2)), { mode: 'autoplay' });
        await flushPromises();
        await click(wrapper, 'slide-next');

        (wrapper.vm as unknown as { pause(): void }).pause();
        await flushPromises();
        expect(attr(wrapper, 'data-state')).toBe('paused');

        await wrapper.setProps({ variant: slidesVariant('drawing', [silent(7), silent(8)]) });
        await flushPromises();

        expect(attr(wrapper, 'data-slide')).toBe('1');
        expect(attr(wrapper, 'data-state')).toBe('playing');
        expect(attr(wrapper, 'data-mode')).toBe('autoplay');
    });

    it('plays a generated slide’s narration block instead of showing an audio control', async () => {
        const variant = blocksVariant('primary', everyBlock());
        const wrapper = mountPlayer(variant, { mode: 'manual' });
        await flushPromises();

        expect(attr(wrapper, 'data-source')).toBe('blocks');
        expect(wrapper.get('[role="group"]').get('h3').text()).toBe('পরীক্ষামূলক গুণ');

        await click(wrapper, 'slide-next');
        await click(wrapper, 'slide-next');

        expect(wrapper.find('audio[controls]').exists()).toBe(false);
        expect(el(wrapper, 'slide-narration').attributes('src')).toBe('/api/v1/admin/media/audio/file');
        expect(el(wrapper, 'slide-caption').text()).toBe('অডিওর লিখিত রূপ');
    });
});
