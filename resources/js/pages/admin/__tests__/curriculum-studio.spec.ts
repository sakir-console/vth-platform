import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { setCurriculumApi } from '@/composables/useCurriculumApi';
import { useAuthStore } from '@/stores/auth';
import { apiError, makeMe } from '@/test-utils/auth';
import {
    AUTHOR_KEYS,
    CURRENT_VERSION_ID,
    CURRICULUM_ID,
    CURRICULUM_VERSION_ID,
    fakeCurriculumApi,
    LEVEL,
    makeCoverage,
    makeCurriculumDetail,
    makeInReviewVersion,
    makeOffering,
    makeVersionDetail,
    makeVersionMisconception,
    MATHS,
    MISCONCEPTION_ONE_ID,
    REVIEWER_KEYS,
    TOPIC_NODE_TWO_ID,
} from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

const Root = defineComponent({ render: () => h(RouterView) });
const WAIT = { timeout: 5000 };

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
}

function button(wrapper: VueWrapper, label: string) {
    const found = wrapper.findAll('button').find((candidate) => candidate.text() === label);

    if (found === undefined) {
        throw new Error(`No button "${label}"`);
    }

    return found;
}

const versionPath = `/admin/curriculum-versions/${CURRICULUM_VERSION_ID}`;

describe('curriculum studio pages', () => {
    // Pages are imported lazily by the router; load them once so navigations settle quickly under load.
    beforeAll(async () => {
        await Promise.all([
            import('@/pages/admin/AdminCurriculaPage.vue'),
            import('@/pages/admin/AdminCurriculumPage.vue'),
            import('@/pages/admin/AdminCurriculumVersionPage.vue'),
        ]);
    });

    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setCurriculumApi(null);
        document.body.innerHTML = '';
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('starts the curriculum of an offering and opens it', async () => {
        const api = fakeCurriculumApi({
            offerings: vi.fn().mockResolvedValue([makeOffering()]),
            createCurriculum: vi.fn().mockResolvedValue(makeCurriculumDetail({ current_version: null, versions: [] })),
            curriculum: vi.fn().mockResolvedValue(makeCurriculumDetail({ current_version: null, versions: [] })),
            coverage: vi.fn().mockResolvedValue(makeCoverage({ curriculum_version: null, topics: [], concepts: [] })),
        });
        setCurriculumApi(api);
        const { wrapper, router } = await open('/admin/curricula');

        expect(wrapper.get('h1').text()).toBe('Curricula');
        expect(wrapper.text()).toContain('Mathematics — Class 3');
        expect(wrapper.text()).toContain('Not published yet');

        await wrapper.get('button[aria-label="Start the curriculum for Mathematics — Class 3"]').trigger('click');
        await settle();

        expect(api.createCurriculum).toHaveBeenCalledWith(LEVEL.id, MATHS.id);
        // The next page is imported lazily, so wait for the navigation to finish.
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('admin-curriculum'), WAIT);
        expect(router.currentRoute.value.params.curriculumId).toBe(CURRICULUM_ID);
        await vi.waitFor(() => expect(wrapper.text()).toContain('There is no version yet. Start a new version.'), WAIT);
    });

    it('opens the existing curriculum when another author started it meanwhile', async () => {
        const api = fakeCurriculumApi({
            offerings: vi.fn().mockResolvedValue([makeOffering()]),
            createCurriculum: vi
                .fn()
                .mockRejectedValue(apiError(422, 'curriculum.duplicate', { curriculum_id: CURRICULUM_ID })),
            curriculum: vi.fn().mockResolvedValue(makeCurriculumDetail()),
            coverage: vi.fn().mockResolvedValue(makeCoverage()),
        });
        setCurriculumApi(api);
        const { wrapper, router } = await open('/admin/curricula');

        await button(wrapper, 'Start curriculum').trigger('click');

        await vi.waitFor(() => expect(router.currentRoute.value.params.curriculumId).toBe(CURRICULUM_ID), WAIT);
    });

    it('creates a new version from the curriculum page and shows the coverage', async () => {
        const api = fakeCurriculumApi({
            curriculum: vi.fn().mockResolvedValue(makeCurriculumDetail()),
            coverage: vi.fn().mockResolvedValue(makeCoverage()),
            createVersion: vi.fn().mockResolvedValue(makeVersionDetail()),
            version: vi.fn().mockResolvedValue(makeVersionDetail()),
        });
        setCurriculumApi(api);
        const { wrapper, router } = await open(`/admin/curricula/${CURRICULUM_ID}`);

        expect(wrapper.get('h1').text()).toBe('Mathematics — Class 3');
        expect(wrapper.text()).toContain('Version 1');
        expect(wrapper.text()).toContain('Lesson coverage');
        expect(wrapper.get('[data-testid="coverage-table"]').text()).toContain('Test topic 1');

        await button(wrapper, 'New version').trigger('click');
        const dialog = wrapper.get('[role="dialog"]');
        // The textbook title is carried over from the current version.
        expect((dialog.get('input[name="textbook_title_bn"]').element as HTMLInputElement).value).toBe(
            'পরীক্ষামূলক গণিত',
        );
        await dialog.get('form').trigger('submit');
        expect(dialog.text()).toContain('Please fill this in.');
        expect(api.createVersion).not.toHaveBeenCalled();

        await dialog.get('input[name="textbook_edition"]').setValue('পরীক্ষা-২');
        await dialog.get('form').trigger('submit');
        await settle();

        expect(api.createVersion).toHaveBeenCalledWith(CURRICULUM_ID, {
            textbook_edition: 'পরীক্ষা-২',
            textbook_title: { bn: 'পরীক্ষামূলক গণিত', en: null },
            section_term: null,
        });
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('admin-curriculum-version'), WAIT);
    });

    it('does not load the coverage for an account that cannot view lessons', async () => {
        const api = fakeCurriculumApi({ curriculum: vi.fn().mockResolvedValue(makeCurriculumDetail()) });
        setCurriculumApi(api);
        const { wrapper } = await open(`/admin/curricula/${CURRICULUM_ID}`, ['platform.curriculum.view']);

        expect(api.coverage).not.toHaveBeenCalled();
        expect(wrapper.text()).not.toContain('Lesson coverage');
    });

    it('saves the document pinned to its version and reloads after a conflict', async () => {
        const saved = makeVersionDetail({ version: 4, page_count: 121 });
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(makeVersionDetail()),
            saveDocument: vi
                .fn()
                .mockResolvedValueOnce(saved)
                .mockRejectedValueOnce(apiError(409, 'resource.conflict', { version: 5 })),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath);

        expect(wrapper.get('h1').text()).toBe('Mathematics — Class 3: version 2');
        const pageCount = wrapper.get('input[name="page_count"]');
        await pageCount.setValue('১২১');
        expect(wrapper.text()).toContain('There are unsaved changes.');

        await wrapper.get('[data-testid="curriculum-editor"]').trigger('submit');
        await settle();

        const [id, input] = api.saveDocument.mock.calls[0]!;
        expect(id).toBe(CURRICULUM_VERSION_ID);
        expect(input).toMatchObject({ version: 3, page_count: 121, textbook_edition: 'পরীক্ষা-১' });
        expect(input.chapters[0].topics[0].exercises).toEqual([
            { id: expect.any(String), page_number: 28, label: '3' },
        ]);
        expect(wrapper.text()).toContain('The curriculum has been saved.');
        expect(wrapper.text()).toContain('All changes are saved.');

        await wrapper.get('input[name="page_count"]').setValue('122');
        await wrapper.get('[data-testid="curriculum-editor"]').trigger('submit');
        await settle();

        expect(api.saveDocument.mock.calls[1]![1]).toMatchObject({ version: 4, page_count: 122 });
        const notice = wrapper.get('[data-testid="conflict-notice"]');
        expect(notice.text()).toContain('This version changed elsewhere');

        api.version.mockResolvedValueOnce(makeVersionDetail({ version: 5 }));
        await notice
            .findAll('button')
            .find((candidate) => candidate.text() === 'Reload')!
            .trigger('click');
        await settle();

        expect(api.version).toHaveBeenCalledTimes(2);
        expect(wrapper.find('[data-testid="conflict-notice"]').exists()).toBe(false);
        expect((wrapper.get('input[name="page_count"]').element as HTMLInputElement).value).toBe('120');
    });

    it('refuses numbers it cannot read before sending the document', async () => {
        const api = fakeCurriculumApi({ version: vi.fn().mockResolvedValue(makeVersionDetail()) });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath);

        await wrapper.get('input[name="page_count"]').setValue('একশো');
        await wrapper.get('[data-testid="curriculum-editor"]').trigger('submit');
        await settle();

        expect(api.saveDocument).not.toHaveBeenCalled();
        expect(wrapper.get('input[name="page_count"]').attributes('aria-invalid')).toBe('true');
        expect(wrapper.text()).toContain('Enter a whole number (Bangla or English digits).');
    });

    it('disables Submit while the editor has unsaved changes', async () => {
        const api = fakeCurriculumApi({ version: vi.fn().mockResolvedValue(makeVersionDetail()) });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath);

        expect(wrapper.get('[data-action="submit"]').attributes('disabled')).toBeUndefined();

        await wrapper.get('input[name="textbook_edition"]').setValue('পরীক্ষা-৩');

        expect(wrapper.get('[data-action="submit"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-action="discard"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.text()).toContain('Save your changes before submitting.');
    });

    it('lists the problems of a refused submission with where they are', async () => {
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(makeVersionDetail({ problems: [], problem_count: 0 })),
            submit: vi.fn().mockRejectedValue(
                apiError(422, 'curriculum_version.incomplete', {
                    problems: [{ code: 'topic_title_missing', topic_id: TOPIC_NODE_TWO_ID }],
                    problem_count: 1,
                }),
            ),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath);

        expect(wrapper.find('[data-testid="problem-list"]').exists()).toBe(false);

        await wrapper.get('[data-action="submit"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(api.submit).toHaveBeenCalledWith(CURRICULUM_VERSION_ID, 3);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        const problems = wrapper.get('[data-testid="problem-list"]');
        expect(problems.text()).toContain('A topic has no Bangla title.');
        expect(problems.text()).toContain('Topic 2');
        expect(wrapper.text()).toContain('Fix the listed problems before submitting.');
        // The problem marks its field like a field error, linked by aria-describedby.
        const missing = wrapper.findAll('input[name="topic_title_bn"]')[1]!;
        expect(missing.attributes('aria-invalid')).toBe('true');
        const errorId = missing.attributes('aria-describedby')!.split(' ').at(-1)!;
        expect(wrapper.get(`#${errorId}`).text()).toBe('A topic has no Bangla title.');
    });

    it('does not mark fields for the problems a draft lists before any submit', async () => {
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(makeVersionDetail()) }));
        const { wrapper } = await open(versionPath);

        expect(wrapper.get('[data-testid="problem-list"]').text()).toContain('A topic has no Bangla title.');
        expect(wrapper.find('input[aria-invalid="true"]').exists()).toBe(false);
    });

    it('shows the concepts of a refused prerequisite cycle by name', async () => {
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(makeVersionDetail()),
            saveDocument: vi.fn().mockRejectedValue(
                apiError(422, 'curriculum_version.prerequisite_cycle', {
                    cycle: ['test_times_tables', 'test_multiplication', 'test_times_tables'],
                }),
            ),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath);

        await wrapper.get('[data-testid="curriculum-editor"]').trigger('submit');
        await settle();

        expect(wrapper.get('[data-testid="prerequisite-cycle"]').text()).toContain('নামতা → গুণ → নামতা');
    });

    it('lets a reviewer request changes with a message of at least 10 characters', async () => {
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(makeInReviewVersion()),
            requestChanges: vi.fn().mockResolvedValue(
                makeVersionDetail({
                    is_own: false,
                    allowed_actions: {
                        save: false,
                        submit: false,
                        request_changes: false,
                        publish: false,
                        discard: true,
                    },
                    history: {
                        entries: [
                            {
                                id: '01JKEVNT000000000000000002',
                                event: 'changes_requested',
                                from_status: 'in_review',
                                to_status: 'draft',
                                actor: { id: 'r', display_name: 'পর্যালোচক' },
                                message: 'মোট পৃষ্ঠা ১২০ করুন।',
                                occurred_at: '2026-09-26T11:00:00+06:00',
                            },
                        ],
                        total: 3,
                    },
                }),
            ),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath, REVIEWER_KEYS);

        // A reviewer reads the version; nothing is editable.
        expect(wrapper.find('[data-testid="curriculum-editor"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="outline-view"]').exists()).toBe(true);

        await wrapper.get('[data-action="request_changes"]').trigger('click');
        const dialog = wrapper.get('[role="dialog"]');
        await dialog.get('textarea').setValue('ঠিক নয়');
        await dialog.get('form').trigger('submit');
        await settle();

        expect(api.requestChanges).not.toHaveBeenCalled();
        expect(dialog.text()).toContain('Describe what needs to change in 10 to 2000 characters.');

        await dialog.get('textarea').setValue('মোট পৃষ্ঠা ১২০ করুন।');
        await dialog.get('form').trigger('submit');
        await settle();

        expect(api.requestChanges).toHaveBeenCalledWith(CURRICULUM_VERSION_ID, 3, 'মোট পৃষ্ঠা ১২০ করুন।');
        expect(wrapper.text()).toContain('Changes were requested; the version has gone back to its author.');
        expect(wrapper.get('[data-testid="review-message"]').text()).toContain('মোট পৃষ্ঠা ১২০ করুন।');
    });

    it('shows the placement impact before publishing and the published version afterwards', async () => {
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(makeInReviewVersion()),
            publish: vi.fn().mockResolvedValue(
                makeInReviewVersion({
                    status: 'published',
                    published_at: '2026-09-26T12:00:00+06:00',
                    published_by: { id: 'r', display_name: 'পর্যালোচক' },
                    placement_impact: null,
                    allowed_actions: {
                        save: false,
                        submit: false,
                        request_changes: false,
                        publish: false,
                        discard: false,
                    },
                }),
            ),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath, REVIEWER_KEYS);

        await wrapper.get('[data-action="publish"]').trigger('click');
        expect(wrapper.get('[data-testid="placement-impact"]').text()).toBe(
            'Publishing this version removes 2 published lessons from their place in the curriculum.',
        );
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(api.publish).toHaveBeenCalledWith(CURRICULUM_VERSION_ID, 3);
        expect(wrapper.text()).toContain('The version has been published.');
        expect(wrapper.get('[data-testid="workflow-bar"]').text()).toContain('Published');
    });

    it('tells the author of their own version in review that another reviewer publishes it', async () => {
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(
                makeInReviewVersion({
                    is_own: true,
                    allowed_actions: {
                        save: false,
                        submit: false,
                        request_changes: false,
                        publish: false,
                        discard: true,
                    },
                }),
            ),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath, [...AUTHOR_KEYS, ...REVIEWER_KEYS]);

        expect(wrapper.text()).toContain('You wrote this version, so another reviewer must review and publish it.');
        expect(wrapper.find('[data-action="publish"]').exists()).toBe(false);
    });

    it('asks before leaving with unsaved changes', async () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(makeVersionDetail()),
            curriculum: vi.fn().mockResolvedValue(makeCurriculumDetail()),
            coverage: vi.fn().mockResolvedValue(makeCoverage()),
        });
        setCurriculumApi(api);
        const { wrapper, router } = await open(versionPath);

        await wrapper.get('input[name="textbook_edition"]').setValue('পরীক্ষা-৩');
        const event = new Event('beforeunload', { cancelable: true });
        window.dispatchEvent(event);
        expect(event.defaultPrevented).toBe(true);

        await router.push(`/admin/curricula/${CURRICULUM_ID}`);
        expect(confirm).toHaveBeenCalledWith('You have unsaved changes. Leave this page anyway?');
        expect(router.currentRoute.value.name).toBe('admin-curriculum-version');

        await router.push(`/admin/curricula/${CURRICULUM_ID}`);
        expect(router.currentRoute.value.name).toBe('admin-curriculum');
    });

    it('asks before opening another version with unsaved changes', async () => {
        const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(makeVersionDetail()) }));
        const { wrapper, router } = await open(versionPath);

        await wrapper.get('input[name="textbook_edition"]').setValue('পরীক্ষা-৩');
        await router.push(`/admin/curriculum-versions/${CURRENT_VERSION_ID}`);
        await settle();

        expect(confirm).toHaveBeenCalledTimes(1);
        expect(router.currentRoute.value.params.curriculumVersionId).toBe(CURRICULUM_VERSION_ID);
        expect((wrapper.get('input[name="textbook_edition"]').element as HTMLInputElement).value).toBe('পরীক্ষা-৩');

        await router.push(`/admin/curriculum-versions/${CURRENT_VERSION_ID}`);
        await settle();
        expect(confirm).toHaveBeenCalledTimes(2);
        expect(router.currentRoute.value.params.curriculumVersionId).toBe(CURRENT_VERSION_ID);
        wrapper.unmount();
    });

    it('shows a version the viewer cannot edit read-only with its history', async () => {
        const published = makeVersionDetail({
            id: CURRENT_VERSION_ID,
            status: 'published',
            is_own: false,
            problems: [],
            problem_count: 0,
            allowed_actions: { save: false, submit: false, request_changes: false, publish: false, discard: false },
            history: { entries: makeVersionDetail().history.entries, total: 12 },
        });
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(published),
            events: vi.fn().mockResolvedValue({
                data: [],
                meta: { current_page: 1, last_page: 2, per_page: 20, total: 12, from: null, to: null },
            }),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(`/admin/curriculum-versions/${CURRENT_VERSION_ID}`, [
            'platform.curriculum.view',
        ]);

        const view = wrapper.get('[data-testid="outline-view"]');
        expect(view.text()).toContain('Chapter 4: পরীক্ষামূলক অধ্যায় ৪');
        expect(view.text()).toContain('Page 28 · Problem 3');
        expect(view.text()).toContain('গুণ (introduces)');
        expect(view.text()).toContain('নামতা must be known before গুণ');
        expect(wrapper.text()).toContain('There is no action for you on this version right now.');

        await button(wrapper, 'Show the full history (12 events)').trigger('click');
        await settle();
        expect(api.events).toHaveBeenCalledWith(CURRENT_VERSION_ID, { page: 1 });
    });
});

describe('curriculum studio pages — the misconception catalogue (Phase 5)', () => {
    beforeAll(async () => {
        await Promise.all([
            import('@/pages/admin/AdminCurriculumPage.vue'),
            import('@/pages/admin/AdminCurriculumVersionPage.vue'),
            import('@/pages/admin/AdminMisconceptionsPage.vue'),
        ]);
    });

    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setCurriculumApi(null);
        document.body.innerHTML = '';
    });

    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('links the curriculum page to its misconception catalogue', async () => {
        setCurriculumApi(
            fakeCurriculumApi({
                curriculum: vi.fn().mockResolvedValue(makeCurriculumDetail()),
                coverage: vi.fn().mockResolvedValue(makeCoverage()),
            }),
        );
        const { wrapper } = await open(`/admin/curricula/${CURRICULUM_ID}`);

        const link = wrapper.get('[data-testid="misconception-catalogue-link"]');
        expect(link.text()).toBe('Open mistakes and question bank');
        expect(link.attributes('href')).toBe(`/admin/curricula/${CURRICULUM_ID}/misconceptions`);
    });

    it('edits the catalogue inside the document and always sends it', async () => {
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(makeVersionDetail({ misconceptions: [makeVersionMisconception(1)] })),
            saveDocument: vi.fn().mockResolvedValue(makeVersionDetail({ version: 4 })),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath);

        const editor = wrapper.get('[data-testid="misconception-editor"]');
        expect(editor.findAll('[data-testid="misconception-row"]')).toHaveLength(1);
        expect(editor.text()).toContain(
            'Name for the child: the skill they will practise, never a label for the child.',
        );

        await editor.get('[data-action="add-misconception"]').trigger('click');
        await settle();
        const row = wrapper.findAll('[data-testid="misconception-row"]')[1]!;
        await row.get('[name="misconception_key"]').setValue('test_skip_rows');
        await row.get('[name="misconception_title_bn"]').setValue('সারি বাদ দেওয়া');
        await wrapper.get('[data-testid="curriculum-editor"]').trigger('submit');
        await settle();

        const input = api.saveDocument.mock.calls[0]![1];
        expect(
            input.misconceptions.map((entry: { key: string; concept: string }) => [entry.key, entry.concept]),
        ).toEqual([
            ['test_mistake_1', 'test_multiplication'],
            ['test_skip_rows', ''],
        ]);
        expect(input.misconceptions[1].title).toEqual({ bn: 'সারি বাদ দেওয়া', en: null });
    });

    it('names the misconception of a refused submit and marks its missing text', async () => {
        const version = makeVersionDetail({
            misconceptions: [makeVersionMisconception(1, { learner_title: { bn: null, en: null } })],
        });
        const api = fakeCurriculumApi({
            version: vi.fn().mockResolvedValue(version),
            submit: vi.fn().mockRejectedValue(
                apiError(422, 'curriculum_version.incomplete', {
                    problems: [
                        {
                            code: 'misconception_texts_missing',
                            learning_misconception_id: MISCONCEPTION_ONE_ID,
                            locale: 'bn',
                        },
                    ],
                    problem_count: 1,
                }),
            ),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(versionPath);

        await wrapper.get('[data-testid="workflow-bar"] [data-action="submit"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        const problems = wrapper.get('[data-testid="problem-list"]').text();
        expect(problems).toContain('A mistake is missing its Bangla name for teachers');
        expect(problems).toContain('গুণকে যোগ ভাবা');
        expect(wrapper.get('[name="misconception_learner_title_bn"]').attributes('aria-invalid')).toBe('true');
    });

    it('shows the catalogue read-only to a reviewer', async () => {
        setCurriculumApi(
            fakeCurriculumApi({
                version: vi
                    .fn()
                    .mockResolvedValue(makeInReviewVersion({ misconceptions: [makeVersionMisconception(1)] })),
            }),
        );
        const { wrapper } = await open(versionPath, REVIEWER_KEYS);

        expect(wrapper.find('[data-testid="misconception-editor"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="misconception-view"]').text()).toContain('গুণকে যোগ ভাবা');
    });
});
