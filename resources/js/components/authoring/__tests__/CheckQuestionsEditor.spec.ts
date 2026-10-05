import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, h, reactive } from 'vue';

import CheckQuestionsEditor from '@/components/authoring/CheckQuestionsEditor.vue';
import {
    type CheckDraft,
    checkInput,
    documentInput,
    draftFromVersion,
    emptyCheck,
    type LessonDraft,
    numberErrors,
} from '@/components/authoring/draft';
import LessonDocumentEditor from '@/components/authoring/LessonDocumentEditor.vue';
import {
    CONTENT_VERSION_ID,
    makeAvailableMisconception,
    makeCheckQuestion,
    makeContentVersion,
} from '@/test-utils/content';
import { CONCEPT_MULTIPLY_ID, MISCONCEPTION_ONE_ID, MISCONCEPTION_THREE_ID } from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

const CONCEPTS = [{ id: CONCEPT_MULTIPLY_ID, label: 'গুণ' }];

function mountEditor(questions: CheckDraft[], errors: Record<string, string> = {}) {
    const list = reactive(questions) as CheckDraft[];
    const mounted = mountWithApp(
        defineComponent({
            render: () => h(CheckQuestionsEditor, { questions: list, concepts: CONCEPTS, errors }),
        }),
        { locale: 'en', attachTo: document.body },
    );

    return { ...mounted, list };
}

const rows = (wrapper: VueWrapper) => wrapper.findAll('[data-testid="check-question-row"]');
const add = () => document.querySelector<HTMLButtonElement>('[data-testid="add-check-question"]')!;

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

describe('CheckQuestionsEditor', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('adds up to eight questions, announcing each, and tags them with the only concept', async () => {
        const { wrapper, list } = mountEditor([]);

        expect(wrapper.text()).toContain('This lesson has no check questions yet.');
        for (let count = 1; count <= 8; count++) {
            await wrapper.get('[data-testid="add-check-question"]').trigger('click');
        }
        await settle();

        expect(rows(wrapper)).toHaveLength(8);
        expect(add().disabled).toBe(true);
        expect(wrapper.text()).toContain('A lesson can have at most 8 check questions.');
        expect(wrapper.get('[data-testid="check-announcement"]').text()).toBe(
            'Check question added as question 8 of 8.',
        );
        expect(list.every((question) => question.type === 'choice')).toBe(true);
        expect(list.every((question) => question.learning_concept_id === CONCEPT_MULTIPLY_ID)).toBe(true);
        expect(rows(wrapper)[7]!.attributes('data-position')).toBe('8');
    });

    it('moves and removes questions with announcements', async () => {
        const first = emptyCheck('choice');
        const second = emptyCheck('number');
        const { wrapper, list } = mountEditor([first, second]);

        await rows(wrapper)[1]!.get('[data-check-move="-1"]').trigger('click');
        await settle();
        expect(list.map((question) => question.type)).toEqual(['number', 'choice']);
        expect(wrapper.get('[data-testid="check-announcement"]').text()).toBe(
            'Check question moved to position 1 of 2.',
        );
        expect(rows(wrapper)[0]!.get('[data-check-move="-1"]').attributes('disabled')).toBeDefined();

        await rows(wrapper)[0]!.get('[data-action="remove-check"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();
        expect(list.map((question) => question.type)).toEqual(['choice']);
        expect(wrapper.get('[data-testid="check-announcement"]').text()).toBe('Check question 1 has been removed.');
    });

    it('offers the five games, with a hint only for number, match and order questions', async () => {
        const { wrapper, list } = mountEditor([emptyCheck('choice')]);
        const select = () => wrapper.get('[data-testid="check-type-select"]');
        const row = () => rows(wrapper)[0]!;

        expect(
            select()
                .findAll('option')
                .map((option) => option.text()),
        ).toEqual(['Tap the right answer', 'Write a number', 'Match the pairs', 'Put in order', 'Fill in the blank']);

        const expectations = {
            choice: { hint: false, options: 3, items: 0, number: false },
            number: { hint: true, options: 0, items: 0, number: true },
            match: { hint: true, options: 0, items: 3, number: false },
            order: { hint: true, options: 0, items: 3, number: false },
            blank: { hint: false, options: 3, items: 0, number: false },
        } as const;

        for (const [type, expected] of Object.entries(expectations)) {
            await select().setValue(type);
            await settle();
            expect(row().attributes('data-type')).toBe(type);
            expect(row().find('[name="check_questions.0.translations.bn.hint"]').exists()).toBe(expected.hint);
            expect(row().findAll('[data-testid="check-option-row"]')).toHaveLength(expected.options);
            expect(row().findAll('[data-testid="check-item-row"]')).toHaveLength(expected.items);
            expect(row().find('[name="check_questions.0.number_answer"]').exists()).toBe(expected.number);
        }

        // Only the type's own lists are sent.
        list[0]!.type = 'match';
        expect(checkInput(list[0]!).options).toEqual([]);
        expect(checkInput(list[0]!).items).toHaveLength(3);
    });

    it('allows exactly one correct answer per question, 2 to 4 answers, with a reason for each', async () => {
        const { wrapper, list } = mountEditor([emptyCheck('choice'), emptyCheck('blank')]);
        const first = () => rows(wrapper)[0]!;
        const radios = () => first().findAll('[data-testid="check-correct-radio"]');

        await radios()[1]!.setValue(true);
        expect(list[0]!.options.map((option) => option.is_correct)).toEqual([false, true, false]);
        await radios()[2]!.setValue(true);
        expect(list[0]!.options.map((option) => option.is_correct)).toEqual([false, false, true]);
        // The other question's radios are a separate group.
        expect(radios()[0]!.attributes('name')).not.toBe(
            rows(wrapper)[1]!.findAll('[data-testid="check-correct-radio"]')[0]!.attributes('name'),
        );
        expect(list[1]!.options.every((option) => !option.is_correct)).toBe(true);

        await first().get('[data-action="add-option"]').trigger('click');
        expect(first().findAll('[data-testid="check-option-row"]')).toHaveLength(4);
        expect(first().get('[data-action="add-option"]').attributes('disabled')).toBeDefined();
        await first().findAll('[data-testid="check-option-row"]')[3]!.get('button').trigger('click');
        await first().findAll('[data-testid="check-option-row"]')[2]!.get('button').trigger('click');
        await settle();
        expect(first().findAll('[data-testid="check-option-row"]')).toHaveLength(2);
        // Two answers is the minimum: they cannot be removed.
        expect(first().findAll('[data-testid="check-option-row"]')[0]!.find('button').exists()).toBe(false);
        expect(first().text()).toContain('Reason shown when this is chosen');
        expect(rows(wrapper)[1]!.text()).toContain('Word tiles');
    });

    it('edits 3–4 pairs with an optional review note, and 3–5 items moved up and down', async () => {
        const { wrapper, list } = mountEditor([emptyCheck('match'), emptyCheck('order')]);
        const match = () => rows(wrapper)[0]!;
        const order = () => rows(wrapper)[1]!;

        expect(
            match()
                .findAll('[data-testid="check-item-row"]')
                .map((row) => row.attributes('data-position')),
        ).toEqual(['1', '2', '3']);
        expect(match().find('[name="check_questions.0.items.0.translations.bn.match_text"]').exists()).toBe(true);
        expect(match().get('[name="check_questions.0.items.0.translations.bn.feedback"]').element.tagName).toBe(
            'TEXTAREA',
        );
        expect(match().text()).toContain('Note for the review (Optional)');
        await match().get('[data-action="add-item"]').trigger('click');
        expect(match().findAll('[data-testid="check-item-row"]')).toHaveLength(4);
        expect(match().get('[data-action="add-item"]').attributes('disabled')).toBeDefined();

        // Order items have no right text or note; they are written in the correct order and can be moved.
        expect(order().find('[name="check_questions.1.items.0.translations.bn.match_text"]').exists()).toBe(false);
        await order().get('[name="check_questions.1.items.0.translations.bn.text"]').setValue('প্রথম');
        await order().get('[name="check_questions.1.items.1.translations.bn.text"]').setValue('দ্বিতীয়');
        await order().findAll('[data-testid="check-item-row"]')[1]!.get('[data-move="-1"]').trigger('click');
        await settle();
        expect(list[1]!.items.map((entry) => entry.bn.text)).toEqual(['দ্বিতীয়', 'প্রথম', '']);
        expect(order().text()).toContain('Item moved to position 1 of 3.');
        await order().get('[data-action="add-item"]').trigger('click');
        await order().get('[data-action="add-item"]').trigger('click');
        expect(order().findAll('[data-testid="check-item-row"]')).toHaveLength(5);
        expect(order().get('[data-action="add-item"]').attributes('disabled')).toBeDefined();

        const sent = checkInput(list[1]!);
        expect(sent.items.map((entry) => entry.translations.bn)).toEqual([
            { text: 'দ্বিতীয়', match_text: null, feedback: null },
            { text: 'প্রথম', match_text: null, feedback: null },
            { text: null, match_text: null, feedback: null },
            { text: null, match_text: null, feedback: null },
            { text: null, match_text: null, feedback: null },
        ]);
    });

    it('shows a blank question as the child sees it, live', async () => {
        const { wrapper } = mountEditor([emptyCheck('blank')]);
        const prompt = wrapper.get('[name="check_questions.0.translations.bn.prompt"]');

        expect(wrapper.text()).toContain('Write the sentence with three underscores (___) exactly once');
        expect(wrapper.get('[data-testid="blank-preview"]').text()).toContain('Write ___ once where the gap goes.');
        await prompt.setValue('আমার আছে ___টি আম।');
        expect(wrapper.get('[data-testid="blank-preview"]').text()).toBe(
            'How the learner sees it: আমার আছে [gap]টি আম।',
        );
        await prompt.setValue('___ এবং ___');
        expect(wrapper.get('[data-testid="blank-preview"]').text()).toContain('Write ___ once where the gap goes.');
    });

    it('takes a number answer in Bangla or English digits and refuses anything else before sending', async () => {
        const { wrapper, list } = mountEditor([emptyCheck('number')]);

        await wrapper.get('[name="check_questions.0.number_answer"]').setValue('১২');
        expect(checkInput(list[0]!).number_answer).toBe(12);
        await wrapper.get('[name="check_questions.0.number_answer"]').setValue('-40');
        expect(checkInput(list[0]!).number_answer).toBe(-40);
        await wrapper.get('[name="check_questions.0.number_answer"]').setValue('১২ক');

        const draft = draftFromVersion(makeContentVersion());
        draft.check_questions = list;
        expect(numberErrors(draft, 'number', { answer: 'answer' })).toEqual({
            'check_questions.0.number_answer': 'answer',
        });
    });

    it('locks the type of a saved question', async () => {
        const saved = draftFromVersion(
            makeContentVersion({ check_questions: [makeCheckQuestion('match')] }),
        ).check_questions;
        const { wrapper } = mountEditor(saved);

        const select = wrapper.get('[data-testid="check-type-select"]');
        expect(select.attributes('disabled')).toBeDefined();
        expect(wrapper.text()).toContain('The kind of a saved question cannot be changed.');
        expect(rows(wrapper)[0]!.findAll('[data-testid="check-item-row"]')).toHaveLength(3);
    });

    it('keeps a server error on its item when items move, and names it in the summary', async () => {
        const version = makeContentVersion({
            check_questions: [makeCheckQuestion('choice', 1), makeCheckQuestion('order', 2)],
        });
        const draft = reactive(draftFromVersion(version)) as LessonDraft;
        const errors = { 'check_questions.1.items.2.translations.bn.text': 'Write the item text.' };
        const { wrapper } = mountWithApp(
            defineComponent({
                render: () =>
                    h(LessonDocumentEditor, { draft, kind: 'lesson', anchor: 'topic', outline: null, errors }),
            }),
            { locale: 'en', attachTo: document.body },
        );
        await settle();

        const field = (path: string) => wrapper.find(`[name="${path}"]`);
        expect(field('check_questions.1.items.2.translations.bn.text').attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('[data-testid="error-summary"]').text()).toContain(
            'Check questions · Question 2 · Pair or item 3 · Bangla · Text: Write the item text.',
        );

        await wrapper
            .findAll('[data-testid="check-question-row"]')[1]!
            .findAll('[data-testid="check-item-row"]')[2]!
            .get('[data-move="-1"]')
            .trigger('click');
        await settle();

        expect(field('check_questions.1.items.1.translations.bn.text').attributes('aria-invalid')).toBe('true');
        expect(field('check_questions.1.items.2.translations.bn.text').attributes('aria-invalid')).toBeUndefined();

        // The Studio always sends both lists (§5.1).
        const input = documentInput(draft, 3);
        expect(input.check_questions).toHaveLength(2);
        expect(Object.keys(input.slides ?? {})).toEqual([
            'primary',
            'simpler_words',
            'drawing',
            'real_life',
            'small_steps',
        ]);
        expect(input.check_questions![0]).toMatchObject({
            id: version.check_questions[0]!.id,
            type: 'choice',
            learning_concept_id: CONCEPT_MULTIPLY_ID,
            number_answer: null,
            translations: { bn: { prompt: 'পরীক্ষার প্রশ্ন 1', hint: null }, en: null },
        });
        expect(input.check_questions![0]!.options.map((option) => option.is_correct)).toEqual([true, false, false]);
        expect(CONTENT_VERSION_ID).toBeTruthy();
    });
});

describe('CheckQuestionsEditor — wrong-answer links (Phase 5)', () => {
    const MISCONCEPTIONS = [
        makeAvailableMisconception(1),
        makeAvailableMisconception(2),
        makeAvailableMisconception(3),
    ];
    const AVAILABLE = { available_misconception_ids: MISCONCEPTIONS.map((entry) => entry.learning_misconception_id) };

    function mountLinked(questions: CheckDraft[], max?: number) {
        const list = reactive(questions) as CheckDraft[];
        const mounted = mountWithApp(
            defineComponent({
                render: () =>
                    h(CheckQuestionsEditor, {
                        questions: list,
                        concepts: CONCEPTS,
                        misconceptions: MISCONCEPTIONS,
                        ...(max === undefined ? {} : { max }),
                    }),
            }),
            { locale: 'en', attachTo: document.body },
        );

        return { ...mounted, list };
    }

    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('offers a select only beside the wrong options of choice and blank questions', async () => {
        const choice = emptyCheck('choice', CONCEPT_MULTIPLY_ID);
        const blank = emptyCheck('blank', CONCEPT_MULTIPLY_ID);
        choice.options[0]!.is_correct = true;
        blank.options[1]!.is_correct = true;
        const { wrapper, list } = mountLinked([choice, blank, emptyCheck('match'), emptyCheck('order')]);
        const links = (index: number) => rows(wrapper)[index]!.findAll('[data-testid="misconception-option-link"]');

        expect(links(0).map((row) => row.attributes('data-position'))).toEqual(['2', '3']);
        expect(links(1).map((row) => row.attributes('data-position'))).toEqual(['1', '3']);
        expect(rows(wrapper)[0]!.text()).toContain('Answer 2: which mistake does this wrong answer come from?');
        expect(rows(wrapper)[0]!.text()).toContain('A mistake can be chosen beside wrong answers only');
        // Match and order questions have no links, and no question has number rows.
        for (const index of [2, 3]) {
            expect(rows(wrapper)[index]!.find('[data-testid="misconception-links"]').exists()).toBe(false);
        }
        expect(wrapper.find('[data-testid="wrong-number-row"]').exists()).toBe(false);

        // The mistakes of the question's own concept come first; "None" is the default.
        const select = links(0)[0]!.get('select');
        expect(select.findAll('option').map((option) => option.text())).toEqual([
            'None',
            'গুণকে যোগ ভাবা',
            'সারি আর কলাম গুলিয়ে ফেলা',
            'নামতা বাদ দিয়ে গোনা',
        ]);
        await select.setValue(MISCONCEPTION_ONE_ID);
        expect(checkInput(list[0]!, AVAILABLE).options.map((option) => option.learning_misconception_id)).toEqual([
            null,
            MISCONCEPTION_ONE_ID,
            null,
        ]);

        // Making the linked option the correct one clears its link: the correct answer never names a mistake.
        await rows(wrapper)[0]!.findAll('[data-testid="check-correct-radio"]')[1]!.setValue(true);
        await settle();
        expect(list[0]!.options[1]!.misconception).toBe('');
        expect(links(0).map((row) => row.attributes('data-position'))).toEqual(['1', '3']);
        expect(
            checkInput(list[0]!, AVAILABLE).options.every((option) => option.learning_misconception_id === null),
        ).toBe(true);
    });

    it('adds up to three wrong numbers to a number question only, and sends them', async () => {
        const number = emptyCheck('number', CONCEPT_MULTIPLY_ID);
        const { wrapper, list } = mountLinked([number, emptyCheck('choice', CONCEPT_MULTIPLY_ID)]);
        const addRow = () => rows(wrapper)[0]!.get('[data-action="add-wrong-number"]');

        expect(rows(wrapper)[1]!.find('[data-action="add-wrong-number"]').exists()).toBe(false);
        expect(rows(wrapper)[0]!.text()).toContain('Wrong answer → mistake');
        await addRow().trigger('click');
        await addRow().trigger('click');
        await addRow().trigger('click');
        await settle();
        expect(rows(wrapper)[0]!.findAll('[data-testid="wrong-number-row"]')).toHaveLength(3);
        expect(addRow().attributes('disabled')).toBeDefined();

        const values = rows(wrapper)[0]!.findAll('[data-testid="wrong-number-row"] input');
        await values[0]!.setValue('৪');
        await rows(wrapper)[0]!.findAll('[data-testid="wrong-number-select"]')[1]!.setValue(MISCONCEPTION_THREE_ID);
        await values[1]!.setValue('-3');
        // The third row stays empty and is not sent.
        await rows(wrapper)[0]!.findAll('[data-testid="wrong-number-select"]')[2]!.setValue('');

        expect(checkInput(list[0]!, AVAILABLE).wrong_numbers).toEqual([
            { value: 4, learning_misconception_id: MISCONCEPTION_ONE_ID },
            { value: -3, learning_misconception_id: MISCONCEPTION_THREE_ID },
        ]);
        // A choice question never sends wrong numbers.
        expect(checkInput(list[1]!, AVAILABLE)).not.toHaveProperty('wrong_numbers');

        await rows(wrapper)[0]!.findAll('[data-testid="wrong-number-row"]')[0]!.get('button').trigger('click');
        await settle();
        expect(list[0]!.wrong_numbers).toHaveLength(2);
        expect(wrapper.text()).toContain('Wrong answer 1 removed.');
    });

    it('refuses a wrong number that is not a whole number before sending', () => {
        const draft = draftFromVersion(
            makeContentVersion({
                available_misconceptions: MISCONCEPTIONS,
                check_questions: [makeCheckQuestion('number')],
            }),
        );
        draft.check_questions[0]!.wrong_numbers.push({ uid: 'w1', value: '৪ক', misconception: MISCONCEPTION_ONE_ID });

        expect(numberErrors(draft, 'number', { answer: 'answer' })).toEqual({
            'check_questions.0.wrong_numbers.0.value': 'answer',
        });
    });

    it('lets a question set hold up to twenty questions', async () => {
        const { wrapper } = mountLinked(
            Array.from({ length: 19 }, () => emptyCheck('choice', CONCEPT_MULTIPLY_ID)),
            20,
        );

        expect(add().disabled).toBe(false);
        await wrapper.get('[data-testid="add-check-question"]').trigger('click');
        await settle();
        expect(rows(wrapper)).toHaveLength(20);
        expect(add().disabled).toBe(true);
    });
});
