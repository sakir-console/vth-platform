import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import SceneDeckImporter from '@/components/authoring/slides/SceneDeckImporter.vue';
import { setContentApi } from '@/composables/useContentApi';
import { fakeContentApi } from '@/test-utils/content';
import { mountWithApp } from '@/test-utils/mount';

/**
 * The converter and the uploader are lazy chunks, loaded when a file is chosen. When one cannot be loaded (a lost
 * connection, a Studio page left open through an update) the author is told so, in its own words, and the same file
 * is tried again with one button: it must not be worded as a broken PowerPoint file.
 */
const chunk = vi.hoisted(() => ({ broken: true }));

vi.mock('@/components/authoring/slides/scene/convert', () => {
    if (chunk.broken) {
        throw new TypeError('Failed to fetch dynamically imported module');
    }

    return {
        // The converter itself is not under test: it refuses the file the way a file without slides is refused.
        convertPptxToScene: vi.fn(async () => {
            throw Object.assign(new Error('SceneNoSlides'), { kind: 'SceneNoSlides' });
        }),
    };
});

const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

async function settle(): Promise<void> {
    for (let round = 0; round < 5; round++) {
        await flushPromises();
    }
}

function mountImporter(locale: 'bn' | 'en' = 'en') {
    return mountWithApp(SceneDeckImporter, {
        locale,
        props: { lang: 'bn', scene: null },
        attachTo: document.body,
    });
}

async function choose(wrapper: ReturnType<typeof mountImporter>['wrapper'], file: File): Promise<void> {
    const input = wrapper.get('[data-testid="scene-file"]');
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
    await input.trigger('change');
    await settle();
}

describe('SceneDeckImporter when its code cannot be loaded', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        chunk.broken = true;
        setContentApi(fakeContentApi());
    });

    afterEach(() => {
        setContentApi(null);
    });

    it('says the tools could not be loaded, not that the file cannot be read, and keeps the file for another try', async () => {
        const { wrapper } = mountImporter();
        const file = new File(['PK'], 'robot.pptx', { type: PPTX });

        await choose(wrapper, file);

        const message = wrapper.get('[data-testid="scene-error"]').text();
        expect(message).toBe(
            'The tools for opening PowerPoint files could not be loaded. Your file is fine. Check your connection and press “Try again”, or reload the page.',
        );
        expect(message).not.toContain('cannot be read');
        expect(wrapper.get('[data-testid="scene-error"]').attributes('role')).toBe('alert');
        expect(wrapper.get('[data-testid="scene-retry"]').text()).toBe('Try again');
        expect(wrapper.get('[data-testid="scene-pick"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-testid="scene-importer"]').attributes('data-state')).toBe('idle');
        expect(wrapper.find('[data-testid="scene-cancel"]').exists()).toBe(false);
    });

    it('says it in Bangla too', async () => {
        const { wrapper, i18n } = mountImporter('bn');

        await choose(wrapper, new File(['PK'], 'robot.pptx', { type: PPTX }));

        expect(wrapper.get('[data-testid="scene-error"]').text()).toBe(
            i18n.global.t('authoring.scene.errors.SceneToolsUnavailable'),
        );
        expect(wrapper.get('[data-testid="scene-error"]').text()).toContain('আপনার ফাইলে কোনো সমস্যা নেই');
        expect(wrapper.get('[data-testid="scene-retry"]').text()).toBe('আবার চেষ্টা করুন');
    });

    // Last: once the chunk has loaded, the module registry keeps it.
    it('works on the next try when the tools load, with the same file and without the chooser', async () => {
        const { wrapper } = mountImporter();
        const file = new File(['PK'], 'robot.pptx', { type: PPTX });
        const read = vi.spyOn(file, 'arrayBuffer');

        await choose(wrapper, file);
        expect(wrapper.find('[data-testid="scene-retry"]').exists()).toBe(true);

        // The connection is back: the chunk loads, and the converter answers (here: its own refusal).
        chunk.broken = false;
        await wrapper.get('[data-testid="scene-retry"]').trigger('click');
        await settle();

        expect(read).toHaveBeenCalledTimes(1);
        expect(wrapper.get('[data-testid="scene-error"]').text()).toBe('This file has no slides that can be used.');
        expect(wrapper.find('[data-testid="scene-retry"]').exists()).toBe(false);
    });
});
