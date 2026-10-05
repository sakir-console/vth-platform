import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

import QuestionPicker from '@/components/assessment/QuestionPicker.vue';
import { setAssessmentsApi } from '@/composables/useAssessmentsApi';
import {
    ASSESSMENT_ASSIGNMENT_ID,
    ASSESSMENT_INSTITUTE_ID,
    bankLineageId,
    fakeAssessmentsApi,
    makeBankPage,
    makeBankQuestion,
    TOPIC_LINEAGE_ID,
} from '@/test-utils/assessments';
import { mountWithApp } from '@/test-utils/mount';

async function mountPicker(props: Record<string, unknown> = {}, page = makeBankPage()) {
    const api = fakeAssessmentsApi({ bank: vi.fn().mockResolvedValue(page) });
    setAssessmentsApi(api);
    const mounted = mountWithApp(QuestionPicker, {
        props: {
            instituteId: ASSESSMENT_INSTITUTE_ID,
            assignmentId: ASSESSMENT_ASSIGNMENT_ID,
            delivery: 'in_app',
            chosen: [],
            ...props,
        },
    });
    await flushPromises();

    return { ...mounted, api };
}

const lastQuery = (api: ReturnType<typeof fakeAssessmentsApi>) => api.bank.mock.lastCall?.[2];

describe('QuestionPicker', () => {
    afterEach(() => setAssessmentsApi(null));

    it('loads the first page and shows each question with its answer key and mistake chips', async () => {
        const { wrapper, api } = await mountPicker();

        expect(api.bank).toHaveBeenCalledWith(
            ASSESSMENT_INSTITUTE_ID,
            ASSESSMENT_ASSIGNMENT_ID,
            { page: 1 },
            expect.any(AbortSignal),
        );
        const cards = wrapper.findAll('[data-testid="bank-question"]');
        expect(cards).toHaveLength(2);
        const options = cards[0]!.findAll('[data-testid="bank-option"]');
        expect(options.map((option) => option.find('.option-letter').text())).toEqual(['A', 'B', 'C']);
        expect(options[0]!.find('[data-testid="correct-marker"]').text()).toBe('সঠিক');
        expect(options[1]!.find('[data-testid="correct-marker"]').exists()).toBe(false);
        expect(options[1]!.get('[data-testid="mistake-chip"]').text()).toBe('ক্ষ আর ক্ত গুলিয়ে ফেলা');
        // The number question: its answer in Bengali digits and the linked wrong number.
        expect(cards[1]!.text()).toContain('উত্তর: ২');
        expect(cards[1]!.text()).toContain('ভুল উত্তর ৪');
        expect(cards[0]!.text()).toContain('উৎস: যুক্তবর্ণের প্রশ্ন');
    });

    it('sends each filter, paper_only only when ticked, and returns to page 1', async () => {
        const { wrapper, api } = await mountPicker();

        await wrapper.get('select[name="topic_lineage_id"]').setValue(TOPIC_LINEAGE_ID);
        await flushPromises();
        expect(lastQuery(api)).toEqual({ topic_lineage_id: TOPIC_LINEAGE_ID, page: 1 });

        await wrapper.get('select[name="type"]').setValue('number');
        await flushPromises();
        expect(lastQuery(api)).toEqual({ topic_lineage_id: TOPIC_LINEAGE_ID, type: 'number', page: 1 });

        await wrapper.get('[data-testid="paper-only"]').setValue(true);
        await flushPromises();
        expect(lastQuery(api)).toEqual({
            topic_lineage_id: TOPIC_LINEAGE_ID,
            type: 'number',
            paper_only: true,
            page: 1,
        });

        await wrapper.get('[data-testid="paper-only"]').setValue(false);
        await flushPromises();
        expect(lastQuery(api)).not.toHaveProperty('paper_only');
        expect(wrapper.get('[data-testid="paper-only"]').element.closest('label')?.textContent).toContain(
            'শুধু কাগজে দেওয়া যায় এমন',
        );
    });

    it('starts with only paper questions for a paper check and refuses a question paper cannot hold', async () => {
        const page = makeBankPage({ data: [makeBankQuestion('order', {}, 3)] });
        const { wrapper, api } = await mountPicker({ delivery: 'paper' }, page);

        expect(lastQuery(api)).toEqual({ paper_only: true, page: 1 });
        expect(wrapper.text()).toContain('ছাপানো কাগজে দেওয়া যায় না');
        expect(wrapper.get('[data-testid="bank-add"]').attributes('disabled')).toBeDefined();
    });

    it('warns when a question was already in an ended check', async () => {
        const page = makeBankPage({ data: [makeBankQuestion('choice', { used_in_ended_checks: 1 })] });
        const { wrapper } = await mountPicker({}, page);

        expect(wrapper.get('[data-testid="used-before"]').text()).toBe(
            'এই প্রশ্নটি আগে যাচাইয়ে এসেছে; শিক্ষার্থীরা উত্তরটি জেনে থাকতে পারে',
        );
    });

    it('adds a question, marks a chosen lineage as added, and stops at the limit', async () => {
        const { wrapper } = await mountPicker({ chosen: [bankLineageId(2)] });
        const buttons = wrapper.findAll('[data-testid="bank-add"]');

        expect(buttons[0]!.text()).toBe('যোগ করুন');
        expect(buttons[1]!.text()).toBe('যোগ হয়েছে');
        expect(buttons[1]!.attributes('disabled')).toBeDefined();

        await buttons[0]!.trigger('click');
        expect(wrapper.emitted('add')?.[0]?.[0]).toMatchObject({ question_id: makeBankQuestion('choice').question_id });

        await wrapper.setProps({ full: true });
        expect(wrapper.text()).toContain('একটি যাচাইয়ে সর্বোচ্চ ২০টি প্রশ্ন রাখা যায়।');
        expect(wrapper.get('[data-testid="bank-add"]').attributes('disabled')).toBeDefined();
    });

    it('explains an empty bank when the curriculum is not published', async () => {
        const { wrapper } = await mountPicker({}, makeBankPage({ data: [], curriculum_available: false }));

        expect(wrapper.text()).toContain('এই বিষয়ের পাঠ্যক্রম এখনো প্রকাশিত হয়নি, তাই প্রশ্নভান্ডার খালি।');
    });
});
