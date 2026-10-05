import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';

import AssessmentItemList from '@/components/assessment/AssessmentItemList.vue';
import { bankQuestionId, makeTeacherAssessmentItem } from '@/test-utils/assessments';
import { mountWithApp } from '@/test-utils/mount';
import { type DraftItem, draftItemOf } from '@/utils/assessments';

function mountList(items: DraftItem[], editable = true) {
    const mounted = mountWithApp(AssessmentItemList, {
        props: {
            items,
            editable,
            'onUpdate:items': (next: DraftItem[]) => mounted.wrapper.setProps({ items: next }),
        },
        attachTo: document.body,
    });

    return mounted;
}

const three = () => [1, 2, 3].map((n) => draftItemOf(makeTeacherAssessmentItem(n)));
const order = (items: DraftItem[]) => items.map((item) => item.question.question_id);

describe('AssessmentItemList', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('reorders with real buttons, keeps focus on the moved question and announces its place', async () => {
        const { wrapper } = mountList(three());
        const firstDown = wrapper.findAll('[data-move="1"]')[0]!;

        expect(firstDown.element.tagName).toBe('BUTTON');
        expect(firstDown.attributes('aria-label')).toBe('প্রশ্ন ১ নিচে নিন');
        expect(wrapper.findAll('[data-move="-1"]')[0]!.attributes('disabled')).toBeDefined();

        (firstDown.element as HTMLButtonElement).focus();
        await firstDown.trigger('click');
        await flushPromises();

        const updated = wrapper.emitted('update:items')?.[0]?.[0] as DraftItem[];
        expect(order(updated)).toEqual([bankQuestionId(2), bankQuestionId(1), bankQuestionId(3)]);
        const entries = wrapper.findAll('[data-item-entry]');
        expect(document.activeElement).toBe(entries[1]!.get('[data-move="1"]').element);
        expect(wrapper.get('[role="status"]').text()).toBe('প্রশ্নটি এখন ২ নম্বরে');
        expect(entries[1]!.text()).toContain('প্রশ্ন ২');

        // Moving the last question up; at the bottom edge focus stays on a usable control.
        await entries[1]!.get('[data-move="1"]').trigger('click');
        await flushPromises();
        const last = wrapper.findAll('[data-item-entry]')[2]!;
        expect(document.activeElement).toBe(last.get('[data-move="-1"]').element);
        expect(order(wrapper.props('items') as DraftItem[])).toEqual([
            bankQuestionId(2),
            bankQuestionId(3),
            bankQuestionId(1),
        ]);
    });

    it('removes a question', async () => {
        const { wrapper } = mountList(three());

        await wrapper.findAll('[data-testid="item-remove"]')[1]!.trigger('click');

        expect(order(wrapper.emitted('update:items')?.[0]?.[0] as DraftItem[])).toEqual([
            bankQuestionId(1),
            bankQuestionId(3),
        ]);
    });

    it('offers the new version of an outdated question and shows a voided one', async () => {
        const items = [
            draftItemOf(makeTeacherAssessmentItem(1, { outdated: true, current_question_id: bankQuestionId(9) })),
            draftItemOf(makeTeacherAssessmentItem(2, { voided: true })),
        ];
        const { wrapper } = mountList(items);

        expect(wrapper.text()).toContain('এই প্রশ্নের নতুন সংস্করণ এসেছে।');
        expect(wrapper.text()).toContain('এই প্রশ্নটি তুলে নেওয়া হয়েছে; কোনো হিসাবে ধরা হবে না।');
        const replace = wrapper.get('[data-testid="item-replace"]');
        expect(replace.text()).toBe('নতুন সংস্করণ নিন');

        await replace.trigger('click');
        expect(wrapper.emitted('replace')).toEqual([[0]]);
    });

    it('is read-only once published', () => {
        const { wrapper } = mountList(three(), false);

        expect(wrapper.findAll('[data-testid="assessment-item"]')).toHaveLength(3);
        expect(wrapper.find('button').exists()).toBe(false);
    });
});
