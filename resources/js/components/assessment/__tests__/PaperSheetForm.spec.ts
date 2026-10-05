import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

import type { PaperSheet } from '@/api/assessments';
import PaperSheetForm from '@/components/assessment/PaperSheetForm.vue';
import { assessmentItemId, makePaperSheet, makePaperSheetItem } from '@/test-utils/assessments';
import { mountWithApp } from '@/test-utils/mount';

function mountForm(
    sheet: PaperSheet = makePaperSheet(),
    props: Record<string, unknown> = {},
    locale: 'bn' | 'en' = 'bn',
) {
    return mountWithApp(PaperSheetForm, { props: { sheet, ...props }, locale, attachTo: document.body });
}

describe('PaperSheetForm', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    it('groups each question in a fieldset with a legend and large A–D radios plus "উত্তর নেই"', () => {
        const { wrapper } = mountForm();
        const [choice, number] = wrapper.findAll('[data-testid="sheet-item"]');

        expect(choice!.element.tagName).toBe('FIELDSET');
        expect(choice!.findAll('legend span').map((part) => part.text())).toEqual(['প্রশ্ন ১', 'কোন শব্দে ‘ক্ষ’ আছে?']);
        const radios = choice!.findAll('input[type="radio"]');
        expect(radios.map((radio) => radio.attributes('value'))).toEqual(['A', 'B', 'C', 'none']);
        // One radio group per question: one answer at most.
        expect(new Set(radios.map((radio) => radio.attributes('name'))).size).toBe(1);
        expect(choice!.findAll('.sheet-choice__face').map((face) => face.text())).toEqual(['A', 'B', 'C', 'উত্তর নেই']);
        expect(radios[1]!.attributes('aria-label')).toBe('B: রক্ত');
        expect(number!.get('legend').text()).toContain('কয়টি শব্দে ‘ক্ষ’ আছে?');
        expect(number!.find('input[inputmode="numeric"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="sheet-save-next"]').text()).toBe('সংরক্ষণ করে পরের জন');
        expect(wrapper.get('[data-testid="sheet-status"]').attributes('aria-live')).toBe('polite');
        expect(wrapper.get('[data-testid="sheet-absent"]').attributes('role')).toBe('switch');
    });

    it('sends one answer per question, Bengali digits as a number, and asks for the next child', async () => {
        const { wrapper } = mountForm();
        const choice = wrapper.findAll('[data-testid="sheet-item"]')[0]!;

        await choice.findAll('input[type="radio"]')[0]!.setValue(true);
        await choice.findAll('input[type="radio"]')[1]!.setValue(true);
        expect((choice.findAll('input[type="radio"]')[0]!.element as HTMLInputElement).checked).toBe(false);
        await wrapper.get('[data-testid="sheet-number"]').setValue('৪');
        expect(wrapper.emitted('dirty')?.at(-1)).toEqual([true]);

        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('save')).toEqual([
            [
                {
                    version: null,
                    absent: false,
                    marks: [
                        { item_id: assessmentItemId(1), option_letter: 'B' },
                        { item_id: assessmentItemId(2), number: 4 },
                    ],
                },
                true,
            ],
        ]);
    });

    it('records "উত্তর নেই" for either kind of question, and a plain save stays on the child', async () => {
        const { wrapper } = mountForm(makePaperSheet({ version: 2 }));
        const choice = wrapper.findAll('[data-testid="sheet-item"]')[0]!;

        await choice.findAll('input[type="radio"]')[2]!.setValue(true);
        await wrapper.get('[data-testid="sheet-letter-none"]').setValue(true);
        expect((choice.findAll('input[type="radio"]')[2]!.element as HTMLInputElement).checked).toBe(false);
        await wrapper.get('[data-testid="sheet-number"]').setValue('7');
        await wrapper.get('[data-testid="sheet-no-answer"]').setValue(true);
        expect(wrapper.get('[data-testid="sheet-number"]').attributes('disabled')).toBeDefined();

        await wrapper.get('[data-testid="sheet-save"]').trigger('click');

        expect(wrapper.emitted('save')?.[0]).toEqual([
            {
                version: 2,
                absent: false,
                marks: [
                    { item_id: assessmentItemId(1), no_answer: true },
                    { item_id: assessmentItemId(2), no_answer: true },
                ],
            },
            false,
        ]);
    });

    it('refuses to send while a question has no answer, and moves focus to it', async () => {
        const { wrapper } = mountForm();

        await wrapper.findAll('[data-testid="sheet-item"]')[0]!.findAll('input[type="radio"]')[0]!.setValue(true);
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.emitted('save')).toBeUndefined();
        expect(wrapper.get('[data-testid="sheet-status"]').text()).toBe(
            'প্রতিটি প্রশ্নের একটি উত্তর বাছুন, বা ‘উত্তর নেই’ দিন।',
        );
        expect(wrapper.findAll('[data-testid="sheet-item"]')[1]!.classes()).toContain('is-missing');
        expect(document.activeElement).toBe(wrapper.get('[data-testid="sheet-number"]').element);

        await wrapper.get('[data-testid="sheet-number"]').setValue('abc');
        expect(wrapper.text()).toContain('একটি পূর্ণ সংখ্যা লিখুন।');
    });

    it('marks a child absent without any answers', async () => {
        const { wrapper } = mountForm(makePaperSheet({ version: 3 }));

        await wrapper.get('[data-testid="sheet-absent"]').setValue(true);
        expect(wrapper.find('[data-testid="sheet-item"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('অনুপস্থিত হলে কোনো উত্তর তোলা হবে না।');

        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('save')).toEqual([[{ version: 3, absent: true }, true]]);
    });

    it('shows saved marks, numbers in Bengali digits, and a new sheet resets the form', async () => {
        const entered = makePaperSheet({
            status: 'entered',
            version: 1,
            marks: [
                { item_id: assessmentItemId(1), option_letter: 'C', number: null, no_answer: false, correct: false },
                { item_id: assessmentItemId(2), option_letter: null, number: 4, no_answer: false, correct: false },
            ],
        });
        const { wrapper } = mountForm(entered);

        const radios = wrapper.findAll('[data-testid="sheet-item"]')[0]!.findAll('input[type="radio"]');
        expect((radios[2]!.element as HTMLInputElement).checked).toBe(true);
        expect((wrapper.get('[data-testid="sheet-number"]').element as HTMLInputElement).value).toBe('৪');
        // Correctness is never shown on the form.
        expect(wrapper.text()).not.toContain('সঠিক');

        await wrapper.get('[data-testid="sheet-number"]').setValue('৫');
        await wrapper.setProps({ sheet: makePaperSheet({ items: [makePaperSheetItem(1)] }) });

        expect(wrapper.emitted('dirty')?.at(-1)).toEqual([false]);
        expect(wrapper.findAll('[data-testid="sheet-item"]')).toHaveLength(1);
        expect(
            wrapper.findAll('input[type="radio"]').some((radio) => (radio.element as HTMLInputElement).checked),
        ).toBe(false);
    });

    it('is read-only for a closed check, and keeps nothing in browser storage', async () => {
        const setItem = vi.spyOn(Storage.prototype, 'setItem');
        const { wrapper } = mountForm(makePaperSheet(), { readonly: true });

        expect(wrapper.find('[data-testid="sheet-save-next"]').exists()).toBe(false);
        expect(wrapper.findAll('fieldset').every((fieldset) => fieldset.attributes('disabled') !== undefined)).toBe(
            true,
        );

        const editable = mountForm().wrapper;
        await editable.findAll('input[type="radio"]')[0]!.setValue(true);
        await editable.get('[data-testid="sheet-number"]').setValue('২');
        expect(setItem).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('announces the page status politely and shows a save error', () => {
        const { wrapper } = mountForm(makePaperSheet(), {
            status: 'সামি-এর উত্তর সংরক্ষণ হয়েছে।',
            error: 'সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।',
        });

        expect(wrapper.get('[data-testid="sheet-status"]').text()).toBe('সামি-এর উত্তর সংরক্ষণ হয়েছে।');
        expect(wrapper.get('[role="alert"]').text()).toBe('সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।');
    });
});
