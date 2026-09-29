import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';

import MediaChoice from '@/components/authoring/fields/MediaChoice.vue';
import MediaPicker from '@/components/authoring/MediaPicker.vue';
import { loadLottie } from '@/components/slides/lottie';
import { setContentApi } from '@/composables/useContentApi';
import { useAuthStore } from '@/stores/auth';
import { makeMe } from '@/test-utils/auth';
import {
    AUDIO_ID,
    fakeContentApi,
    IMAGE_ID,
    LOTTIE_ID,
    makeAudioAsset,
    makeLottieAsset,
    makeMediaAsset,
    paginated,
} from '@/test-utils/content';
import { AUTHOR_KEYS } from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

import { fakeLottieFetch, fakeLottiePlayer } from '../../slides/__tests__/lottieFakes';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn() }));

const chosen = ref('');

function mountChoice(kind: 'image' | 'audio' = 'image', keys: string[] = AUTHOR_KEYS) {
    const Host = defineComponent({
        render: () =>
            h(MediaChoice, {
                kind,
                label: 'Image',
                path: 'variants.primary.0.image_media_id',
                errors: {},
                modelValue: chosen.value,
                'onUpdate:modelValue': (value: string) => {
                    chosen.value = value;
                },
            }),
    });
    const mounted = mountWithApp(Host, { locale: 'en', attachTo: document.body });
    useAuthStore(mounted.pinia).user = makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: [{ scope: 'platform', keys }],
    });

    return mounted;
}

function pressTab(shift = false): void {
    document.dispatchEvent(
        new KeyboardEvent('keydown', { key: 'Tab', shiftKey: shift, bubbles: true, cancelable: true }),
    );
}

describe('MediaPicker', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        chosen.value = '';
    });

    afterEach(() => {
        setContentApi(null);
        vi.restoreAllMocks();
    });

    it('opens as a modal dialog, lists stored images and searches by label', async () => {
        const api = fakeContentApi({ media: vi.fn().mockResolvedValue(paginated([makeMediaAsset()])) });
        setContentApi(api);
        const { wrapper } = mountChoice();

        expect(wrapper.text()).toContain('Nothing chosen yet.');
        await wrapper.get('[data-path="variants.primary.0.image_media_id"]').trigger('click');
        await flushPromises();

        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.attributes('aria-modal')).toBe('true');
        expect(dialog.text()).toContain('Choose an image');
        expect(api.media).toHaveBeenCalledWith(
            { kind: 'image', q: undefined, page: 1, per_page: 12 },
            expect.anything(),
        );
        expect(dialog.get('img').attributes('alt')).toBe('');
        expect(document.activeElement).toBe(dialog.get('input[type="search"]').element);

        await dialog.get('input[type="search"]').setValue('  আপেল ');
        await dialog.get('form[role="search"]').trigger('submit');
        await flushPromises();

        expect(api.media).toHaveBeenLastCalledWith(
            { kind: 'image', q: 'আপেল', page: 1, per_page: 12 },
            expect.anything(),
        );
        wrapper.unmount();
    });

    it('keeps focus inside, closes on Escape and returns focus to the button that opened it', async () => {
        setContentApi(fakeContentApi({ media: vi.fn().mockResolvedValue(paginated([makeMediaAsset()])) }));
        const { wrapper } = mountChoice();
        const trigger = wrapper.get('[data-path="variants.primary.0.image_media_id"]');

        (trigger.element as HTMLElement).focus();
        await trigger.trigger('click');
        await flushPromises();

        const dialog = wrapper.get('[role="dialog"]');
        const search = dialog.get('input[type="search"]').element;
        const close = dialog.findAll('button').find((candidate) => candidate.text() === 'Close')!.element;

        // Tab from the last control wraps to the first, and Shift+Tab from the first wraps to the last.
        close.focus();
        pressTab();
        expect(document.activeElement).toBe(search);
        pressTab(true);
        expect(document.activeElement).toBe(close);

        await dialog.trigger('keydown', { key: 'Escape' });
        await flushPromises();

        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(document.activeElement).toBe(trigger.element);
        expect(chosen.value).toBe('');
        wrapper.unmount();
    });

    it('chooses a file, shows its label and offers to change or remove it', async () => {
        setContentApi(fakeContentApi({ media: vi.fn().mockResolvedValue(paginated([makeAudioAsset()])) }));
        const { wrapper } = mountChoice('audio');

        await wrapper.get('[data-path="variants.primary.0.image_media_id"]').trigger('click');
        await flushPromises();
        expect(wrapper.get('[role="dialog"]').text()).toContain('Choose audio');
        await wrapper.get('button[aria-label="Choose পরীক্ষার অডিও"]').trigger('click');
        await flushPromises();

        expect(chosen.value).toBe(AUDIO_ID);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('পরীক্ষার অডিও');
        expect(wrapper.get('[data-path="variants.primary.0.image_media_id"]').text()).toBe('Change');

        await wrapper
            .findAll('button')
            .find((candidate) => candidate.text() === 'Remove file')!
            .trigger('click');
        expect(chosen.value).toBe('');
        wrapper.unmount();
    });

    it('chooses a newly uploaded file at once, and offers no upload without the author permission', async () => {
        const uploaded = makeMediaAsset({ id: IMAGE_ID, label: 'নতুন ছবি' });
        setContentApi(
            fakeContentApi({
                media: vi.fn().mockResolvedValue(paginated([])),
                uploadMedia: vi.fn().mockResolvedValue(uploaded),
            }),
        );
        const { wrapper } = mountChoice();

        await wrapper.get('[data-path="variants.primary.0.image_media_id"]').trigger('click');
        await flushPromises();
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('No stored file matches.');

        const input = dialog.get('input[type="file"]');
        Object.defineProperty(input.element, 'files', {
            value: [new File([new Uint8Array(10)], 'apples.png', { type: 'image/png' })],
        });
        await input.trigger('change');
        await dialog.get('input[name="label"]').setValue('নতুন ছবি');
        await dialog.get('form.authoring-uploader').trigger('submit');
        await flushPromises();

        expect(chosen.value).toBe(IMAGE_ID);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('নতুন ছবি');
        wrapper.unmount();

        document.body.innerHTML = '';
        const reviewer = mountChoice('image', ['platform.content.view', 'platform.content.review']);
        await reviewer.wrapper.get('[data-path="variants.primary.0.image_media_id"]').trigger('click');
        await flushPromises();
        expect(reviewer.wrapper.find('input[type="file"]').exists()).toBe(false);
        reviewer.wrapper.unmount();
    });

    it('lists Lottie animations at their first frame, playing only while the toggle is pressed, and uploads them', async () => {
        const lottie = fakeLottiePlayer();
        vi.mocked(loadLottie).mockResolvedValue(lottie.player);
        const requests = fakeLottieFetch();
        const api = fakeContentApi({ media: vi.fn().mockResolvedValue(paginated([makeLottieAsset()])) });
        setContentApi(api);
        const mounted = mountWithApp(MediaPicker, {
            locale: 'en',
            attachTo: document.body,
            props: { open: true, kind: 'lottie' },
        });
        useAuthStore(mounted.pinia).user = makeMe({
            contexts: [{ type: 'platform', key: 'platform' }],
            permissions: [{ scope: 'platform', keys: AUTHOR_KEYS }],
        });
        await flushPromises();
        await flushPromises();
        const { wrapper } = mounted;

        expect(wrapper.get('h2').text()).toBe('Choose an animation');
        expect(api.media).toHaveBeenCalledWith(
            { kind: 'lottie', q: undefined, page: 1, per_page: 12 },
            expect.anything(),
        );
        expect(requests[0]!.url).toBe(`/api/v1/admin/media/${LOTTIE_ID}/file`);
        lottie.animations[0]!.fire('DOMLoaded');
        await flushPromises();
        const view = wrapper.get('[data-testid="slide-lottie"]');
        expect(view.attributes('data-animation')).toBe('still');
        expect(view.get('[role="img"]').attributes('aria-label')).toBe('পরীক্ষার অ্যানিমেশন');
        expect(lottie.animations[0]!.goToAndStop).toHaveBeenCalledWith(0, true);

        await view.get('button[aria-pressed]').trigger('click');
        await flushPromises();
        expect(view.attributes('data-animation')).toBe('playing');
        expect(view.get('button[aria-pressed]').attributes('aria-pressed')).toBe('true');

        expect(wrapper.get('input[type="file"]').attributes('accept')).toBe('.json,.lottie,application/json');
        expect(wrapper.text()).toContain('Upload an animation');
        wrapper.unmount();
    });
});
