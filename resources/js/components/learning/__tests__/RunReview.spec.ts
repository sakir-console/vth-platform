import { describe, expect, it } from 'vitest';

import type { ReviewedQuestion } from '@/api/learning';
import RunReview from '@/components/learning/RunReview.vue';
import { fixtureId } from '@/test-utils/library';
import { makeReviewedQuestion } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

const YOURS = 'তোমার উত্তর';
const RIGHT = 'সঠিক উত্তর';

function questions(): ReviewedQuestion[] {
    const given = { option_key: null, number: null, item_texts: null, correct: false };

    return [
        makeReviewedQuestion({ given: { ...given, option_key: 1 } }),
        makeReviewedQuestion({
            run_question_id: fixtureId('QST', 2),
            type: 'number',
            options: [],
            correct_number: 12,
            given: { ...given, number: 7 },
        }),
        makeReviewedQuestion({
            run_question_id: fixtureId('QST', 3),
            type: 'match',
            options: [],
            correct_items: [
                { text: 'red', match_text: 'লাল', feedback: null },
                { text: 'blue', match_text: 'নীল', feedback: 'blue আকাশের রং' },
            ],
            given: { ...given, item_texts: ['লাল', 'সবুজ'] },
        }),
        makeReviewedQuestion({
            run_question_id: fixtureId('QST', 4),
            type: 'order',
            options: [],
            correct_items: [
                { text: 'You', match_text: null, feedback: null },
                { text: 'are', match_text: null, feedback: null },
                { text: 'kind', match_text: null, feedback: null },
            ],
            given: { ...given, item_texts: ['are', 'You', 'kind'] },
        }),
        makeReviewedQuestion({
            run_question_id: fixtureId('QST', 5),
            type: 'blank',
            given: { ...given, option_key: 3 },
        }),
    ];
}

describe('RunReview', () => {
    it('shows the child’s answer first and the right one second for every question type', () => {
        const { wrapper } = mountWithApp(RunReview, { props: { review: questions(), withheld: 0 } });
        const items = wrapper.findAll('.run-review__item');

        expect(items.map((item) => item.attributes('data-type'))).toEqual([
            'choice',
            'number',
            'match',
            'order',
            'blank',
        ]);

        for (const item of items) {
            const labels = item
                .findAll('dt, th[scope="col"], .run-review__label')
                .map((label) => label.text())
                .filter((text) => text === YOURS || text === RIGHT);
            expect(labels, item.attributes('data-type')).toEqual([YOURS, RIGHT]);
            expect(item.findAll('[data-answer]').map((part) => part.attributes('data-answer'))[0]).toBe('given');
        }

        const [, , match, order] = items;
        const row = match!.findAll('tbody tr')[1]!;
        expect(row.get('[data-answer="given"]').text()).toContain('সবুজ');
        // The pair's own feedback stays beside the child's choice.
        expect(row.get('[data-answer="given"]').text()).toContain('blue আকাশের রং');
        expect(row.get('[data-answer="right"]').text()).toBe('নীল');
        expect(order!.findAll('[data-answer="given"] li').map((li) => li.text())).toEqual(['are', 'You', 'kind']);
        expect(order!.findAll('[data-answer="right"] li').map((li) => li.text())).toEqual(['You', 'are', 'kind']);
        wrapper.unmount();
    });
});
