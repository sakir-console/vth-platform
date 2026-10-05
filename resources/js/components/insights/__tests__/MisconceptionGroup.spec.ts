import { describe, expect, it } from 'vitest';

import type { StudentRef } from '@/api/assessments';
import MisconceptionGroup from '@/components/insights/MisconceptionGroup.vue';
import {
    ASSESSMENT_ASSIGNMENT_ID,
    ASSESSMENT_INSTITUTE_ID,
    makeStaffMisconceptionRef,
    makeStudentRef,
    rosterEnrollmentId,
} from '@/test-utils/assessments';
import { makeMisconceptionInsight } from '@/test-utils/insights';
import { MISCONCEPTION_ID } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

const students: ReadonlyMap<string, StudentRef> = new Map(
    [1, 2, 3, 4].map((n) => [rosterEnrollmentId(n), makeStudentRef(n)]),
);

function mountGroup(insight = makeMisconceptionInsight()) {
    return mountWithApp(MisconceptionGroup, {
        props: { insight, students, instituteId: ASSESSMENT_INSTITUTE_ID, assignmentId: ASSESSMENT_ASSIGNMENT_ID },
    });
}

describe('MisconceptionGroup', () => {
    it('shows the staff title, its concept and the counts in text', () => {
        const { wrapper } = mountGroup(
            makeMisconceptionInsight({
                recurring_ids: [rosterEnrollmentId(1), rosterEnrollmentId(3), rosterEnrollmentId(4)],
                seen_count: 4,
                fading_count: 2,
            }),
        );

        expect(wrapper.get('h3').text()).toBe('ক্ষ আর ক্ত গুলিয়ে ফেলা');
        expect(wrapper.text()).toContain('ধারণা: গুণ');
        expect(wrapper.get('[data-testid="misconception-counts"]').text()).toContain('৩ জনের বারবার হচ্ছে');
        expect(wrapper.text()).toContain('আরও ৪ জনের একবার');
        expect(wrapper.text()).toContain('২ জনের এখন আর হচ্ছে না');
        // The child-facing title is never shown to staff here, and nothing is a ranking.
        expect(wrapper.text()).not.toContain('ক্ষ আর ক্ত আলাদা করে চেনা');
    });

    it('keeps the names in the server order (roll order) behind a disclosure, with in-tests names', async () => {
        const { wrapper } = mountGroup(
            makeMisconceptionInsight({
                recurring_ids: [rosterEnrollmentId(3), rosterEnrollmentId(1)],
                in_tests_ids: [rosterEnrollmentId(2), rosterEnrollmentId(4)],
            }),
        );
        const toggle = wrapper.get('[data-testid="misconception-names-toggle"]');

        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(toggle.attributes('aria-controls')).toBe(
            wrapper.get('[data-testid="misconception-names"]').attributes('id'),
        );

        await toggle.trigger('click');

        expect(toggle.attributes('aria-expanded')).toBe('true');
        const links = wrapper.findAll('[data-testid="recurring-names"] a');
        expect(links.map((link) => link.text())).toEqual(['তানিয়া', 'রিয়া']);
        expect(links[0]!.attributes('href')).toBe(
            `/instructor/${ASSESSMENT_INSTITUTE_ID}/classes/${ASSESSMENT_ASSIGNMENT_ID}/insights/students/${rosterEnrollmentId(3)}`,
        );
        expect(wrapper.get('[data-testid="in-tests"]').text()).toBe('শ্রেণির যাচাইয়ে দেখা গেছে: সামি, রাফি');
    });

    it('highlights the teacher tip and offers the practice sheet only when practice exists', () => {
        const { wrapper } = mountGroup();

        expect(wrapper.get('[data-testid="teacher-tip"]').text()).toContain('দুটি বর্ণ পাশাপাশি লিখে পার্থক্য দেখান।');
        expect(wrapper.text()).toContain('অ্যাপে অনুশীলন আছে');
        expect(wrapper.get('[data-testid="print-practice"]').attributes('href')).toBe(
            `/instructor/${ASSESSMENT_INSTITUTE_ID}/classes/${ASSESSMENT_ASSIGNMENT_ID}/misconceptions/${MISCONCEPTION_ID}/practice-sheet`,
        );
        expect(wrapper.get('[data-testid="print-practice"]').text()).toBe('অনুশীলনের কাগজ ছাপুন');

        const without = mountGroup(
            makeMisconceptionInsight({
                practice_available: false,
                misconception: makeStaffMisconceptionRef({ teacher_tip: null }),
                recurring_ids: [],
                in_tests_ids: [],
            }),
        ).wrapper;

        expect(without.text()).toContain('অ্যাপে অনুশীলন এখনো নেই');
        expect(without.find('[data-testid="print-practice"]').exists()).toBe(false);
        expect(without.find('[data-testid="teacher-tip"]').exists()).toBe(false);
        expect(without.find('[data-testid="misconception-names-toggle"]').exists()).toBe(false);
    });

    it('never offers a sort control', () => {
        const { wrapper } = mountGroup();

        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.text()).not.toMatch(/সাজান|sort/i);
    });
});
