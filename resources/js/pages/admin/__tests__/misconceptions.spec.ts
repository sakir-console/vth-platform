import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, RouterView } from 'vue-router';

import { setCurriculumApi } from '@/composables/useCurriculumApi';
import { createAppRouter } from '@/router';
import { useAuthStore } from '@/stores/auth';
import { makeMe } from '@/test-utils/auth';
import {
    AUTHOR_KEYS,
    CONCEPT_TABLES_ID,
    CURRICULUM_ID,
    fakeCurriculumApi,
    makeMisconceptionCatalogue,
    REVIEWER_KEYS,
} from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

const Root = defineComponent({ render: () => h(RouterView) });
const path = `/admin/curricula/${CURRICULUM_ID}/misconceptions`;

async function open(keys: string[] = AUTHOR_KEYS, locale: 'bn' | 'en' = 'en') {
    const mounted = mountWithApp(Root, { locale, attachTo: document.body });
    useAuthStore(mounted.pinia).user = makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: [{ scope: 'platform', keys }],
    });
    await mounted.router.push(path);
    await flushPromises();
    await flushPromises();

    return mounted;
}

describe('misconception catalogue page', () => {
    beforeAll(async () => {
        await import('@/pages/admin/AdminMisconceptionsPage.vue');
    });

    beforeEach(() => {
        document.body.innerHTML = '';
    });

    afterEach(() => {
        setCurriculumApi(null);
        vi.restoreAllMocks();
    });

    it('is the admin-curriculum-misconceptions route, open to curriculum or lesson viewers', () => {
        const router = createAppRouter(createMemoryHistory());
        const route = router.resolve(path);

        expect(route.name).toBe('admin-curriculum-misconceptions');
        expect(route.params.curriculumId).toBe(CURRICULUM_ID);
        expect(route.meta).toMatchObject({
            requiresAuth: true,
            context: 'platform',
            audience: 'staff',
            metaKey: 'contentPanel',
            platformPermission: ['platform.curriculum.view', 'platform.content.view'],
        });
        expect(router.resolve('/admin/curricula/not-a-ulid/misconceptions').name).not.toBe(
            'admin-curriculum-misconceptions',
        );
    });

    it('lists every misconception with its usage, the child’s name and the warnings', async () => {
        const api = fakeCurriculumApi({
            misconceptionCatalogue: vi.fn().mockResolvedValue(makeMisconceptionCatalogue()),
        });
        setCurriculumApi(api);
        const { wrapper } = await open(AUTHOR_KEYS, 'bn');

        expect(api.misconceptionCatalogue).toHaveBeenCalledWith(CURRICULUM_ID, null, expect.any(AbortSignal));
        expect(wrapper.get('h1').text()).toBe('ভুলের ধরন ও প্রশ্নভান্ডার — গণিত, তৃতীয় শ্রেণি');
        expect(wrapper.text()).toContain('সংস্করণ ১ · পাঠ্যবই পরীক্ষা-১');

        const rows = wrapper.findAll('[data-testid="catalogue-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0]!.findAll('td').map((cell) => cell.text())).toEqual(['গুণ', '২', '১', '১', 'নেই']);
        expect(rows[0]!.get('th').text()).toContain('শিশু দেখে: গুণ আর যোগ আলাদা করে চেনা');
        expect(rows[1]!.findAll('[data-testid="catalogue-warning"]').map((warning) => warning.text())).toEqual([
            '⚠ এখনো অনুশীলন-সেট নেই',
            '⚠ লিঙ্ক করা প্রশ্ন কম',
        ]);
        expect(wrapper.get('table caption').text()).toBe('ভুলের ধরন, যুক্ত প্রশ্ন ও অনুশীলন-সেট');
        expect(wrapper.findAll('th[scope="col"]')).toHaveLength(6);
    });

    it('filters by concept', async () => {
        setCurriculumApi(
            fakeCurriculumApi({ misconceptionCatalogue: vi.fn().mockResolvedValue(makeMisconceptionCatalogue()) }),
        );
        const { wrapper } = await open();

        await wrapper.get('[data-testid="catalogue-concept-filter"]').setValue(CONCEPT_TABLES_ID);
        const rows = wrapper.findAll('[data-testid="catalogue-row"]');
        expect(rows).toHaveLength(1);
        expect(rows[0]!.text()).toContain('নামতা বাদ দিয়ে গোনা');

        await wrapper.get('[data-testid="catalogue-concept-filter"]').setValue('');
        expect(wrapper.findAll('[data-testid="catalogue-row"]')).toHaveLength(2);
    });

    it('links authors to a new practice set or question set of this curriculum', async () => {
        setCurriculumApi(
            fakeCurriculumApi({ misconceptionCatalogue: vi.fn().mockResolvedValue(makeMisconceptionCatalogue()) }),
        );
        const { wrapper } = await open(AUTHOR_KEYS);

        expect(wrapper.get('[data-testid="new-practice-set"]').attributes('href')).toBe(
            `/admin/contents/new?kind=practice&curriculum=${CURRICULUM_ID}`,
        );
        expect(wrapper.get('[data-testid="new-question-set"]').attributes('href')).toBe(
            `/admin/contents/new?kind=question_set&curriculum=${CURRICULUM_ID}`,
        );
        expect(wrapper.get('a.panel-back').attributes('href')).toBe(`/admin/curricula/${CURRICULUM_ID}`);
    });

    it('offers no new content to a reviewer', async () => {
        setCurriculumApi(
            fakeCurriculumApi({ misconceptionCatalogue: vi.fn().mockResolvedValue(makeMisconceptionCatalogue()) }),
        );
        const { wrapper } = await open(REVIEWER_KEYS);

        expect(wrapper.find('[data-testid="new-practice-set"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-testid="catalogue-row"]')).toHaveLength(2);
    });

    it('sends a lesson viewer without curriculum access back to the lessons', async () => {
        setCurriculumApi(
            fakeCurriculumApi({ misconceptionCatalogue: vi.fn().mockResolvedValue(makeMisconceptionCatalogue()) }),
        );
        const { wrapper } = await open(['platform.content.view']);

        expect(wrapper.get('a.panel-back').attributes('href')).toBe('/admin/contents');
    });

    it('says when the curriculum has no version to show', async () => {
        setCurriculumApi(
            fakeCurriculumApi({
                misconceptionCatalogue: vi
                    .fn()
                    .mockResolvedValue(makeMisconceptionCatalogue({ curriculum_version: null, misconceptions: [] })),
            }),
        );
        const { wrapper } = await open();

        expect(wrapper.get('[data-testid="catalogue-no-version"]').text()).toBe(
            'This curriculum has no published version or draft.',
        );
        expect(wrapper.find('[data-testid="misconception-catalogue"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="new-practice-set"]').exists()).toBe(false);
    });
});
