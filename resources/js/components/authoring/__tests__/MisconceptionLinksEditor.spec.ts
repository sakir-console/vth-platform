import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, h, reactive } from 'vue';

import { documentInput, draftFromVersion, type LessonDraft } from '@/components/authoring/draft';
import MisconceptionLinksEditor from '@/components/authoring/MisconceptionLinksEditor.vue';
import { makeAvailableMisconception, makeCheckQuestion, makeContentVersion } from '@/test-utils/content';
import {
    CONCEPT_MULTIPLY_ID,
    MISCONCEPTION_ONE_ID,
    MISCONCEPTION_THREE_ID,
    MISCONCEPTION_TWO_ID,
} from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

/** A draft whose catalogue (the current edition) no longer has the second misconception. */
function draftWithDroppedLinks(): LessonDraft {
    const choice = makeCheckQuestion('choice', 1);
    choice.options[1]!.learning_misconception_id = MISCONCEPTION_ONE_ID;
    choice.options[2]!.learning_misconception_id = MISCONCEPTION_TWO_ID;
    const number = makeCheckQuestion('number', 2, {
        wrong_numbers: [
            { value: 7, learning_misconception_id: MISCONCEPTION_TWO_ID },
            { value: 34, learning_misconception_id: MISCONCEPTION_THREE_ID },
        ],
    });

    return reactive(
        draftFromVersion(
            makeContentVersion({
                check_questions: [choice, number],
                available_misconceptions: [makeAvailableMisconception(1), makeAvailableMisconception(3)],
            }),
        ),
    ) as LessonDraft;
}

function mountLinks(draft: LessonDraft, index: number, locale: 'bn' | 'en' = 'bn', errors = {}) {
    const misconceptions = [makeAvailableMisconception(1), makeAvailableMisconception(3)];

    return mountWithApp(
        defineComponent({
            render: () =>
                h(MisconceptionLinksEditor, {
                    question: draft.check_questions[index]!,
                    path: `check_questions.${index}`,
                    misconceptions,
                    errors,
                }),
        }),
        { locale, attachTo: document.body },
    ).wrapper;
}

describe('MisconceptionLinksEditor', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('shows a link the current edition dropped as "will be dropped on save" and sends it as null', () => {
        const draft = draftWithDroppedLinks();
        const wrapper = mountLinks(draft, 0);
        const links = wrapper.findAll('[data-testid="misconception-option-link"]');

        expect(links).toHaveLength(2);
        expect((links[0]!.get('select').element as HTMLSelectElement).value).toBe(MISCONCEPTION_ONE_ID);
        expect(links[0]!.text()).not.toContain('সংরক্ষণ করলে বাদ যাবে');
        expect((links[1]!.get('select').element as HTMLSelectElement).value).toBe(MISCONCEPTION_TWO_ID);
        expect(links[1]!.text()).toContain('সংরক্ষণ করলে বাদ যাবে');
        expect(links[0]!.text()).toContain('এই ভুল উত্তরটি কোন ভুল ধারণা থেকে আসে?');

        const sent = documentInput(draft, 3).check_questions![0]!;
        expect(sent.options.map((option) => option.learning_misconception_id)).toEqual([
            null,
            MISCONCEPTION_ONE_ID,
            null,
        ]);
    });

    it('drops a wrong number whose misconception is gone, and keeps the others', () => {
        const draft = draftWithDroppedLinks();
        const wrapper = mountLinks(draft, 1);
        const rows = wrapper.findAll('[data-testid="wrong-number-row"]');

        expect(rows).toHaveLength(2);
        expect(rows[0]!.text()).toContain('সংরক্ষণ করলে বাদ যাবে');
        expect(rows[1]!.text()).not.toContain('সংরক্ষণ করলে বাদ যাবে');
        expect(wrapper.text()).toContain('ভুল উত্তর → ভুল ধারণা');
        expect(documentInput(draft, 3).check_questions![1]!.wrong_numbers).toEqual([
            { value: 34, learning_misconception_id: MISCONCEPTION_THREE_ID },
        ]);
    });

    it('lists the question’s own concept first, with “কোনোটি নয়” as the default', async () => {
        const draft = draftWithDroppedLinks();
        draft.check_questions[0]!.options[1]!.misconception = '';
        draft.check_questions[0]!.learning_concept_id = makeAvailableMisconception(3).learning_concept_id;
        const wrapper = mountLinks(draft, 0);
        const select = wrapper.findAll('[data-testid="misconception-select"]')[0]!;

        expect(select.findAll('option').map((option) => option.text())).toEqual([
            'কোনোটি নয়',
            'নামতা বাদ দিয়ে গোনা',
            'গুণকে যোগ ভাবা',
        ]);
        expect((select.element as HTMLSelectElement).value).toBe('');

        draft.check_questions[0]!.learning_concept_id = CONCEPT_MULTIPLY_ID;
        await flushPromises();
        expect(select.findAll('option').map((option) => option.text())).toEqual([
            'কোনোটি নয়',
            'গুণকে যোগ ভাবা',
            'নামতা বাদ দিয়ে গোনা',
        ]);
    });

    it('shows a server error at its link', () => {
        const draft = draftWithDroppedLinks();
        const wrapper = mountLinks(draft, 0, 'en', {
            'check_questions.0.options.1.learning_misconception_id': 'This mistake is not in the curriculum.',
        });
        const select = wrapper.findAll('[data-testid="misconception-select"]')[0]!;

        expect(select.attributes('aria-invalid')).toBe('true');
        expect(wrapper.text()).toContain('This mistake is not in the curriculum.');
    });

    it('shows nothing when the curriculum has no mistakes and the question has no links', () => {
        const draft = reactive(
            draftFromVersion(makeContentVersion({ check_questions: [makeCheckQuestion('choice', 1)] })),
        ) as LessonDraft;
        const wrapper = mountWithApp(
            defineComponent({
                render: () =>
                    h(MisconceptionLinksEditor, {
                        question: draft.check_questions[0]!,
                        path: 'check_questions.0',
                        misconceptions: [],
                    }),
            }),
            { attachTo: document.body },
        ).wrapper;

        expect(wrapper.find('[data-testid="misconception-links"]').exists()).toBe(false);
        expect(documentInput(draft, 3).check_questions![0]!.options.map((o) => o.learning_misconception_id)).toEqual([
            null,
            null,
            null,
        ]);
    });
});
