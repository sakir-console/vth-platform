import { describe, expect, it } from 'vitest';

import PrintSheet from '@/components/assessment/PrintSheet.vue';
import { makePracticeSheet, makePrintItem } from '@/test-utils/assessments';
import { mountWithApp } from '@/test-utils/mount';

/** Items that carry their answers (as the practice sheet does), to prove the question copy never shows them. */
const items = [
    ...makePracticeSheet().questions,
    makePrintItem(3, {
        type: 'order',
        prompt: 'ছোট থেকে বড় সাজাও',
        options: [],
        order_items: ['১২', '৩', '৬'],
        answer: { letter: null, number: null, order: ['৩', '৬', '১২'], pairs: null },
    }),
    makePrintItem(4, {
        type: 'match',
        prompt: 'মিল করো',
        options: [],
        pairs: { left: ['ক্ষ', 'ক্ত'], right: ['রক্ত', 'পক্ষী'] },
        answer: {
            letter: null,
            number: null,
            order: null,
            pairs: [
                { left: 'ক্ষ', right: 'পক্ষী' },
                { left: 'ক্ত', right: 'রক্ত' },
            ],
        },
    }),
];

describe('PrintSheet', () => {
    it('prints the question copy with blank name, roll and date lines and never an answer', () => {
        const { wrapper } = mountWithApp(PrintSheet, {
            props: { items, copy: 'questions', title: 'কাগজের যাচাই', classLine: 'তৃতীয় শ্রেণি · ক শাখা · বাংলা' },
        });

        expect(wrapper.get('h2').text()).toBe('কাগজের যাচাই');
        expect(wrapper.text()).toContain('প্রশ্নপত্র');
        expect(wrapper.text()).toContain('নাম:');
        expect(wrapper.text()).toContain('রোল:');
        expect(wrapper.text()).toContain('তারিখ:');
        expect(wrapper.findAll('[data-testid="print-question"]')).toHaveLength(4);
        expect(wrapper.findAll('.print-q__letter').map((letter) => letter.text())).toEqual(['A.', 'B.', 'C.']);
        expect(wrapper.find('[data-testid="print-answer"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('A — পক্ষী');
        expect(wrapper.text()).not.toContain('৩ → ৬');
        expect(wrapper.text()).not.toContain('ক্ষ — পক্ষী');
        // The order items are printed as sent (shuffled), never solved.
        expect(wrapper.findAll('.print-q__items li').map((item) => item.text())).toEqual(['১২', '৩', '৬']);
    });

    it('prints the key with each answer', () => {
        const { wrapper } = mountWithApp(PrintSheet, {
            props: { items, copy: 'key', title: 'কাগজের যাচাই', dateLine: 'তারিখ: ৩ অক্টো, ২০২৬' },
        });
        const answers = wrapper.findAll('[data-testid="print-answer"]').map((answer) => answer.text());

        expect(wrapper.text()).toContain('উত্তরমালা');
        expect(wrapper.find('.print-sheet__lines').exists()).toBe(false);
        expect(answers).toEqual([
            'উত্তর: A — পক্ষী',
            'উত্তর: ২',
            'উত্তর: ৩ → ৬ → ১২',
            'উত্তর: ক্ষ — পক্ষী; ক্ত — রক্ত',
        ]);
    });

    it('keeps each question together on a page and holds no child data', () => {
        const { wrapper } = mountWithApp(PrintSheet, { props: { items, copy: 'questions', title: 'যাচাই' } });

        expect(wrapper.findAll('.print-q')).toHaveLength(4);
        expect(wrapper.html()).not.toMatch(/enrollment|display_name|roll_number/);
    });
});
