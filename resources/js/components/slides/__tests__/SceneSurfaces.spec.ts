import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { EditorSlide } from '@/api/content';
import LessonPlayer from '@/components/learning/LessonPlayer.vue';
import LessonView from '@/components/lesson/LessonView.vue';
import { setContentApi } from '@/composables/useContentApi';
import { setCurriculumApi } from '@/composables/useCurriculumApi';
import { setLearningApi } from '@/composables/useLearningApi';
import { useAuthStore } from '@/stores/auth';
import { makeMe } from '@/test-utils/auth';
import {
    CONTENT_VERSION_ID,
    fakeContentApi,
    makeEditorSlide,
    makeOwnInReviewVersion,
    makePreview,
} from '@/test-utils/content';
import { AUTHOR_KEYS, fakeCurriculumApi, REVIEWER_KEYS } from '@/test-utils/curriculum';
import {
    fakeLearningApi,
    LEARNING_INSTITUTE_ID,
    makeCheckRound,
    makeConfusionResult,
    makeLearningRun,
    makeRunDelivery,
} from '@/test-utils/learning';
import { makeDelivery, slidesVariant } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { robotScene, sceneSlide } from '../scene/__tests__/sceneFixtures';
import { SCENE_END_HOLD_MS } from '../scene/useSceneRuntime';

/*
 * D-198 / O-16: the learner's run, the library, the reviewer's preview and the read-only version page all play an
 * interactive scene with the same component, from the same delivered shape, so a reviewer plays exactly what a
 * child plays. Each surface is mounted whole here (real pages, real SlidePlayer / SlideDeckView / SceneSlide); only
 * the API is a fake. Every surface plays the same first moves of the robot game, and none of them sends a thing.
 */

const Root = defineComponent({ render: () => h(RouterView) });
const versionPath = `/admin/content-versions/${CONTENT_VERSION_ID}`;

const byId = (wrapper: VueWrapper, id: string) => wrapper.find(`[data-testid="${id}"]`);
const where = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-slide"]').attributes('data-scene-slide');

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
    await flushPromises();
}

async function tap(wrapper: VueWrapper, name: string): Promise<void> {
    await wrapper.get(`[data-testid="scene-slide"] button[aria-label="${name}"]`).trigger('click');
    await flushPromises();
}

/** The title slide's Start button leads to the story slide: the same first move everywhere. */
async function startTheGame(wrapper: VueWrapper): Promise<void> {
    expect(where(wrapper)).toBe('s1');
    await tap(wrapper, 'Start');
    expect(where(wrapper)).toBe('s2');
}

function sceneEditorSlide(): EditorSlide {
    return makeEditorSlide(1, {
        type: 'scene',
        hold_seconds: null,
        loop: false,
        still_frame: null,
        translations: {
            bn: {
                visual_media_id: 'bases1',
                alt: 'Robot mission: the title slide',
                caption: null,
                transcript: null,
                audio_media_id: null,
                scene: robotScene(),
            },
            en: null,
        },
    });
}

/** The admin pages are mounted without the guards, so the permissions only drive what they offer. */
async function open(path: string, keys: string[]) {
    const mounted = mountWithApp(Root, { locale: 'en', attachTo: document.body });
    useAuthStore(mounted.pinia).user = makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: [{ scope: 'platform', keys }],
    });
    await mounted.router.push(path);
    await settle();

    return mounted;
}

describe('an interactive scene on every surface', () => {
    beforeAll(async () => {
        await Promise.all([
            import('@/pages/admin/AdminContentVersionPage.vue'),
            import('@/pages/admin/AdminContentPreviewPage.vue'),
        ]);
    });

    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.reject(new Error('no network in this test'))),
        );
        document.body.innerHTML = '';
    });

    afterEach(() => {
        setLearningApi(null);
        setContentApi(null);
        setCurriculumApi(null);
        vi.useRealTimers();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    describe('the learner’s run', () => {
        function learnerRun() {
            return makeLearningRun({
                lesson: {
                    ...makeRunDelivery(),
                    variants: [
                        {
                            variant: 'primary',
                            blocks: [],
                            deck: { source: 'slides', slides: [sceneSlide(robotScene())] },
                        },
                    ],
                },
            });
        }

        function mountRun() {
            return mountWithApp(LessonPlayer, {
                locale: 'en',
                props: { run: learnerRun(), instituteId: LEARNING_INSTITUTE_ID },
                attachTo: document.body,
            }).wrapper;
        }

        it('plays at once, with no start card, and the lesson goes on at Continue without a request', async () => {
            const api = fakeLearningApi();
            setLearningApi(api);
            const wrapper = mountRun();
            await settle();

            const player = wrapper.get('[data-testid="slide-player"]');
            expect(player.find('[data-testid="slide-start-autoplay"]').exists()).toBe(false);
            expect(player.find('[data-testid="slide-start-manual"]').exists()).toBe(false);
            expect(player.attributes('data-state')).not.toBe('choosing');
            expect(player.attributes('data-mode')).toBe('manual');

            await startTheGame(wrapper);
            await tap(wrapper, 'Start');
            expect(where(wrapper)).toBe('s3');

            // Before the last slide the child is asked once; Yes is what leaves the game.
            await byId(wrapper, 'slide-continue').trigger('click');
            expect(byId(wrapper, 'scene-leave').exists()).toBe(true);
            expect(byId(wrapper, 'slide-end').exists()).toBe(false);
            await byId(wrapper, 'scene-leave-yes').trigger('click');
            await settle();

            expect(byId(wrapper, 'slide-end').exists()).toBe(true);
            expect(byId(wrapper, 'scene-slide').exists()).toBe(false);
            Object.values(api).forEach((method) => expect(method).not.toHaveBeenCalled());
            expect(fetch).not.toHaveBeenCalled();
        });

        it('leaves the scene when a tap ends it, as Continue does', async () => {
            setLearningApi(fakeLearningApi());
            const wrapper = mountRun();
            await settle();

            // s1 -> s2 -> s3 -> s4 (right answer) -> s5 (Next) -> Finish ends the scene.
            await startTheGame(wrapper);
            await tap(wrapper, 'Start');
            await tap(wrapper, '৭৭৮');
            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('s5');
            await tap(wrapper, 'Finish');
            await settle();

            expect(byId(wrapper, 'slide-end').exists()).toBe(true);
            expect(byId(wrapper, 'scene-slide').exists()).toBe(false);
        });

        /** Plays the robot game to its last slide and ends it with the closing tap, as a child's finger does. */
        async function playToTheEnd(wrapper: VueWrapper): Promise<void> {
            await startTheGame(wrapper);
            await tap(wrapper, 'Start');
            await tap(wrapper, '৭৭৮');
            await tap(wrapper, 'Next');
            expect(where(wrapper)).toBe('s5');
            await tap(wrapper, 'Finish');
            await settle();
            expect(byId(wrapper, 'slide-end').exists()).toBe(true);
        }

        const pageBar = (wrapper: VueWrapper) => byId(wrapper, 'explain-again').element.closest('.learn-explain-bar');

        it('holds the end card’s buttons and the bar below the player for a moment after the closing tap (P3-3)', async () => {
            vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
            setLearningApi(fakeLearningApi());
            const wrapper = mountRun();
            await settle();
            await playToTheEnd(wrapper);

            // the card holds its copy of the bar; the page's own bar is below it: both ignore a finger
            const copy = wrapper.get('[data-testid="slide-end"] .learn-explain-bar').element;
            expect(copy.closest('.slide-end-hold')).not.toBeNull();
            expect(pageBar(wrapper)?.classList.contains('slide-end-hold')).toBe(true);
            expect(wrapper.get('[data-testid="slide-controls-scene"]').classes()).toContain('slide-end-hold');

            await vi.advanceTimersByTimeAsync(SCENE_END_HOLD_MS - 1);
            expect(pageBar(wrapper)?.classList.contains('slide-end-hold')).toBe(true);

            await vi.advanceTimersByTimeAsync(1);
            expect(pageBar(wrapper)?.classList.contains('slide-end-hold')).toBe(false);
            expect(copy.closest('.slide-end-hold')).toBeNull();
            expect(wrapper.find('.slide-end-hold').exists()).toBe(false);
        });

        it('holds the page’s “back to questions” row too when the explanation is shown again during the check', async () => {
            vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
            setLearningApi(fakeLearningApi());
            const wrapper = mountWithApp(LessonPlayer, {
                locale: 'en',
                props: {
                    run: makeLearningRun({
                        status: 'checking',
                        rounds_used: 1,
                        round: makeCheckRound(),
                        lesson: learnerRun().lesson,
                    }),
                    instituteId: LEARNING_INSTITUTE_ID,
                },
                attachTo: document.body,
            }).wrapper;
            await settle();

            // “Show the explanation again”: the deck is shown beside the open round, with its own “back to questions” row
            await byId(wrapper, 'explanation-again').trigger('click');
            await settle();
            expect(byId(wrapper, 'lesson-player').attributes('data-substage')).toBe('explain');
            expect(byId(wrapper, 'explain-again').exists()).toBe(false);

            await playToTheEnd(wrapper);

            const row = byId(wrapper, 'back-to-questions').element.closest('.p-actions');
            expect(row).not.toBeNull();
            expect(row?.classList.contains('slide-end-hold')).toBe(true);
            // the end card holds its own copy of the button: that one is inside the held card
            expect(
                wrapper.get('[data-testid="slide-end"] .p-actions').element.closest('.slide-end-hold'),
            ).not.toBeNull();

            await vi.advanceTimersByTimeAsync(SCENE_END_HOLD_MS - 1);
            expect(row?.classList.contains('slide-end-hold')).toBe(true);

            await vi.advanceTimersByTimeAsync(1);
            expect(row?.classList.contains('slide-end-hold')).toBe(false);
            expect(wrapper.find('.slide-end-hold').exists()).toBe(false);
        });

        it('does not hold the keyboard or a screen reader: “I didn’t understand” answers at once in the hold', async () => {
            vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
            const explainAgain = vi.fn().mockResolvedValue(makeConfusionResult());
            setLearningApi(fakeLearningApi({ explainAgain }));
            const wrapper = mountRun();
            await settle();
            await playToTheEnd(wrapper);
            expect(pageBar(wrapper)?.classList.contains('slide-end-hold')).toBe(true);

            await byId(wrapper, 'explain-again').trigger('click');
            await flushPromises();

            expect(explainAgain).toHaveBeenCalledTimes(1);
        });

        it('keeps “I didn’t understand” beside the game and stops the animations before it asks', async () => {
            let answer!: (value: ReturnType<typeof makeConfusionResult>) => void;
            const explainAgain = vi.fn(
                () =>
                    new Promise<ReturnType<typeof makeConfusionResult>>((resolve) => {
                        answer = resolve;
                    }),
            );
            setLearningApi(fakeLearningApi({ explainAgain }));
            const wrapper = mountRun();
            await settle();

            const toggle = () => wrapper.get('[data-testid="scene-animations-toggle"]');
            expect(toggle().attributes('aria-pressed')).toBe('false');

            await byId(wrapper, 'explain-again').trigger('click');
            await flushPromises();

            expect(explainAgain).toHaveBeenCalledTimes(1);
            expect(toggle().attributes('aria-pressed')).toBe('true');
            answer(makeConfusionResult());
            await settle();
        });
    });

    describe('the library', () => {
        it('shows the scene as the playable component, without a start card or a narration player', async () => {
            const delivery = makeDelivery({ variants: [slidesVariant('primary', [sceneSlide(robotScene())])] });
            const wrapper = mountWithApp(LessonView, {
                locale: 'en',
                props: { delivery },
                attachTo: document.body,
            }).wrapper;
            await settle();

            const deck = wrapper.get('[data-testid="slide-deck-view"]');
            expect(deck.findAll('[data-testid="scene-slide"]')).toHaveLength(1);
            expect(deck.find('audio').exists()).toBe(false);
            expect(wrapper.find('[data-testid="slide-start-autoplay"]').exists()).toBe(false);

            await startTheGame(wrapper);
            expect(fetch).not.toHaveBeenCalled();
        });
    });

    describe('the reviewer’s preview', () => {
        const preview = () => makePreview({ variants: [slidesVariant('primary', [sceneSlide(robotScene())])] });

        it('lists the scene as the same component in the lesson view', async () => {
            setContentApi(fakeContentApi({ preview: vi.fn().mockResolvedValue(preview()) }));
            const { wrapper } = await open(`${versionPath}/preview`, ['platform.content.view']);

            expect(wrapper.get('[data-testid="slide-deck-view"]').findAll('[data-testid="scene-slide"]')).toHaveLength(
                1,
            );
            await startTheGame(wrapper);
            wrapper.unmount();
        });

        it('plays the scene in the slide player exactly as a child does, with no start card', async () => {
            setContentApi(fakeContentApi({ preview: vi.fn().mockResolvedValue(preview()) }));
            const { wrapper } = await open(`${versionPath}/preview?view=slides`, ['platform.content.view']);

            const player = wrapper.get('[data-testid="slide-player"]');
            expect(player.find('[data-testid="slide-start-autoplay"]').exists()).toBe(false);
            expect(player.attributes('data-mode')).toBe('manual');
            expect(player.findAll('[data-testid="scene-slide"]')).toHaveLength(1);
            expect(player.find('[data-testid="slide-continue"]').exists()).toBe(true);

            await startTheGame(wrapper);
            expect(fetch).not.toHaveBeenCalled();
            wrapper.unmount();
        });

        it('holds the end card for a moment after the closing tap, exactly as the learner’s run does (P3-3)', async () => {
            vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
            setContentApi(fakeContentApi({ preview: vi.fn().mockResolvedValue(preview()) }));
            const { wrapper } = await open(`${versionPath}/preview?view=slides`, ['platform.content.view']);

            await startTheGame(wrapper);
            await tap(wrapper, 'Start');
            await tap(wrapper, '৭৭৮');
            await tap(wrapper, 'Next');
            await tap(wrapper, 'Finish');
            await settle();

            const card = wrapper.get('[data-testid="slide-end"]');
            expect(card.classes()).toContain('slide-end-hold');
            expect(wrapper.get('[data-testid="slide-controls-scene"]').classes()).toContain('slide-end-hold');

            await vi.advanceTimersByTimeAsync(SCENE_END_HOLD_MS);
            expect(wrapper.get('[data-testid="slide-end"]').classes()).not.toContain('slide-end-hold');
            wrapper.unmount();
        });
    });

    describe('the read-only version page', () => {
        it('shows the scene of a version that cannot be edited as the playable component', async () => {
            const version = makeOwnInReviewVersion({
                slides: {
                    primary: [sceneEditorSlide()],
                    simpler_words: [],
                    drawing: [],
                    real_life: [],
                    small_steps: [],
                },
            });
            setContentApi(fakeContentApi({ version: vi.fn().mockResolvedValue(version) }));
            setCurriculumApi(fakeCurriculumApi());
            const { wrapper } = await open(versionPath, [...new Set([...AUTHOR_KEYS, ...REVIEWER_KEYS])]);

            const slides = wrapper.get('[data-testid="slides-read-only"]');
            expect(slides.findAll('[data-testid="scene-slide"]')).toHaveLength(1);
            expect(slides.find('[data-testid="slide-deck-view"]').exists()).toBe(true);
            // The scene’s pictures come from the Studio’s media URLs of the version.
            expect(slides.get('[data-testid="scene-base"]').attributes('src')).toBe('/api/v1/admin/media/bases1/file');

            await startTheGame(wrapper);
            expect(fetch).not.toHaveBeenCalled();
            wrapper.unmount();
        });
    });
});
