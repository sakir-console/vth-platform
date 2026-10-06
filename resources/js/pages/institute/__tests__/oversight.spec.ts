import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import { setInsightsApi } from '@/composables/useInsightsApi';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi } from '@/stores/auth';
import { makePage } from '@/test-utils/academics';
import { ASSESSMENT_INSTITUTE_ID, makeStudentRef } from '@/test-utils/assessments';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import {
    fakeInsightsApi,
    makeAssessmentOversightRow,
    makeCountBand,
    makeInstituteLearningOverview,
} from '@/test-utils/insights';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../InstituteAssessmentsPage.vue';
import '../InstituteLearningOverviewPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = ASSESSMENT_INSTITUTE_ID;

const admin = makeMe({
    contexts: [
        {
            type: 'institute',
            key: `institute:${INSTITUTE}`,
            institute_id: INSTITUTE,
            membership_id: fixtureId('MBR'),
            institute_name: 'রূপনগর',
            institute_name_en: null,
            roles: ['institute_admin'],
            disabled_features: [],
            paused_permissions: [],
        },
    ] as Me['contexts'],
    permissions: [
        {
            scope: 'institute',
            institute_id: INSTITUTE,
            keys: [
                'institute.learning_overview.view',
                'institute.assessments.oversee',
                'institute.academic_structure.view',
            ],
        },
    ],
});

async function open(path: string, locale: 'bn' | 'en' = 'bn') {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(admin) }));
    const mounted = mountWithApp(Root, { locale, attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await flushPromises();
    await flushPromises();

    return mounted;
}

/** Any child name of the fixtures, to prove none reaches the Institute Admin's pages. */
const NAMES = [1, 2, 3, 4, 5, 6].map((n) => makeStudentRef(n).display_name);

describe('Institute Admin learning summary', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setInsightsApi(null);
        document.body.innerHTML = '';
    });

    it('shows counts in text with bars, hidden counts as "দেখানো হয় না", and a small class as its enrolment only', async () => {
        const api = fakeInsightsApi({ learningOverview: vi.fn().mockResolvedValue(makeInstituteLearningOverview()) });
        setInsightsApi(api);
        const { wrapper } = await open(`/institute/${INSTITUTE}/learning-overview`);

        expect(api.learningOverview).toHaveBeenCalledWith(INSTITUTE, expect.any(AbortSignal));
        expect(wrapper.get('h1').text()).toBe('শেখার সারাংশ');
        expect(wrapper.get('[data-testid="overview-legend"]').text()).toBe(
            'কোনো সংখ্যা যদি ৫ জনের কম শিশুকে আলাদা করে চিনিয়ে দিতে পারত — যে দিক থেকেই হোক — তবে তা লুকানো থাকে।',
        );
        expect(wrapper.text()).toContain('এখানে কখনো কোনো শিশুর নাম দেখানো হয় না।');
        expect(wrapper.get('[data-testid="data-since"]').text()).toMatch(/^তথ্য .* থেকে$/);

        const [populated, small] = wrapper.findAll('[data-testid="overview-class"]');
        const subject = populated!.get('[data-testid="overview-subject"]');
        const bands = subject.findAll('[data-testid="count-band"]');
        expect(bands[0]!.text()).toBe('২১ জন');
        expect(bands[0]!.get('.count-band__bar').attributes('aria-hidden')).toBe('true');
        expect(bands[1]!.text()).toBe('দেখানো হয় না');
        expect(subject.text()).toContain('গুণ: ৬ জন');
        expect(subject.text()).toContain('চলছে ১টি · বন্ধ ২টি');
        expect(small!.get('[data-testid="small-class"]').text()).toBe(
            '৪ জন শিক্ষার্থী — ছোট শ্রেণির সংখ্যা দেখানো হয় না',
        );
        expect(small!.find('[data-testid="overview-subject"]').exists()).toBe(false);
        for (const name of NAMES) {
            expect(wrapper.text()).not.toContain(name);
        }
        // The Phase 5 links sit in the Institute Admin's navigation.
        expect(wrapper.find(`.panel-nav a[href="/institute/${INSTITUTE}/assessments"]`).exists()).toBe(true);
    });

    it('offers the same numbers as a table behind a toggle', async () => {
        setInsightsApi(
            fakeInsightsApi({ learningOverview: vi.fn().mockResolvedValue(makeInstituteLearningOverview()) }),
        );
        const { wrapper } = await open(`/institute/${INSTITUTE}/learning-overview`);
        const toggle = wrapper.get('[data-testid="overview-table-toggle"]');
        const table = wrapper.get(`#${toggle.attributes('aria-controls')}`);

        expect(table.isVisible()).toBe(false);
        await toggle.trigger('click');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(table.isVisible()).toBe(true);
        expect(table.get('caption').text()).toMatch(/: বিষয় অনুযায়ী সংখ্যা$/);
        const cells = table.findAll('tbody td').map((cell) => cell.text());
        expect(cells[0]).toBe('২১ জন');
        expect(cells[1]).toBe('দেখানো হয় না');
    });

    it('explains an institute without an active session', async () => {
        setInsightsApi(
            fakeInsightsApi({
                learningOverview: vi
                    .fn()
                    .mockResolvedValue(makeInstituteLearningOverview({ session: null, classes: [] })),
            }),
        );
        const { wrapper } = await open(`/institute/${INSTITUTE}/learning-overview`);

        expect(wrapper.text()).toContain('কোনো শিক্ষাবর্ষ এখন চালু নেই।');
    });
});

describe('Institute Admin check oversight', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setInsightsApi(null);
        document.body.innerHTML = '';
    });

    it('lists checks with participation bands and no results or names', async () => {
        const api = fakeInsightsApi({
            assessmentOversight: vi.fn().mockResolvedValue({
                ...makePage(
                    [
                        makeAssessmentOversightRow(),
                        makeAssessmentOversightRow({
                            id: fixtureId('ASMT', 2),
                            title: 'কাগজের যাচাই',
                            delivery: 'paper',
                            status: 'closed',
                            phase: 'closed',
                            participation: makeCountBand(null),
                        }),
                    ],
                    {},
                ),
                // A tightened threshold: the legend names what the server applied, never a fixed 5.
                min_group_size: 7,
            }),
        });
        setInsightsApi(api);
        const { wrapper } = await open(`/institute/${INSTITUTE}/assessments`);

        expect(api.assessmentOversight).toHaveBeenCalledWith(INSTITUTE, { page: 1 }, expect.any(AbortSignal));
        const rows = wrapper.findAll('[data-testid="oversight-row"]');
        expect(rows[0]!.get('[data-testid="count-band"]').text()).toBe('৫ জন');
        expect(rows[0]!.text()).toContain('ক শাখা');
        expect(rows[0]!.text()).toContain('ফোনে');
        expect(rows[1]!.get('[data-testid="count-band"]').text()).toBe('দেখানো হয় না');
        expect(rows[1]!.get('[data-testid="assessment-phase"]').text()).toBe('বন্ধ');
        expect(wrapper.text()).toContain('এখানে কোনো শিশুর ফল বা নাম দেখানো হয় না।');
        expect(wrapper.get('[data-testid="oversight-legend"]').text()).toContain('যে শাখায় ৭ জনের কম শিক্ষার্থী');
        expect(wrapper.text()).not.toMatch(/টির মধ্যে|ফলাফল দেখুন/);
        for (const name of NAMES) {
            expect(wrapper.text()).not.toContain(name);
        }
    });
});
