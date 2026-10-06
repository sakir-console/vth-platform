import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

import WeeklySummaryCard from '@/components/learning/WeeklySummaryCard.vue';
import { setInsightsApi } from '@/composables/useInsightsApi';
import { makeStaffMisconceptionRef } from '@/test-utils/assessments';
import { fakeInsightsApi, GUARDIAN_STUDENT_ID, makeGuardianWeeklySummary } from '@/test-utils/insights';
import { LEARNING_SUBJECT } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

async function mountCard(summary = makeGuardianWeeklySummary(), locale: 'bn' | 'en' = 'bn') {
    const api = fakeInsightsApi({ weeklySummary: vi.fn().mockResolvedValue(summary) });
    setInsightsApi(api);
    const mounted = mountWithApp(WeeklySummaryCard, {
        locale,
        props: { studentId: GUARDIAN_STUDENT_ID, childName: 'রাফি' },
    });
    await flushPromises();

    return { ...mounted, api };
}

describe('WeeklySummaryCard', () => {
    afterEach(() => setInsightsApi(null));

    it('builds the week’s sentences from the templates with Bengali digits', async () => {
        const { wrapper, api } = await mountCard(
            makeGuardianWeeklySummary({ days_studied: 3, lessons_finished: 2, practice_done: 1, assessments_done: 1 }),
        );

        expect(api.weeklySummary).toHaveBeenCalledWith(GUARDIAN_STUDENT_ID, null, expect.any(AbortSignal));
        const lines = wrapper.get('[data-testid="weekly-lines"]').text();
        expect(lines).toContain('এই সপ্তাহে রাফি ৩ দিন পড়েছে।');
        expect(lines).toContain('২টি পাঠ শেষ করেছে।');
        expect(lines).toContain('১ বার ছোট অনুশীলন করেছে।');
        expect(lines).toContain('১টি শ্রেণির যাচাই দিয়েছে।');

        const subject = wrapper.get('[data-testid="weekly-subject"]');
        expect(subject.text()).toContain('ভালো পারছে: স্বরবর্ণ চেনা।');
        expect(subject.text()).toContain('একটু সাহায্য লাগবে: ');
        expect(subject.text()).toContain('একটা ভুল বারবার হচ্ছে: ক্ষ আর ক্ত আলাদা করে চেনা।');
        expect(subject.text()).toContain('বাসায় যা করতে পারেন: খবরের কাগজে একসাথে ‘ক্ষ’ খুঁজে দেখুন।');
    });

    it('never shows a staff title or teacher tip, only the child-facing title and the home tip', async () => {
        const staff = makeStaffMisconceptionRef();
        const { wrapper } = await mountCard();

        expect(wrapper.text()).not.toContain(staff.title);
        expect(wrapper.text()).not.toContain(staff.teacher_tip!);
        expect(wrapper.text()).toContain(staff.learner_title);
    });

    it('shows seven day icons as decoration with their meaning in text, future days apart', async () => {
        const { wrapper } = await mountCard();

        const days = wrapper.findAll('.weekly-day');
        expect(days).toHaveLength(7);
        expect(wrapper.findAll('.weekly-day__icon').every((icon) => icon.attributes('aria-hidden') === 'true')).toBe(
            true,
        );
        // 2026-10-03 (today) studied; the rest of the week is still to come, the Friday a rest day in the future.
        expect(days[0]!.attributes('data-mark')).toBe('studied');
        expect(days[0]!.text()).toContain('পড়েছে');
        expect(days.slice(1).map((day) => day.attributes('data-mark'))).toEqual(Array(6).fill('future'));
        expect(days[1]!.text()).toContain('এখনো আসেনি');
    });

    it('marks days not studied and rest days of an earlier week, and says a quiet week kindly', async () => {
        const dates = [
            '2026-09-26',
            '2026-09-27',
            '2026-09-28',
            '2026-09-29',
            '2026-09-30',
            '2026-10-01',
            '2026-10-02',
        ];
        const { wrapper } = await mountCard(
            makeGuardianWeeklySummary({
                week: { start: '2026-09-26', end: '2026-10-02', is_current: false },
                days: dates.map((date) => ({ date, studied: false, rest: date === '2026-10-02', future: false })),
                days_studied: 0,
                quiet: true,
                lessons_finished: 0,
                practice_done: 0,
                assessments_done: 0,
                subjects: [],
            }),
        );

        const marks = wrapper.findAll('.weekly-day').map((day) => day.attributes('data-mark'));
        expect(marks).toEqual([...Array(6).fill('notStudied'), 'rest']);
        expect(wrapper.findAll('.weekly-day')[0]!.text()).toContain('পড়েনি');
        expect(wrapper.findAll('.weekly-day')[6]!.text()).toContain('ছুটির দিন');
        expect(wrapper.get('[data-testid="weekly-quiet"]').text()).toBe(
            'এই সপ্তাহে পড়া হয়নি। আজ একসাথে ৫ মিনিট বসে দেখুন।',
        );
        expect(wrapper.text()).not.toContain('পাঠ শেষ করেছে');
        // The earlier week is the pressed one.
        const pressed = wrapper.findAll('[data-testid="weekly-week"]').map((week) => week.attributes('aria-pressed'));
        expect(pressed).toEqual(['false', 'true', 'false', 'false']);
    });

    it('switches weeks through G1 and back to this week without a week', async () => {
        const { wrapper, api } = await mountCard();
        const weeks = wrapper.findAll('[data-testid="weekly-week"]');

        expect(weeks.map((week) => week.text())[0]).toBe('এই সপ্তাহ');
        expect(weeks).toHaveLength(4);

        await weeks[2]!.trigger('click');
        await flushPromises();
        expect(api.weeklySummary).toHaveBeenLastCalledWith(GUARDIAN_STUDENT_ID, '2026-09-19', expect.any(AbortSignal));

        await wrapper.findAll('[data-testid="weekly-week"]')[0]!.trigger('click');
        await flushPromises();
        expect(api.weeklySummary).toHaveBeenLastCalledWith(GUARDIAN_STUDENT_ID, null, expect.any(AbortSignal));
    });

    it('adds the staff notice only when staff insights are on', async () => {
        const on = (await mountCard()).wrapper;
        expect(on.get('[data-testid="weekly-staff-notice"]').text()).toBe(
            'আপনার সন্তানের শিক্ষক তার শ্রেণির শেখার চিত্র দেখতে পারেন; প্রতিটি দেখা লিপিবদ্ধ থাকে।',
        );

        const off = (await mountCard(makeGuardianWeeklySummary({ staff_insights: false }))).wrapper;
        expect(off.find('[data-testid="weekly-staff-notice"]').exists()).toBe(false);
    });

    it('explains a paused institute and a child who no longer studies there', async () => {
        const { wrapper } = await mountCard(
            makeGuardianWeeklySummary({
                available: false,
                paused: { learning: true, assessments: true },
                subjects: [],
                staff_insights: false,
            }),
        );

        // A paused learning feature is explained once, by the learning card below this one.
        expect(wrapper.find('[data-testid="weekly-paused"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('শেখার অংশটি বন্ধ রেখেছে');
        expect(wrapper.get('[data-testid="weekly-paused-assessments"]').text()).toBe(
            'প্রতিষ্ঠান এখন শ্রেণির যাচাই বন্ধ রেখেছে।',
        );
        expect(wrapper.get('[data-testid="weekly-unavailable"]').text()).toContain(
            'আপনার সন্তান এখন এই প্রতিষ্ঠানে পড়ে না',
        );
        expect(wrapper.find('.weekly-day').exists()).toBe(false);
    });

    it('shows one neutral note, no day strip and no pause, where learning never started (O-11)', async () => {
        const { wrapper } = await mountCard(
            makeGuardianWeeklySummary({
                learning_started: false,
                paused: { learning: false, assessments: false },
                days_studied: 0,
                quiet: true,
                lessons_finished: 0,
                practice_done: 0,
                assessments_done: 0,
                subjects: [],
                staff_insights: false,
            }),
        );

        expect(wrapper.get('[data-testid="weekly-not-started"]').text()).toBe(
            'এই প্রতিষ্ঠানে শেখার অংশ এখনো শুরু হয়নি। শুরু হলে সপ্তাহের খবর এখানে দেখা যাবে।',
        );
        expect(wrapper.find('[data-testid="weekly-days"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="weekly-quiet"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="weekly-paused-assessments"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('বন্ধ রেখেছে');
    });

    it('reads in English, names the subject and never uses a percentage', async () => {
        const { wrapper } = await mountCard(makeGuardianWeeklySummary({ days_studied: 2 }), 'en');

        expect(wrapper.text()).toContain('Days রাফি studied this week: 2.');
        expect(wrapper.text()).toContain(LEARNING_SUBJECT.name_en ?? LEARNING_SUBJECT.name);
        expect(wrapper.text()).toContain(
            "Your child's teacher can see how the class is learning; every view is recorded.",
        );
        expect(wrapper.text()).not.toContain('%');
    });
});
