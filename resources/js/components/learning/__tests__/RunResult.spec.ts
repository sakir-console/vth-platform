import { describe, expect, it } from 'vitest';

import type { RunResult as RunResultData } from '@/api/learning';
import RunResult from '@/components/learning/RunResult.vue';
import { LEARNING_CLASS_SUBJECT_ID, makeConceptRef, makeRunResult } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

/** A passed relearn of a walk's root: the walk changed no state (D-164), and tomorrow's refresher confirms it. */
function walkRelearn(overrides: Partial<RunResultData> = {}): RunResultData {
    return makeRunResult({
        concepts: [
            { concept: makeConceptRef(), state_before: 'struggling', state_after: 'struggling', evidence: false },
        ],
        next: { type: 'refresher_tomorrow', class_subject_id: LEARNING_CLASS_SUBJECT_ID, due_on: '2026-10-05' },
        ...overrides,
    });
}

describe('RunResult', () => {
    it('explains beside an unchanged idea of a passed walk lesson that its dots grow after tomorrow’s refresher', () => {
        const { wrapper } = mountWithApp(RunResult, { props: { result: walkRelearn(), walk: true } });

        expect(wrapper.get('#run-result-title').text()).toBe('দারুণ! তুমি পাঠটা বুঝে গেছ');
        const row = wrapper.get('.learn-concept');
        expect(row.text()).toContain('আরেকটু সাহায্য লাগবে');
        expect(row.get('[data-testid="dots-after-refresher"]').text()).toBe('কালকের ছোট ঝালাইটা ঠিক হলে দাগ বাড়বে');
    });

    it.each([
        ['outside a walk', walkRelearn(), false],
        ['for a walk lesson not passed', walkRelearn({ outcome: 'not_yet' }), true],
        ['when the walk goes on', walkRelearn({ next: { type: 'continue_remediation', remediation_id: 'W1' } }), true],
    ] as const)('adds no refresher note %s', (_, result, walk) => {
        const { wrapper } = mountWithApp(RunResult, { props: { result, walk } });

        expect(wrapper.find('[data-testid="dots-after-refresher"]').exists()).toBe(false);
    });
});
