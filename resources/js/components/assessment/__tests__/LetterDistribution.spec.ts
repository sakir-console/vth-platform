import { describe, expect, it } from 'vitest';

import LetterDistribution from '@/components/assessment/LetterDistribution.vue';
import { makeAssessmentResults } from '@/test-utils/assessments';
import { mountWithApp } from '@/test-utils/mount';

const [choice, number] = makeAssessmentResults().items;

describe('LetterDistribution', () => {
    it('counts each Latin letter A–D with "সঠিক" in text and the mistake beside a linked wrong letter', () => {
        const { wrapper } = mountWithApp(LetterDistribution, { props: { item: choice! } });
        const rows = wrapper.findAll('[data-testid="letter-row"]');

        expect(wrapper.get('h3').text()).toBe('প্রশ্ন ১: কোন শব্দে ‘ক্ষ’ আছে?');
        expect(wrapper.get('caption').text()).toBe('প্রশ্ন ১: কোন শব্দে ‘ক্ষ’ আছে?');
        expect(rows.map((row) => row.get('.option-letter').text())).toEqual(['A', 'B', 'C']);
        expect(rows.map((row) => row.findAll('td')[0]!.text())).toEqual(['১', '১', '০']);
        expect(rows[0]!.get('[data-testid="correct-marker"]').text()).toBe('সঠিক');
        expect(rows[1]!.find('[data-testid="correct-marker"]').exists()).toBe(false);
        expect(rows[1]!.get('.mistake-chip').text()).toBe('ক্ষ আর ক্ত গুলিয়ে ফেলা');
        expect(rows[2]!.findAll('td')[1]!.text()).toBe('—');
        expect(wrapper.text()).toContain('২ জন উত্তর দিয়েছে · ১ জন ঠিক');
        // Counts only: never a share or an average.
        expect(wrapper.text()).not.toMatch(/%|শতাংশ|গড়/);
    });

    it('lists wrong numbers in Bengali digits with their counts and mistakes', () => {
        const { wrapper } = mountWithApp(LetterDistribution, {
            props: { item: { ...number!, no_answer: 1 } },
        });
        const row = wrapper.get('[data-testid="wrong-number-row"]');

        expect(wrapper.find('[data-testid="letter-row"]').exists()).toBe(false);
        expect(row.get('th').text()).toBe('৪');
        expect(row.findAll('td')[0]!.text()).toBe('১');
        expect(row.get('.mistake-chip').text()).toBe('ক্ষ আর ক্ত গুলিয়ে ফেলা');
        expect(wrapper.text()).toContain('১ জন উত্তর দেয়নি');
    });

    it('keeps letters Latin in English and shows a withdrawn question without counts', () => {
        const english = mountWithApp(LetterDistribution, { props: { item: choice! }, locale: 'en' }).wrapper;
        expect(english.findAll('.option-letter').map((cell) => cell.text())).toEqual(['A', 'B', 'C']);
        expect(english.get('[data-testid="correct-marker"]').text()).toBe('Correct');

        const voided = mountWithApp(LetterDistribution, { props: { item: { ...choice!, voided: true } } }).wrapper;
        expect(voided.text()).toContain('এই প্রশ্নটি তুলে নেওয়া হয়েছে; হিসাবে ধরা হয়নি।');
        expect(voided.find('table').exists()).toBe(false);
    });
});
