import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import MediaUploader from '@/components/authoring/MediaUploader.vue';
import { setContentApi } from '@/composables/useContentApi';
import { apiError } from '@/test-utils/auth';
import { fakeContentApi, makeMediaAsset } from '@/test-utils/content';
import { mountWithApp } from '@/test-utils/mount';

const MB = 1024 * 1024;

function mountUploader(kind: 'image' | 'audio' | null = null) {
    return mountWithApp(MediaUploader, { locale: 'en', attachTo: document.body, props: { kind } });
}

async function choose(wrapper: VueWrapper, name: string, size: number): Promise<File> {
    const file = new File([new Uint8Array(1)], name);
    Object.defineProperty(file, 'size', { value: size });
    const input = wrapper.get('input[type="file"]');
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
    await input.trigger('change');

    return file;
}

function errorFor(wrapper: VueWrapper, selector: string): string {
    const ids = wrapper.get(selector).attributes('aria-describedby')?.split(' ') ?? [];

    return ids.map((id) => document.getElementById(id)?.textContent ?? '').join(' ');
}

describe('MediaUploader', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    afterEach(() => {
        setContentApi(null);
        vi.restoreAllMocks();
    });

    it('refuses a missing file, a wrong type, an oversized file and a missing label before sending', async () => {
        const api = fakeContentApi();
        setContentApi(api);
        const { wrapper } = mountUploader();

        await wrapper.get('form').trigger('submit');
        expect(errorFor(wrapper, 'input[type="file"]')).toContain('Choose a file.');
        expect(errorFor(wrapper, 'input[name="label"]')).toContain('Give the file a label of 1 to 120 characters.');

        await choose(wrapper, 'lesson.pdf', 100);
        await wrapper.get('input[name="label"]').setValue('পরীক্ষার ফাইল');
        await wrapper.get('form').trigger('submit');
        expect(errorFor(wrapper, 'input[type="file"]')).toContain('Choose a PNG, JPEG or MP3 file.');

        await choose(wrapper, 'photo.JPG', 5 * MB + 1);
        await wrapper.get('form').trigger('submit');
        expect(errorFor(wrapper, 'input[type="file"]')).toContain('This file is too large.');

        await choose(wrapper, 'voice.mp3', 4 * MB + 1);
        await wrapper.get('form').trigger('submit');
        expect(errorFor(wrapper, 'input[type="file"]')).toContain('This file is too large.');
        expect(wrapper.get('input[type="file"]').attributes('aria-invalid')).toBe('true');

        expect(api.uploadMedia).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('only accepts the kind it was opened for', async () => {
        setContentApi(fakeContentApi());
        const { wrapper } = mountUploader('audio');

        expect(wrapper.get('input[type="file"]').attributes('accept')).toBe('.mp3,audio/mpeg');
        await choose(wrapper, 'apples.png', 100);
        await wrapper.get('input[name="label"]').setValue('ছবি');
        await wrapper.get('form').trigger('submit');

        expect(errorFor(wrapper, 'input[type="file"]')).toContain('Choose an MP3 file.');
        wrapper.unmount();
    });

    it('uploads the file with its trimmed label and announces it', async () => {
        const asset = makeMediaAsset({ label: 'পরীক্ষার ছবি' });
        const api = fakeContentApi({ uploadMedia: vi.fn().mockResolvedValue(asset) });
        setContentApi(api);
        const { wrapper } = mountUploader('image');

        const file = await choose(wrapper, 'apples.png', 2 * MB);
        await wrapper.get('input[name="label"]').setValue('  পরীক্ষার ছবি ');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.uploadMedia).toHaveBeenCalledWith(file, 'পরীক্ষার ছবি');
        expect(wrapper.emitted('uploaded')).toEqual([[asset]]);
        expect(wrapper.get('[role="status"]').text()).toBe('পরীক্ষার ছবি has been uploaded.');
        expect((wrapper.get('input[name="label"]').element as HTMLInputElement).value).toBe('');
        wrapper.unmount();
    });

    it('shows the server refusal of the file at the field, and a storage failure as a message', async () => {
        const api = fakeContentApi({
            uploadMedia: vi
                .fn()
                .mockRejectedValueOnce(
                    apiError(422, 'validation.failed', {}, { file: ['The file is not a valid image or recording.'] }),
                )
                .mockRejectedValueOnce(apiError(503, 'media.storage_failed')),
        });
        setContentApi(api);
        const { wrapper } = mountUploader();

        await choose(wrapper, 'broken.png', 100);
        await wrapper.get('input[name="label"]').setValue('ভাঙা ছবি');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(errorFor(wrapper, 'input[type="file"]')).toContain('The file is not a valid image or recording.');
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toBe('The file could not be stored. Please try again.');
        expect(wrapper.emitted('uploaded')).toBeUndefined();
        wrapper.unmount();
    });
});
