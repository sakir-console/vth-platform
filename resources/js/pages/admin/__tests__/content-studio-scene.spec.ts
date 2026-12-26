import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { baseOf, makeBusyScene, makeScene, makeSceneRow } from '@/components/authoring/__tests__/sceneFixtures';
import type { DeliveredScene } from '@/components/slides/scene/types';
import { setContentApi } from '@/composables/useContentApi';
import { setCurriculumApi } from '@/composables/useCurriculumApi';
import { useAuthStore } from '@/stores/auth';
import { apiError, makeMe } from '@/test-utils/auth';
import {
    CONTENT_VERSION_ID,
    fakeContentApi,
    makeContentVersion,
    makeEditorSlide,
    makeMediaAsset,
    makeOwnInReviewVersion,
    makePreview,
} from '@/test-utils/content';
import { AUTHOR_KEYS, CURRENT_VERSION_ID, fakeCurriculumApi, makeVersionDetail } from '@/test-utils/curriculum';
import { makeMedia, slidesVariant } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn() }));

/**
 * A PowerPoint deck (owner decision O-16) on the Studio's pages: what the author's save refuses before sending, what
 * the server's refusal points at, and the text a screen reader will say for each slide, listed for the four-eyes
 * reviewer on the read-only version and on the preview.
 */
const Root = defineComponent({ render: () => h(RouterView) });
const versionPath = `/admin/content-versions/${CONTENT_VERSION_ID}`;
const outline = () => makeVersionDetail({ id: CURRENT_VERSION_ID, status: 'published' });
const noSlides = { primary: [], simpler_words: [], drawing: [], real_life: [], small_steps: [] };

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
    await flushPromises();
}

async function open(path: string, keys: string[] = AUTHOR_KEYS) {
    const mounted = mountWithApp(Root, { locale: 'en', attachTo: document.body });
    useAuthStore(mounted.pinia).user = makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: [{ scope: 'platform', keys }],
    });
    await mounted.router.push(path);
    await settle();

    return mounted;
}

function deliveredScene(slides: number): DeliveredScene {
    const scene = makeBusyScene();
    scene.slides.splice(slides);
    const media: DeliveredScene['media'] = {};

    for (const slide of scene.slides) {
        media[slide.base] = makeMedia({ id: slide.base, width: 1280, height: 720, url: `/media/${slide.base}` });
        slide.layers.forEach((layer) => {
            media[layer.media] = makeMedia({ id: layer.media, url: `/media/${layer.media}` });
        });
    }

    return { ...scene, media };
}

describe('PowerPoint decks on the lesson studio pages', () => {
    beforeAll(async () => {
        await Promise.all([
            import('@/pages/admin/AdminContentVersionPage.vue'),
            import('@/pages/admin/AdminContentPreviewPage.vue'),
        ]);
    });

    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        document.body.innerHTML = '';
    });

    afterEach(() => {
        setContentApi(null);
        setCurriculumApi(null);
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('saves a deck as one scene row with no timing, caption or narration', async () => {
        const version = makeContentVersion({
            slides: { ...noSlides, real_life: [makeSceneRow(1, makeBusyScene())] },
            media: [makeMediaAsset({ id: baseOf(1) })],
        });
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(version),
            saveDocument: vi.fn().mockResolvedValue(version),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();

        const [, input] = api.saveDocument.mock.calls[0]!;
        expect(input.slides.real_life).toHaveLength(1);
        expect(input.slides.real_life[0]).toMatchObject({
            type: 'scene',
            hold_seconds: null,
            loop: false,
            still_frame: null,
            translations: {
                bn: { visual_media_id: baseOf(1), caption: null, transcript: null, audio_media_id: null },
                en: null,
            },
        });
        expect(input.slides.real_life[0].translations.bn.scene.slides).toHaveLength(3);
        wrapper.unmount();
    });

    it('refuses, before sending, a deck that shares its way of explaining or has English without its file', async () => {
        const english = makeSceneRow(1, makeScene({ slides: 2 }));
        english.translations.en = { ...english.translations.bn!, scene: null };
        const version = makeContentVersion({
            slides: {
                ...noSlides,
                real_life: [makeSceneRow(1), makeEditorSlide(2)],
                small_steps: [english],
            },
            media: [makeMediaAsset({ id: baseOf(1) })],
        });
        const api = fakeContentApi({ version: vi.fn().mockResolvedValue(version) });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();

        expect(api.saveDocument).not.toHaveBeenCalled();
        const summary = wrapper.get('[data-testid="error-summary"]').text();
        expect(summary).toContain('A PowerPoint deck must be the only slide of its way of explaining.');
        expect(summary).toContain('Choose the English PowerPoint file, or remove English.');
        wrapper.unmount();
    });

    it('shows a refusal of the server on the deck’s file, not on a field that is not there', async () => {
        const version = makeContentVersion({
            slides: { ...noSlides, real_life: [makeSceneRow(1)] },
            media: [makeMediaAsset({ id: baseOf(1) })],
        });
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(version),
            saveDocument: vi.fn().mockRejectedValue(
                apiError(
                    422,
                    'validation.failed',
                    {},
                    {
                        'slides.real_life.0.translations.bn.scene.slides.1.base': ['A picture is not available.'],
                    },
                ),
            ),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();

        expect(wrapper.get('[data-testid="error-summary"]').text()).toContain(
            'With real-life examples · Slide 1 · Bangla · PowerPoint file · Slide 2 · Slide picture: A picture is not available.',
        );
        expect(wrapper.get('[data-testid="scene-problems"]').text()).toBe(
            'Slide 2 · Slide picture: A picture is not available.',
        );
        wrapper.unmount();
    });

    it('lists what a screen reader says for each slide under the deck a reviewer reads', async () => {
        const version = makeOwnInReviewVersion({
            slides: { ...noSlides, real_life: [makeSceneRow(1, makeBusyScene())] },
            media: [makeMediaAsset({ id: baseOf(1), url: '/media/base-1' })],
        });
        setContentApi(fakeContentApi({ version: vi.fn().mockResolvedValue(version) }));
        setCurriculumApi(fakeCurriculumApi());
        const { wrapper } = await open(versionPath, [...AUTHOR_KEYS, 'platform.content.review']);

        const section = wrapper.get('[data-testid="slides-read-only"]');
        const strip = section.get('[data-testid="scene-strip"]');
        expect(strip.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(3);
        expect(strip.get('[data-testid="scene-strip-slide"] img').attributes('src')).toBe('/media/base-1');
        expect(section.findAll('[data-testid="scene-alt"]').map((alt) => alt.text())).toEqual([
            'Slide 1: স্লাইড 1-এর বর্ণনা',
            'Slide 2: স্লাইড 2-এর বর্ণনা',
            'Slide 3: স্লাইড 3-এর বর্ণনা',
        ]);
        expect(section.get('[data-testid="scene-alts"]').text()).toContain('What a screen reader says');
        // The lesson summary counts the child’s slides, not the one row.
        expect(wrapper.get('[data-testid="lesson-summary"]').text()).toContain('3 slides');
        wrapper.unmount();
    });

    it('lists what a screen reader says for each slide under the player in the preview as slides', async () => {
        const preview = makePreview({
            variants: [
                slidesVariant('real_life', [
                    {
                        kind: 'scene',
                        index: 1,
                        key: 'scene-1',
                        hold_ms: 0,
                        alt: 'স্লাইড 1-এর বর্ণনা',
                        scene: deliveredScene(2),
                    },
                ]),
            ],
        });
        setContentApi(fakeContentApi({ preview: vi.fn().mockResolvedValue(preview) }));
        const { wrapper } = await open(`${versionPath}/preview?view=slides`, ['platform.content.view']);

        const section = wrapper.get('[data-testid="preview-slides"]');
        expect(section.find('[data-testid="slide-player"]').exists()).toBe(true);
        expect(section.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(2);
        expect(section.findAll('[data-testid="scene-alt"]').map((alt) => alt.text())).toEqual([
            'Slide 1: স্লাইড 1-এর বর্ণনা',
            'Slide 2: স্লাইড 2-এর বর্ণনা',
        ]);
        wrapper.unmount();
    });
});
