import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { setAcademicApi } from '@/composables/useAcademicApi';
import { setGuardianApi } from '@/composables/useGuardianApi';
import { setInsightsApi } from '@/composables/useInsightsApi';
import { setLearningApi } from '@/composables/useLearningApi';
import { setAuthApi } from '@/stores/auth';
import { fakeAcademicApi, makeStudentAcademic } from '@/test-utils/academics';
import { makeStaffMisconceptionRef } from '@/test-utils/assessments';
import { fakeAuthApi } from '@/test-utils/auth';
import { fakeGuardianApi, makeChild, STUDENT_ID } from '@/test-utils/guardians';
import { fakeInsightsApi, makeGuardianWeeklySummary } from '@/test-utils/insights';
import { fakeLearningApi, makeGuardianChildLearning } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so the navigation never waits for the page module to be transformed.
import '../GuardianChildPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });

async function openChild(
    insights = fakeInsightsApi({ weeklySummary: vi.fn().mockResolvedValue(makeGuardianWeeklySummary()) }),
) {
    setGuardianApi(fakeGuardianApi({ getChild: vi.fn().mockResolvedValue(makeChild()) }));
    setAcademicApi(fakeAcademicApi({ childAcademic: vi.fn().mockResolvedValue(makeStudentAcademic()) }));
    setLearningApi(fakeLearningApi({ childLearning: vi.fn().mockResolvedValue(makeGuardianChildLearning()) }));
    setInsightsApi(insights);
    const mounted = mountWithApp(Root, { attachTo: document.body });
    await mounted.router.push(`/guardian/children/${STUDENT_ID}`);
    await flushPromises();
    await flushPromises();

    return { ...mounted, insights };
}

describe('guardian weekly summary (Phase 5, G1)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setAuthApi(fakeAuthApi());
    });

    afterEach(() => {
        setGuardianApi(null);
        setAcademicApi(null);
        setLearningApi(null);
        setInsightsApi(null);
        document.body.innerHTML = '';
    });

    it('shows the weekly card above the learning card, for this child only, naming the child', async () => {
        const { wrapper, insights } = await openChild();

        expect(insights.weeklySummary).toHaveBeenCalledWith(STUDENT_ID, null, expect.any(AbortSignal));
        const weekly = wrapper.get('[data-testid="weekly-summary-card"]');
        const learning = wrapper.get('[data-testid="child-learning-card"]');
        expect(weekly.element.nextElementSibling).toBe(learning.element);
        const name = makeChild().student.display_name!;
        expect(weekly.text()).toContain(`এই সপ্তাহে ${name} ১ দিন পড়েছে।`);
        expect(weekly.text()).toContain(
            'আপনার সন্তানের শিক্ষক তার শ্রেণির শেখার চিত্র দেখতে পারেন; প্রতিটি দেখা লিপিবদ্ধ থাকে।',
        );
        expect(weekly.text()).not.toContain(makeStaffMisconceptionRef().title);
    });

    it('switches to an earlier week through G1', async () => {
        const insights = fakeInsightsApi({
            weeklySummary: vi
                .fn()
                .mockResolvedValueOnce(makeGuardianWeeklySummary())
                .mockResolvedValueOnce(
                    makeGuardianWeeklySummary({
                        week: { start: '2026-09-26', end: '2026-10-02', is_current: false },
                        staff_insights: false,
                    }),
                ),
        });
        const { wrapper } = await openChild(insights);

        await wrapper.findAll('[data-testid="weekly-week"]')[1]!.trigger('click');
        await flushPromises();

        expect(insights.weeklySummary).toHaveBeenLastCalledWith(STUDENT_ID, '2026-09-26', expect.any(AbortSignal));
        expect(wrapper.findAll('[data-testid="weekly-week"]')[1]!.attributes('aria-pressed')).toBe('true');
        expect(wrapper.find('[data-testid="weekly-staff-notice"]').exists()).toBe(false);
    });

    it('keeps nothing about the child in browser storage', async () => {
        localStorage.clear();
        sessionStorage.clear();
        await openChild();

        const stored = JSON.stringify([
            Object.keys(localStorage).map((key) => localStorage.getItem(key)),
            Object.keys(sessionStorage).map((key) => sessionStorage.getItem(key)),
        ]);
        expect(stored).not.toContain('ক্ষ');
        expect(stored).not.toContain('days_studied');
    });
});
