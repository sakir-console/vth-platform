import { describe, expect, it } from 'vitest';

import NeedsHelpList from '@/components/insights/NeedsHelpList.vue';
import {
    ASSESSMENT_ASSIGNMENT_ID,
    ASSESSMENT_INSTITUTE_ID,
    makeStudentRef,
    rosterEnrollmentId,
} from '@/test-utils/assessments';
import { makeInsightStudentRow } from '@/test-utils/insights';
import { mountWithApp } from '@/test-utils/mount';

function mountList(students = [makeInsightStudentRow(1), makeInsightStudentRow(2)], locale: 'bn' | 'en' = 'bn') {
    return mountWithApp(NeedsHelpList, {
        props: {
            students,
            activityDays: 14,
            instituteId: ASSESSMENT_INSTITUTE_ID,
            assignmentId: ASSESSMENT_ASSIGNMENT_ID,
        },
        locale,
    });
}

describe('NeedsHelpList', () => {
    it('lists only the children who need help, in the order sent (roll order), and counts the rest', () => {
        const rows = [
            makeInsightStudentRow(1),
            makeInsightStudentRow(2),
            // Roll 10 after roll 9: the server's order is kept as it is, never re-sorted by name or number.
            makeInsightStudentRow(9, { needs_help: true, student: makeStudentRef(9, { display_name: 'অমি' }) }),
            makeInsightStudentRow(10, { needs_help: true, student: makeStudentRef(10, { display_name: 'বীথি' }) }),
            makeInsightStudentRow(3),
        ];
        const { wrapper } = mountList(rows);

        expect(wrapper.get('caption').text()).toBe('যাদের একটু সাহায্য দরকার');
        expect(wrapper.findAll('thead th').every((th) => th.attributes('scope') === 'col')).toBe(true);
        const names = wrapper.findAll('[data-testid="needs-help-row"] th[scope="row"]').map((cell) => cell.text());
        expect(names).toEqual(['রিয়া', 'অমি', 'বীথি']);
        expect(wrapper.findAll('[data-testid="needs-help-row"] td:first-child').map((cell) => cell.text())).toEqual([
            '1',
            '9',
            '10',
        ]);
        expect(wrapper.get('[data-testid="others-on-track"]').text()).toBe('আর ২ জন ঠিকঠাক এগোচ্ছে');
        expect(wrapper.get('[data-testid="needs-help-row"] a').attributes('href')).toBe(
            `/instructor/${ASSESSMENT_INSTITUTE_ID}/classes/${ASSESSMENT_ASSIGNMENT_ID}/insights/students/${rosterEnrollmentId(1)}`,
        );
    });

    it('shows struggling concepts with how many more, returning mistakes and study days in text', () => {
        const { wrapper } = mountList([
            makeInsightStudentRow(1, {
                struggling: [{ name: 'যুক্তবর্ণ চেনা', lang: 'bn' }],
                struggling_count: 2,
                active_days: 4,
            }),
        ]);
        const cells = wrapper.findAll('[data-testid="needs-help-row"] td').map((cell) => cell.text());

        expect(cells[1]).toBe('যুক্তবর্ণ চেনা +১');
        expect(cells[2]).toBe('ক্ষ আর ক্ত গুলিয়ে ফেলা');
        expect(cells[3]).toBe('৪ দিন');
        expect(wrapper.text()).toContain('পড়ার দিন (গত ১৪ দিন)');
        expect(wrapper.find('[data-testid="others-on-track"]').exists()).toBe(false);
    });

    it('has no sort control and says so calmly when nobody needs help', () => {
        const { wrapper } = mountList([makeInsightStudentRow(2), makeInsightStudentRow(3)]);

        expect(wrapper.find('table').exists()).toBe(false);
        expect(wrapper.text()).toBe('এখন কারও আলাদা সাহায্য দরকার দেখা যাচ্ছে না।');
        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.find('button').exists()).toBe(false);
        expect(wrapper.find('[aria-sort]').exists()).toBe(false);
    });
});
