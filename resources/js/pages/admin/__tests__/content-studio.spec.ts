import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { loadLottie } from '@/components/slides/lottie';
import { setContentApi } from '@/composables/useContentApi';
import { setCurriculumApi } from '@/composables/useCurriculumApi';
import { useAuthStore } from '@/stores/auth';
import { apiError, makeMe } from '@/test-utils/auth';
import {
    CONTENT_ID,
    CONTENT_VERSION_ID,
    fakeContentApi,
    makeAudioAsset,
    makeAvailableMisconception,
    makeCheckQuestion,
    makeContentRow,
    makeContentVersion,
    makeEditorSlide,
    makeLottieAsset,
    makeMediaAsset,
    makeOwnInReviewVersion,
    makePreview,
    makePreviewQuestion,
    NEXT_VERSION_ID,
    paginated,
} from '@/test-utils/content';
import {
    AUTHOR_KEYS,
    CONCEPT_MULTIPLY_ID,
    CURRENT_VERSION_ID,
    CURRICULUM_ID,
    EXERCISE_NODE_ID,
    fakeCurriculumApi,
    LEVEL,
    makeOffering,
    makeVersionDetail,
    makeVersionSummary,
    MATHS,
    MISCONCEPTION_ONE_ID,
    MISCONCEPTION_THREE_ID,
    MISCONCEPTION_TWO_ID,
    REVIEWER_KEYS,
    TOPIC_NODE_ID,
} from '@/test-utils/curriculum';
import {
    blocksVariant,
    everyBlock,
    fixtureId,
    makeDelivery,
    makeImageSlide,
    slidesVariant,
} from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { fakeLottieFetch, fakeLottiePlayer } from '../../../components/slides/__tests__/lottieFakes';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn() }));

const Root = defineComponent({ render: () => h(RouterView) });
const WAIT = { timeout: 5000 };
const DUAL_KEYS = [...new Set([...AUTHOR_KEYS, ...REVIEWER_KEYS])];

/** The pages are mounted without the guards, so the permissions only drive what they offer. */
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

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
    await flushPromises();
}

function button(wrapper: VueWrapper, label: string) {
    const found = wrapper.findAll('button').find((candidate) => candidate.text() === label);

    if (found === undefined) {
        throw new Error(`No button "${label}"`);
    }

    return found;
}

const versionPath = `/admin/content-versions/${CONTENT_VERSION_ID}`;
const outline = () => makeVersionDetail({ id: CURRENT_VERSION_ID, status: 'published' });

describe('lesson studio pages', () => {
    // Pages are imported lazily by the router; load them once so navigations settle quickly under load.
    beforeAll(async () => {
        await Promise.all([
            import('@/pages/admin/AdminContentsPage.vue'),
            import('@/pages/admin/AdminContentNewPage.vue'),
            import('@/pages/admin/AdminContentVersionPage.vue'),
            import('@/pages/admin/AdminContentPreviewPage.vue'),
            import('@/pages/admin/AdminMediaPage.vue'),
            import('@/pages/admin/AdminReviewPage.vue'),
        ]);
    });

    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        document.body.innerHTML = '';
        vi.mocked(loadLottie).mockResolvedValue(fakeLottiePlayer().player);
        fakeLottieFetch();
    });

    afterEach(() => {
        setContentApi(null);
        setCurriculumApi(null);
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('lists lessons with the outdated marker and filters them', async () => {
        const api = fakeContentApi({ contents: vi.fn().mockResolvedValue(paginated([makeContentRow()])) });
        setContentApi(api);
        const { wrapper } = await open('/admin/contents');

        expect(wrapper.get('h1').text()).toBe('Lessons');
        const table = wrapper.get('[data-testid="contents-table"]');
        expect(table.text()).toContain('Test multiplication lesson');
        expect(table.text()).toContain('Chapter 4 · Test topic 1 · Page 28 · Problem 3');
        expect(table.get('[data-testid="outdated"]').text()).toBe('Written for an older curriculum version');
        expect(wrapper.find('a[href="/admin/contents/new"]').exists()).toBe(true);

        await wrapper.get('select[name="status"]').setValue('in_review');
        await wrapper.get('select[name="kind"]').setValue('lesson');
        await wrapper.get('input[name="q"]').setValue(' গুণ ');
        await wrapper.get('form[role="search"]').trigger('submit');
        await settle();

        expect(api.contents).toHaveBeenLastCalledWith(
            { status: 'in_review', kind: 'lesson', anchor: undefined, q: 'গুণ', page: 1 },
            expect.anything(),
        );
        wrapper.unmount();
    });

    it('starts a new lesson from a class and subject, a topic, a problem and a concept', async () => {
        const offering = makeOffering({
            curriculum: {
                id: CURRICULUM_ID,
                current_version: makeVersionSummary({ id: CURRENT_VERSION_ID, status: 'published' }),
                open_version: null,
            },
            allowed_actions: { create_curriculum: false },
        });
        const other = makeOffering({
            subject: { id: fixtureId('ENG'), key: 'english', name: 'ইংরেজি', name_en: 'English' },
        });
        const curriculumApi = fakeCurriculumApi({
            offerings: vi.fn().mockResolvedValue([offering, other]),
            version: vi.fn().mockResolvedValue(outline()),
        });
        const api = fakeContentApi({
            createContent: vi.fn().mockResolvedValue(makeContentVersion()),
            version: vi.fn().mockResolvedValue(makeContentVersion()),
        });
        setCurriculumApi(curriculumApi);
        setContentApi(api);
        const { wrapper, router } = await open('/admin/contents/new');

        expect(wrapper.get('h1').text()).toBe('New lesson');
        await wrapper.get('select[name="level"]').setValue(LEVEL.id);
        await wrapper.get('select[name="subject"]').setValue(fixtureId('ENG'));
        await settle();
        expect(wrapper.text()).toContain('has no published curriculum yet');
        expect(wrapper.find('[data-testid="create-lesson"]').exists()).toBe(false);

        await wrapper.get('select[name="subject"]').setValue(MATHS.id);
        await settle();
        expect(curriculumApi.version).toHaveBeenCalledWith(CURRENT_VERSION_ID);

        // Nothing is sent until the required choices are made.
        await wrapper.get('[data-testid="new-lesson-form"]').trigger('submit');
        expect(api.createContent).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Please fill this in.');

        await wrapper.get('select[name="curriculum_topic_id"]').setValue(TOPIC_NODE_ID);
        await wrapper.get('select[name="curriculum_exercise_id"]').setValue(EXERCISE_NODE_ID);
        await wrapper.get(`input[value="${CONCEPT_MULTIPLY_ID}"]`).setValue(true);
        await wrapper.get('input[name="title.bn"]').setValue('পরীক্ষামূলক গুণের পাঠ');
        await wrapper.get('[data-testid="new-lesson-form"]').trigger('submit');
        await settle();

        expect(api.createContent).toHaveBeenCalledWith({
            curriculum_id: CURRICULUM_ID,
            kind: 'lesson',
            anchor: 'topic',
            curriculum_topic_id: TOPIC_NODE_ID,
            curriculum_exercise_id: EXERCISE_NODE_ID,
            learning_concept_ids: [CONCEPT_MULTIPLY_ID],
            title: { bn: 'পরীক্ষামূলক গুণের পাঠ', en: null },
        });
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('admin-content-version'), WAIT);
        expect(router.currentRoute.value.params.contentVersionId).toBe(CONTENT_VERSION_ID);
        wrapper.unmount();
    });

    it('saves the document pinned to its version, shows field errors and reloads after a conflict', async () => {
        const saved = makeContentVersion({ version: 4, title: { bn: 'নতুন শিরোনাম', en: null } });
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(makeContentVersion()),
            saveDocument: vi
                .fn()
                .mockResolvedValueOnce(saved)
                .mockRejectedValueOnce(
                    apiError(
                        422,
                        'validation.failed',
                        {},
                        {
                            'variants.primary.2.translations.bn.alt': ['The alternative text is too long.'],
                        },
                    ),
                )
                .mockRejectedValueOnce(apiError(409, 'resource.conflict', { version: 5 })),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        expect(wrapper.get('h1').text()).toBe('পরীক্ষামূলক গুণের পাঠ: version 1');
        expect(wrapper.text()).toContain('All changes are saved.');
        await wrapper.get('input[name="title.bn"]').setValue('নতুন শিরোনাম');
        expect(wrapper.text()).toContain('There are unsaved changes.');

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();

        const [id, input] = api.saveDocument.mock.calls[0]!;
        expect(id).toBe(CONTENT_VERSION_ID);
        expect(input).toMatchObject({
            version: 3,
            title: { bn: 'নতুন শিরোনাম', en: null },
            curriculum_topic_id: TOPIC_NODE_ID,
            curriculum_exercise_id: EXERCISE_NODE_ID,
            learning_concept_ids: [CONCEPT_MULTIPLY_ID],
            page_start: 27,
            page_end: 28,
            estimated_minutes: 10,
        });
        expect(input.variants.primary.map((block: { id: string }) => block.id)).toEqual([
            fixtureId('BK', 1),
            fixtureId('BK', 2),
            fixtureId('BK', 3),
        ]);
        expect(wrapper.text()).toContain('The lesson has been saved.');
        expect(wrapper.text()).toContain('All changes are saved.');

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(api.saveDocument.mock.calls[1]![1]).toMatchObject({ version: 4 });
        expect(wrapper.get('[data-testid="error-summary"]').text()).toContain(
            'Main explanation · Block 3 · Bangla · Alternative text: The alternative text is too long.',
        );
        expect(wrapper.get('[data-path="variants.primary.2.translations.bn.alt"]').attributes('aria-invalid')).toBe(
            'true',
        );

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(wrapper.get('[data-testid="conflict-notice"]').text()).toContain('changed elsewhere');

        await button(wrapper, 'Reload').trigger('click');
        await settle();
        expect(api.version).toHaveBeenCalledTimes(2);
        expect(wrapper.find('[data-testid="conflict-notice"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('disables Submit while the editor has unsaved changes, and lists the problems of a refused submit', async () => {
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(makeContentVersion({ problems: [], problem_count: 0 })),
            submit: vi.fn().mockRejectedValue(
                apiError(422, 'content_version.incomplete', {
                    problems: [
                        { code: 'english_incomplete', variant: 'primary', block_id: fixtureId('BK', 3), locale: 'en' },
                    ],
                    problem_count: 1,
                }),
            ),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        const submit = () => wrapper.get('[data-testid="workflow-bar"] [data-action="submit"]');
        expect(submit().attributes('disabled')).toBeUndefined();

        await wrapper.get('input[name="title.en"]').setValue('Test lesson');
        expect(submit().attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="workflow-bar"]').text()).toContain('Save your changes before submitting.');
        expect(
            wrapper.get('[data-testid="workflow-bar"] [data-action="discard"]').attributes('disabled'),
        ).toBeUndefined();

        await wrapper.get('input[name="title.en"]').setValue('');
        expect(submit().attributes('disabled')).toBeUndefined();
        await submit().trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(api.submit).toHaveBeenCalledWith(CONTENT_VERSION_ID, 3);
        const problems = wrapper.get('[data-testid="problem-list"]');
        expect(problems.text()).toContain('The English text is incomplete');
        expect(problems.text()).toContain('Main explanation · Block 3 · English');
        wrapper.unmount();
    });

    it('shows its own version in review read-only, with the four-eyes notice and no review action', async () => {
        const api = fakeContentApi({ version: vi.fn().mockResolvedValue(makeOwnInReviewVersion()) });
        const curriculumApi = fakeCurriculumApi();
        setContentApi(api);
        setCurriculumApi(curriculumApi);
        const { wrapper } = await open(versionPath, DUAL_KEYS);

        const workflow = wrapper.get('[data-testid="workflow-bar"]');
        expect(workflow.text()).toContain('In review');
        expect(workflow.text()).toContain('You wrote this version, so another reviewer must review and publish it.');
        expect(workflow.find('[data-action="publish"]').exists()).toBe(false);
        expect(workflow.find('[data-action="request_changes"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="lesson-editor"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="lesson-summary"]').text()).toContain('পরীক্ষামূলক গুণের পাঠ');
        expect(wrapper.get('[data-testid="preview-link"]').attributes('href')).toBe(`${versionPath}/preview`);
        expect(curriculumApi.version).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('starts a new version and opens it, or opens the one already open', async () => {
        const published = makeContentVersion({
            status: 'published',
            is_own: false,
            problems: [],
            problem_count: 0,
            published_at: '2026-09-26T11:00:00+06:00',
            allowed_actions: {
                save: false,
                submit: false,
                request_changes: false,
                publish: false,
                withdraw: true,
                discard: false,
                new_version: true,
            },
        });
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(published),
            createVersion: vi
                .fn()
                .mockResolvedValueOnce(makeContentVersion({ id: NEXT_VERSION_ID, version_number: 2 }))
                .mockRejectedValueOnce(
                    apiError(422, 'content_version.open_exists', { open_version_id: fixtureId('CNTVR', 3) }),
                ),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper, router } = await open(versionPath, DUAL_KEYS);

        await wrapper.get('[data-action="new_version"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(api.createVersion).toHaveBeenCalledWith(CONTENT_ID, { curriculum_topic_id: null });
        await vi.waitFor(() => expect(router.currentRoute.value.params.contentVersionId).toBe(NEXT_VERSION_ID), WAIT);

        await router.push(versionPath);
        await settle();
        await wrapper.get('[data-action="new_version"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();
        await vi.waitFor(
            () => expect(router.currentRoute.value.params.contentVersionId).toBe(fixtureId('CNTVR', 3)),
            WAIT,
        );
        wrapper.unmount();
    });

    it('previews the lesson in the chosen language', async () => {
        const api = fakeContentApi({
            preview: vi
                .fn()
                .mockResolvedValueOnce(makeDelivery({ locale: 'bn', available_locales: ['bn'] }))
                .mockResolvedValueOnce(makeDelivery({ locale: 'bn', available_locales: ['bn'] })),
        });
        setContentApi(api);
        const { wrapper } = await open(`${versionPath}/preview`, REVIEWER_KEYS);

        expect(api.preview).toHaveBeenCalledWith(CONTENT_VERSION_ID, 'en', expect.anything());
        expect(wrapper.get('h1').text()).toBe('Preview: পরীক্ষামূলক গুণের পাঠ');
        // The lesson says once that it is shown in Bangla (LessonView words it for an English interface).
        expect(wrapper.text()).toContain('This lesson is shown in Bangla because it is not yet complete');
        expect(wrapper.text()).not.toContain('This version is not complete in English');
        expect(wrapper.find('[role="tablist"]').exists()).toBe(true);
        expect(wrapper.get('article').attributes('lang')).toBe('bn');
        // The language choice is a plain choice group inside a padded card (not a fieldset styled as the card).
        const group = wrapper.get('[data-testid="preview-locale"]');
        expect(group.element.tagName).toBe('FIELDSET');
        expect(group.classes()).toEqual(['p-choice']);
        expect(group.element.parentElement!.classList.contains('panel-card')).toBe(true);
        expect(group.get('legend').text()).toBe('Language of the lesson');

        await wrapper.get('input[name="preview-locale"][value="bn"]').setValue(true);
        await settle();

        expect(api.preview).toHaveBeenLastCalledWith(CONTENT_VERSION_ID, 'bn', expect.anything());
        expect(wrapper.get('input[name="preview-locale"][value="bn"]').element).toHaveProperty('checked', true);
        wrapper.unmount();
    });

    it('lists what waits for review, oldest first, with no action on own items', async () => {
        const own = makeOffering({
            curriculum: {
                id: CURRICULUM_ID,
                current_version: null,
                open_version: makeVersionSummary({
                    status: 'in_review',
                    is_own: true,
                    submitted_at: '2026-09-26T10:00:00+06:00',
                }),
            },
        });
        const others = makeOffering({
            subject: { id: fixtureId('ENG'), key: 'english', name: 'ইংরেজি', name_en: 'English' },
            curriculum: {
                id: fixtureId('CVRR', 2),
                current_version: null,
                open_version: makeVersionSummary({
                    id: fixtureId('CVRRV', 5),
                    status: 'in_review',
                    is_own: false,
                    submitted_at: '2026-09-25T10:00:00+06:00',
                }),
            },
        });
        const draft = makeOffering({
            subject: { id: fixtureId('SCNC'), key: 'science', name: 'বিজ্ঞান', name_en: 'Science' },
            curriculum: { id: fixtureId('CVRR', 3), current_version: null, open_version: makeVersionSummary() },
        });
        const contentApi = fakeContentApi({
            contents: vi.fn().mockResolvedValue(
                paginated([
                    makeContentRow(),
                    makeContentRow({
                        id: fixtureId('CNTNT', 2),
                        title: { bn: 'নিজের পাঠ', en: 'Own lesson' },
                        open: { ...makeContentRow().open!, version_id: fixtureId('CNTVR', 4), is_own: true },
                    }),
                ]),
            ),
        });
        setContentApi(contentApi);
        setCurriculumApi(fakeCurriculumApi({ offerings: vi.fn().mockResolvedValue([own, others, draft]) }));
        const { wrapper } = await open('/admin/review', DUAL_KEYS);

        expect(wrapper.get('h1').text()).toBe('Review queue');
        expect(contentApi.contents).toHaveBeenCalledWith(
            { status: 'in_review', sort: 'submitted', page: 1 },
            expect.anything(),
        );

        const curricula = wrapper.get('[data-testid="review-curricula"]').findAll('tbody tr');
        expect(curricula).toHaveLength(2);
        expect(curricula[0]!.text()).toContain('English — Class 3');
        expect(curricula[0]!.find('a').attributes('href')).toBe(`/admin/curriculum-versions/${fixtureId('CVRRV', 5)}`);
        expect(curricula[1]!.text()).toContain('Written by you: another reviewer must review it');
        expect(curricula[1]!.find('a').exists()).toBe(false);

        const lessons = wrapper.get('[data-testid="review-lessons"]').findAll('tbody tr');
        expect(lessons[0]!.find('a').attributes('href')).toBe(`/admin/content-versions/${NEXT_VERSION_ID}`);
        expect(lessons[1]!.text()).toContain('Written by you');
        expect(lessons[1]!.find('a').exists()).toBe(false);
        wrapper.unmount();
    });

    it('shows only the queues the reviewer can act on', async () => {
        const curriculumApi = fakeCurriculumApi();
        setCurriculumApi(curriculumApi);
        setContentApi(fakeContentApi({ contents: vi.fn().mockResolvedValue(paginated([])) }));
        const { wrapper } = await open('/admin/review', ['platform.content.view', 'platform.content.review']);

        expect(curriculumApi.offerings).not.toHaveBeenCalled();
        expect(wrapper.find('[data-testid="review-curricula"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="review-lessons"]').text()).toContain('No lesson is waiting for review.');
        wrapper.unmount();
    });

    it('lists stored media, filters by kind and lets only authors upload', async () => {
        const api = fakeContentApi({
            media: vi.fn().mockResolvedValue(paginated([makeMediaAsset(), makeAudioAsset()])),
        });
        setContentApi(api);
        const { wrapper } = await open('/admin/media');

        expect(wrapper.get('h1').text()).toBe('Images and audio');
        const list = wrapper.get('[data-testid="media-list"]');
        expect(list.get('img').attributes('src')).toBe(makeMediaAsset().url);
        expect(list.get('audio').attributes('preload')).toBe('none');
        expect(list.text()).toContain('64 × 48 px');
        expect(wrapper.find('[data-testid="media-upload"]').exists()).toBe(true);

        await wrapper.get('select[name="kind"]').setValue('audio');
        await wrapper.get('form[role="search"]').trigger('submit');
        await settle();
        expect(api.media).toHaveBeenLastCalledWith({ kind: 'audio', q: undefined, page: 1 }, expect.anything());
        wrapper.unmount();

        document.body.innerHTML = '';
        const reviewer = await open('/admin/media', REVIEWER_KEYS);
        expect(reviewer.wrapper.find('[data-testid="media-upload"]').exists()).toBe(false);
        reviewer.wrapper.unmount();
    });

    it('never saves the document when a dialog inside the editor is confirmed or submitted', async () => {
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(makeContentVersion()),
            media: vi.fn().mockResolvedValue(paginated([makeMediaAsset()])),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        // Confirming a block removal only removes the block.
        await wrapper.get('[data-path="variants.primary.0"] [data-action="remove-block"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();
        expect(wrapper.findAll('[data-path^="variants.primary."][data-type]')).toHaveLength(2);
        expect(wrapper.text()).toContain('There are unsaved changes.');

        // Searching the media picker only searches.
        await button(wrapper, 'Change').trigger('click');
        await settle();
        await wrapper.get('[data-testid="media-picker"] input[name="q"]').setValue('আপেল');
        await wrapper.get('[data-testid="media-picker"] form[role="search"]').trigger('submit');
        await settle();
        expect(api.media).toHaveBeenLastCalledWith(expect.objectContaining({ q: 'আপেল' }), expect.anything());
        expect(wrapper.find('[data-testid="media-picker"]').exists()).toBe(true);

        expect(api.saveDocument).not.toHaveBeenCalled();
        expect(wrapper.find('[data-testid="error-summary"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('keeps a refused field error on its block when blocks are removed', async () => {
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(makeContentVersion()),
            saveDocument: vi
                .fn()
                .mockRejectedValue(
                    apiError(
                        422,
                        'validation.failed',
                        {},
                        { 'variants.primary.2.translations.bn.alt': ['The alternative text is too long.'] },
                    ),
                ),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(wrapper.get('[data-path="variants.primary.2.translations.bn.alt"]').attributes('aria-invalid')).toBe(
            'true',
        );

        // The first block is removed: the image block is now block 2, and its error moves with it.
        await wrapper.get('[data-path="variants.primary.0"] [data-action="remove-block"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(wrapper.get('[data-path="variants.primary.1"]').attributes('data-type')).toBe('image');
        expect(wrapper.get('[data-path="variants.primary.1.translations.bn.alt"]').attributes('aria-invalid')).toBe(
            'true',
        );
        expect(wrapper.find('[data-path="variants.primary.2.translations.bn.alt"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="error-summary"]').text()).toContain(
            'Main explanation · Block 2 · Bangla · Alternative text: The alternative text is too long.',
        );
        expect(api.saveDocument).toHaveBeenCalledTimes(1);
        wrapper.unmount();
    });

    it('asks before opening another version of the lesson with unsaved changes', async () => {
        const api = fakeContentApi({ version: vi.fn().mockResolvedValue(makeContentVersion()) });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const confirm = vi.fn().mockReturnValueOnce(false).mockReturnValueOnce(true);
        vi.stubGlobal('confirm', confirm);
        const { wrapper, router } = await open(versionPath);

        await wrapper.get('input[name="title.bn"]').setValue('অসংরক্ষিত শিরোনাম');
        await router.push({ name: 'admin-content-version', params: { contentVersionId: NEXT_VERSION_ID } });
        await settle();

        expect(confirm).toHaveBeenCalledTimes(1);
        expect(router.currentRoute.value.params.contentVersionId).toBe(CONTENT_VERSION_ID);
        expect((wrapper.get('input[name="title.bn"]').element as HTMLInputElement).value).toBe('অসংরক্ষিত শিরোনাম');

        await router.push({ name: 'admin-content-version', params: { contentVersionId: NEXT_VERSION_ID } });
        await settle();
        expect(confirm).toHaveBeenCalledTimes(2);
        expect(router.currentRoute.value.params.contentVersionId).toBe(NEXT_VERSION_ID);
        wrapper.unmount();
    });

    describe('Phase 4: check questions, slides and Lottie media', () => {
        const questions = () =>
            (['choice', 'number', 'match', 'order', 'blank'] as const).map((type, index) =>
                makeCheckQuestion(type, index + 1),
            );
        const reviewActions = {
            save: false,
            submit: false,
            request_changes: true,
            publish: true,
            withdraw: false,
            discard: true,
            new_version: false,
        };

        it('edits every kind of check question and a slide deck per way of explaining, and always sends both', async () => {
            const version = makeContentVersion({
                check_questions: questions(),
                slides: {
                    primary: [],
                    simpler_words: [],
                    drawing: [makeEditorSlide(1)],
                    real_life: [],
                    small_steps: [],
                },
            });
            const api = fakeContentApi({
                version: vi.fn().mockResolvedValue(version),
                saveDocument: vi.fn().mockResolvedValue(version),
            });
            setContentApi(api);
            setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
            const { wrapper } = await open(versionPath);

            const rows = wrapper.findAll('[data-testid="check-question-row"]');
            expect(rows.map((row) => row.attributes('data-type'))).toEqual([
                'choice',
                'number',
                'match',
                'order',
                'blank',
            ]);
            expect(wrapper.get('#lesson-checks-title').text()).toBe('Check questions');
            expect(rows[0]!.findAll('[data-testid="check-correct-radio"]')[0]!.element).toHaveProperty('checked', true);
            expect(rows[2]!.findAll('[data-testid="check-item-row"]')).toHaveLength(3);
            // Saved questions keep their type.
            expect(
                rows.every((row) => row.get('[data-testid="check-type-select"]').attributes('disabled') !== undefined),
            ).toBe(true);

            const decks = wrapper.findAll('[data-testid="slide-deck-editor"]');
            expect(decks.map((deck) => [deck.attributes('data-variant'), deck.attributes('data-source')])).toEqual([
                ['primary', 'blocks'],
                ['simpler_words', 'blocks'],
                ['drawing', 'slides'],
                ['real_life', 'blocks'],
                ['small_steps', 'blocks'],
            ]);
            expect(decks[0]!.get('a').attributes('href')).toBe(`${versionPath}/preview?view=slides`);
            expect(decks[2]!.findAll('[data-testid="slide-row"]')).toHaveLength(1);

            await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
            await settle();
            const [, input] = api.saveDocument.mock.calls[0]!;
            expect(input.check_questions.map((question: { id: string }) => question.id)).toEqual(
                version.check_questions.map((question) => question.id),
            );
            expect(input.check_questions[1]).toMatchObject({
                type: 'number',
                number_answer: 12,
                options: [],
                items: [],
            });
            expect(input.slides.drawing).toHaveLength(1);
            expect(input.slides.primary).toEqual([]);
            wrapper.unmount();
        });

        it('says where a question or slide problem is', async () => {
            const version = makeContentVersion({
                check_questions: questions(),
                slides: {
                    primary: [],
                    simpler_words: [],
                    drawing: [makeEditorSlide(1), makeEditorSlide(2)],
                    real_life: [],
                    small_steps: [],
                },
                problems: [
                    {
                        code: 'check_feedback_missing',
                        check_question_id: fixtureId('CQ', 1),
                        check_option_id: fixtureId('CQP1', 2),
                        locale: 'bn',
                    },
                    { code: 'slide_alt_missing', variant: 'drawing', slide_id: fixtureId('SDE', 2), locale: 'en' },
                ],
                problem_count: 2,
            });
            setContentApi(fakeContentApi({ version: vi.fn().mockResolvedValue(version) }));
            setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
            const { wrapper } = await open(versionPath);

            const problems = wrapper.get('[data-testid="problem-list"]').text();
            expect(problems).toContain('A wrong answer or tile has no reason.');
            expect(problems).toContain('Question 1 · Answer 2 · Bangla');
            expect(problems).toContain('A slide has no description.');
            expect(problems).toContain('With drawings · Slide 2 · English');
            wrapper.unmount();
        });

        it('shows the questions with their answers and the slides read-only when the version cannot be edited', async () => {
            const version = makeOwnInReviewVersion({
                check_questions: questions(),
                slides: {
                    primary: [],
                    simpler_words: [],
                    drawing: [makeEditorSlide(1)],
                    real_life: [],
                    small_steps: [],
                },
            });
            setContentApi(fakeContentApi({ version: vi.fn().mockResolvedValue(version) }));
            setCurriculumApi(fakeCurriculumApi());
            const { wrapper } = await open(versionPath, DUAL_KEYS);

            expect(wrapper.find('[data-testid="check-questions-editor"]').exists()).toBe(false);
            const checks = wrapper.get('[data-testid="checks-read-only"]');
            expect(checks.findAll('[data-testid="check-question-view"]')).toHaveLength(5);
            expect(checks.text()).toContain('Correct answer');
            expect(checks.text()).toContain('২ × ৩ ↔ ৬');
            expect(checks.text()).toMatch(/Answer:\s+12/);
            const slides = wrapper.get('[data-testid="slides-read-only"]');
            expect(slides.get('[data-testid="slide-deck-view"]').get('img').attributes('src')).toBe(
                makeMediaAsset().url,
            );
            expect(slides.text()).toContain('With drawings · Bangla');
            expect(wrapper.get('[data-testid="lesson-summary"]').text()).toContain('1 slides');
            wrapper.unmount();
        });

        it('offers Withdraw on a superseded version when the API allows it', async () => {
            const superseded = makeContentVersion({
                status: 'superseded',
                is_own: false,
                problems: [],
                problem_count: 0,
                allowed_actions: {
                    ...reviewActions,
                    publish: false,
                    request_changes: false,
                    discard: false,
                    withdraw: true,
                },
            });
            const api = fakeContentApi({
                version: vi.fn().mockResolvedValue(superseded),
                withdraw: vi.fn().mockResolvedValue({ ...superseded, status: 'withdrawn' }),
            });
            setContentApi(api);
            setCurriculumApi(fakeCurriculumApi());
            const { wrapper } = await open(versionPath, DUAL_KEYS);

            await wrapper.get('[data-testid="workflow-bar"] [data-action="withdraw"]').trigger('click');
            await wrapper.get('[role="dialog"] textarea').setValue('এই সংস্করণে একটি ভুল আছে।');
            await wrapper.get('[role="dialog"] form').trigger('submit');
            await settle();

            expect(api.withdraw).toHaveBeenCalledWith(CONTENT_VERSION_ID, 3, 'এই সংস্করণে একটি ভুল আছে।');
            expect(wrapper.text()).toContain('The lesson has been withdrawn from every library.');
            wrapper.unmount();
        });

        it('previews every question with its answer, and the review checklist above the review actions', async () => {
            const preview = makePreview({
                check_questions: (['choice', 'number', 'match', 'order', 'blank'] as const).map((type, index) =>
                    makePreviewQuestion(type, index + 1),
                ),
            });
            const api = fakeContentApi({
                preview: vi.fn().mockResolvedValue(preview),
                version: vi
                    .fn()
                    .mockResolvedValue(
                        makeContentVersion({ status: 'in_review', is_own: false, allowed_actions: reviewActions }),
                    ),
                publish: vi.fn().mockResolvedValue(
                    makeContentVersion({
                        status: 'published',
                        allowed_actions: {
                            ...reviewActions,
                            publish: false,
                            request_changes: false,
                            discard: false,
                        },
                    }),
                ),
            });
            setContentApi(api);
            const { wrapper } = await open(`${versionPath}/preview`, REVIEWER_KEYS);

            const checks = wrapper.get('[data-testid="check-preview"]');
            const items = checks.findAll('[data-testid="check-preview-question"]');
            expect(items.map((item) => item.attributes('data-type'))).toEqual([
                'choice',
                'number',
                'match',
                'order',
                'blank',
            ]);
            expect(items[0]!.get('.is-correct').text()).toContain('১২');
            expect(items[0]!.get('.is-correct').text()).toContain('Correct answer');
            expect(items[0]!.text()).toContain('৭ ঠিক নয়, আবার গুনে দেখো');
            expect(items[1]!.text()).toContain('Answer:');
            expect(items[2]!.text()).toContain('Correct pairs');
            expect(items[2]!.text()).toContain('২ × ৩ ↔ ৬');
            expect(
                items[3]!.findAll('.check-preview__order .check-preview__step-text').map((item) => item.text()),
            ).toEqual(['এক', 'দুই', 'তিন']);
            expect(items[4]!.get('.check-preview__gap').text()).toContain('১২');
            expect(checks.find('[lang="bn"]').exists()).toBe(true);

            const checklist = wrapper.get('[data-testid="review-checklist"]');
            expect(checklist.findAll('li')).toHaveLength(6);
            expect(checklist.text()).toContain(
                'no reason after a wrong answer and no hint gives away the right answer',
            );
            expect(checklist.text()).toContain('no animation stutters on a low-cost phone');
            const bar = wrapper.get('[data-testid="workflow-bar"]');
            expect(
                checklist.element.compareDocumentPosition(bar.element) & Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();

            await bar.get('[data-action="publish"]').trigger('click');
            await wrapper.get('[role="dialog"] form').trigger('submit');
            await settle();
            expect(api.publish).toHaveBeenCalledWith(CONTENT_VERSION_ID, 3);
            expect(wrapper.text()).toContain('The lesson has been published.');
            wrapper.unmount();
        });

        it('plays each way of explaining as slides for the reviewer', async () => {
            const preview = makePreview({
                variants: [
                    blocksVariant('primary', everyBlock()),
                    slidesVariant('drawing', [makeImageSlide(1), makeImageSlide(2)]),
                ],
            });
            setContentApi(fakeContentApi({ preview: vi.fn().mockResolvedValue(preview) }));
            const { wrapper } = await open(`${versionPath}/preview`, ['platform.content.view']);

            const toggle = wrapper.get('[data-testid="preview-as-slides"]');
            expect(toggle.text()).toBe('View as slides');
            expect(toggle.attributes('aria-pressed')).toBe('false');
            expect(wrapper.find('[data-testid="slide-player"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="review-checklist"]').exists()).toBe(false);

            await toggle.trigger('click');
            await settle();
            expect(toggle.attributes('aria-pressed')).toBe('true');
            const player = wrapper.get('[data-testid="slide-player"]');
            expect(player.attributes('data-source')).toBe('blocks');
            expect(player.attributes('data-state')).toBe('choosing');
            await player.get('[data-testid="slide-start-manual"]').trigger('click');
            await settle();
            expect(wrapper.get('[data-testid="slide-player"]').attributes('data-mode')).toBe('manual');

            const tabs = wrapper.findAll('[role="tab"]');
            expect(tabs.map((tab) => tab.text())).toEqual(['Main explanation', 'With drawings']);
            await tabs[1]!.trigger('click');
            await settle();
            expect(wrapper.get('[data-testid="slide-player"]').attributes('data-source')).toBe('slides');
            // The chosen mode stays for the next deck.
            expect(wrapper.get('[data-testid="slide-player"]').attributes('data-mode')).toBe('manual');
            wrapper.unmount();
        });

        it('opens the preview as slides from the editor link', async () => {
            setContentApi(fakeContentApi({ preview: vi.fn().mockResolvedValue(makePreview()) }));
            const { wrapper } = await open(`${versionPath}/preview?view=slides`, ['platform.content.view']);

            expect(wrapper.get('[data-testid="preview-as-slides"]').attributes('aria-pressed')).toBe('true');
            expect(wrapper.find('[data-testid="slide-player"]').exists()).toBe(true);
            wrapper.unmount();
        });

        it('filters the media page by Lottie animations and shows each at its first frame', async () => {
            const api = fakeContentApi({ media: vi.fn().mockResolvedValue(paginated([makeLottieAsset()])) });
            setContentApi(api);
            const { wrapper } = await open('/admin/media');

            const kind = wrapper.get('select[name="kind"]');
            expect(kind.findAll('option').map((option) => option.text())).toEqual([
                'All',
                'Image',
                'Audio',
                'Animation',
            ]);
            await kind.setValue('lottie');
            await wrapper.get('form[role="search"]').trigger('submit');
            await settle();
            expect(api.media).toHaveBeenLastCalledWith({ kind: 'lottie', q: undefined, page: 1 }, expect.anything());

            const view = wrapper.get('[data-testid="media-list"] [data-testid="slide-lottie"]');
            expect(view.get('[role="img"]').attributes('aria-label')).toBe('পরীক্ষার অ্যানিমেশন');
            expect(wrapper.get('[data-testid="media-list"]').text()).toContain('Animation');
            expect(wrapper.get('[data-testid="media-list"]').text()).toContain('2.5 s');
            wrapper.unmount();
        });
    });
});

describe('lesson studio pages — Phase 5 kinds and mistakes', () => {
    beforeAll(async () => {
        await Promise.all([
            import('@/pages/admin/AdminContentsPage.vue'),
            import('@/pages/admin/AdminContentNewPage.vue'),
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

    const AVAILABLE = [makeAvailableMisconception(1), makeAvailableMisconception(3)];

    it('filters the list by practice sets and question sets, and names each kind', async () => {
        const api = fakeContentApi({
            contents: vi
                .fn()
                .mockResolvedValue(
                    paginated([makeContentRow({ kind: 'practice' }), makeContentRow({ kind: 'question_set' })]),
                ),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ offerings: vi.fn().mockResolvedValue([]) }));
        const { wrapper } = await open('/admin/contents', AUTHOR_KEYS);

        const kinds = wrapper.get('select[name="kind"]');
        expect(kinds.findAll('option').map((option) => option.attributes('value'))).toEqual([
            '',
            'lesson',
            'refresher',
            'practice',
            'question_set',
        ]);
        expect(wrapper.text()).toContain('Practice set');
        expect(wrapper.text()).toContain('Question set');

        await kinds.setValue('practice');
        await wrapper.get('form[role="search"]').trigger('submit');
        await settle();
        expect(api.contents).toHaveBeenLastCalledWith(expect.objectContaining({ kind: 'practice' }), expect.anything());
        wrapper.unmount();
    });

    it('starts a practice set for the curriculum the catalogue links to', async () => {
        const offering = makeOffering({
            curriculum: {
                id: CURRICULUM_ID,
                current_version: makeVersionSummary({ id: CURRENT_VERSION_ID, status: 'published' }),
                open_version: null,
            },
            allowed_actions: { create_curriculum: false },
        });
        const api = fakeContentApi({
            createContent: vi.fn().mockResolvedValue(makeContentVersion({ kind: 'practice' })),
            version: vi.fn().mockResolvedValue(makeContentVersion({ kind: 'practice' })),
        });
        setCurriculumApi(
            fakeCurriculumApi({
                offerings: vi.fn().mockResolvedValue([offering]),
                version: vi.fn().mockResolvedValue(outline()),
            }),
        );
        setContentApi(api);
        const { wrapper } = await open(`/admin/contents/new?kind=practice&curriculum=${CURRICULUM_ID}`);

        expect((wrapper.get('select[name="level"]').element as HTMLSelectElement).value).toBe(LEVEL.id);
        expect((wrapper.get('select[name="subject"]').element as HTMLSelectElement).value).toBe(MATHS.id);
        expect(
            wrapper
                .findAll('input[name="kind"]')
                .map((input) => [input.attributes('value'), (input.element as HTMLInputElement).checked]),
        ).toEqual([
            ['lesson', false],
            ['refresher', false],
            ['practice', true],
            ['question_set', false],
        ]);

        await wrapper.get('input[name="anchor"][value="concept"]').setValue(true);
        await wrapper.get(`input[value="${CONCEPT_MULTIPLY_ID}"]`).setValue(true);
        await wrapper.get('input[name="title.bn"]').setValue('গুণের অনুশীলন');
        await wrapper.get('[data-testid="new-lesson-form"]').trigger('submit');
        await settle();
        expect(api.createContent).toHaveBeenCalledWith(
            expect.objectContaining({ kind: 'practice', anchor: 'concept' }),
        );
        wrapper.unmount();
    });

    it('edits a question set without explanation or minutes, up to twenty questions', async () => {
        const version = makeContentVersion({
            kind: 'question_set',
            estimated_minutes: null,
            variants: { primary: [], simpler_words: [], drawing: [], real_life: [], small_steps: [] },
            check_questions: [makeCheckQuestion('choice', 1)],
            available_misconceptions: AVAILABLE,
            problems: [{ code: 'question_set_empty' }],
            problem_count: 1,
        });
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(version),
            saveDocument: vi.fn().mockResolvedValue(version),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        expect(wrapper.find('[data-testid="slide-deck-editor"]').exists()).toBe(false);
        expect(wrapper.find('[name="estimated_minutes"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="question-set-note"]').text()).toContain('A question set has no explanation');
        expect(wrapper.get('[data-testid="problem-list"]').text()).toContain(
            'A question set needs at least one question.',
        );

        for (let count = 2; count <= 20; count++) {
            await wrapper.get('[data-testid="add-check-question"]').trigger('click');
        }
        await settle();
        expect(wrapper.findAll('[data-testid="check-question-row"]')).toHaveLength(20);
        expect(wrapper.get('[data-testid="add-check-question"]').attributes('disabled')).toBeDefined();

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        const input = api.saveDocument.mock.calls[0]![1];
        expect(input.estimated_minutes).toBeNull();
        expect(input).not.toHaveProperty('practice_target');
        expect(input.check_questions).toHaveLength(20);
        wrapper.unmount();
    }, 20_000); // nineteen full editor re-renders: slow under a parallel suite run

    it('edits a practice set: main explanation only, 1–5 minutes and its target, dropping a stale one', async () => {
        const version = makeContentVersion({
            kind: 'practice',
            anchor: 'concept',
            estimated_minutes: 5,
            practice_target: { learning_misconception_id: MISCONCEPTION_TWO_ID },
            available_misconceptions: AVAILABLE,
            check_questions: [makeCheckQuestion('choice', 1)],
            problems: [{ code: 'practice_target_missing' }],
            problem_count: 1,
        });
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(version),
            saveDocument: vi.fn().mockResolvedValue(version),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        expect(wrapper.findAll('[data-testid="slide-deck-editor"]')).toHaveLength(1);
        expect(wrapper.text()).toContain('A practice set has only the main explanation, of at most 12 slides.');
        const minutes = wrapper.get('[name="estimated_minutes"]').element.closest('.p-field')!;
        expect(minutes.textContent).toContain('1–5 minutes.');
        expect(minutes.textContent).not.toContain('(Optional)');
        expect(wrapper.get('[data-testid="practice-target"]').text()).toContain('Will be dropped on save');
        expect(wrapper.get('[data-testid="problem-list"]').text()).toContain(
            'Choose the mistake this practice set works on.',
        );

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(api.saveDocument.mock.calls[0]![1]).toMatchObject({ estimated_minutes: 5, practice_target: null });

        await wrapper.get('[data-testid="practice-target-select"]').setValue(MISCONCEPTION_ONE_ID);
        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(api.saveDocument.mock.calls[1]![1].practice_target).toEqual({
            learning_misconception_id: MISCONCEPTION_ONE_ID,
        });
        wrapper.unmount();
    });

    it('links wrong answers in a lesson and sends a link the edition dropped as null', async () => {
        const question = makeCheckQuestion('choice', 1);
        question.options[2]!.learning_misconception_id = MISCONCEPTION_TWO_ID;
        const version = makeContentVersion({ check_questions: [question], available_misconceptions: AVAILABLE });
        const api = fakeContentApi({
            version: vi.fn().mockResolvedValue(version),
            saveDocument: vi.fn().mockResolvedValue(version),
        });
        setContentApi(api);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
        const { wrapper } = await open(versionPath);

        const links = wrapper.findAll('[data-testid="misconception-option-link"]');
        expect(links).toHaveLength(2);
        expect(links[1]!.text()).toContain('Will be dropped on save');
        await links[0]!.get('select').setValue(MISCONCEPTION_ONE_ID);
        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();

        const sent = api.saveDocument.mock.calls[0]![1].check_questions[0];
        expect(
            sent.options.map(
                (option: { learning_misconception_id: string | null }) => option.learning_misconception_id,
            ),
        ).toEqual([null, MISCONCEPTION_ONE_ID, null]);
        wrapper.unmount();
    });

    it('shows the mistakes of a read-only version and says where a link problem is', async () => {
        const question = makeCheckQuestion('choice', 1);
        question.options[1]!.learning_misconception_id = MISCONCEPTION_ONE_ID;
        const number = makeCheckQuestion('number', 2, {
            wrong_numbers: [{ value: 7, learning_misconception_id: MISCONCEPTION_THREE_ID }],
        });
        const version = makeOwnInReviewVersion({
            kind: 'practice',
            practice_target: { learning_misconception_id: MISCONCEPTION_ONE_ID },
            check_questions: [question, number],
            available_misconceptions: AVAILABLE,
            problems: [
                {
                    code: 'check_misconception_concept',
                    check_question_id: fixtureId('CQ', 1),
                    learning_misconception_id: MISCONCEPTION_THREE_ID,
                },
            ],
            problem_count: 1,
        });
        setContentApi(fakeContentApi({ version: vi.fn().mockResolvedValue(version) }));
        setCurriculumApi(fakeCurriculumApi());
        const { wrapper } = await open(versionPath, DUAL_KEYS);

        const checks = wrapper.get('[data-testid="checks-read-only"]');
        expect(checks.get('[data-testid="misconception-chip"]').text()).toBe('Mistake: গুণকে যোগ ভাবা');
        expect(checks.get('[data-testid="wrong-number-chip"]').text()).toContain('নামতা বাদ দিয়ে গোনা');
        expect(wrapper.get('[data-testid="practice-target-summary"]').text()).toContain('গুণকে যোগ ভাবা');
        const problems = wrapper.get('[data-testid="problem-list"]').text();
        expect(problems).toContain('A mistake belongs neither to the question’s concept');
        expect(problems).toContain('Question 1 · নামতা বাদ দিয়ে গোনা');
        wrapper.unmount();
    });

    it('previews the mistake chips and the practice target', async () => {
        const choice = makePreviewQuestion('choice', 1);
        choice.options[1]!.misconception = {
            learning_misconception_id: MISCONCEPTION_ONE_ID,
            key: 'test_mistake_1',
            title: 'গুণকে যোগ ভাবা',
        };
        const number = makePreviewQuestion('number', 2, {
            wrong_numbers: [
                {
                    value: 7,
                    misconception: {
                        learning_misconception_id: MISCONCEPTION_ONE_ID,
                        key: 'test_mistake_1',
                        title: 'গুণকে যোগ ভাবা',
                    },
                },
            ],
        });
        const api = fakeContentApi({
            preview: vi.fn().mockResolvedValue(
                makePreview({
                    check_questions: [choice, number],
                    practice_target: {
                        learning_misconception_id: MISCONCEPTION_ONE_ID,
                        key: 'test_mistake_1',
                        title: 'গুণকে যোগ ভাবা',
                        learner_title: 'গুণ আর যোগ আলাদা করে চেনা',
                    },
                }),
            ),
        });
        setContentApi(api);
        const { wrapper } = await open(`${versionPath}/preview`, AUTHOR_KEYS);

        const checks = wrapper.get('[data-testid="check-preview"]');
        expect(checks.get('[data-testid="practice-target-preview"]').text()).toContain('গুণ আর যোগ আলাদা করে চেনা');
        expect(checks.get('[data-testid="misconception-chip"]').text()).toBe('Mistake: গুণকে যোগ ভাবা');
        expect(checks.get('[data-testid="wrong-number-chip"]').text()).toContain('গুণকে যোগ ভাবা');
        // The correct answer never carries a chip.
        expect(checks.get('.is-correct').find('[data-testid="misconception-chip"]').exists()).toBe(false);
        wrapper.unmount();
    });
});
