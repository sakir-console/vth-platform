import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';

import type { AttemptQuestionView } from '@/api/assessments';
import AttemptPlayer from '@/components/learning/AttemptPlayer.vue';
import { assessmentItemId, makeAttemptQuestion, makeAttemptState } from '@/test-utils/assessments';
import { mountWithApp } from '@/test-utils/mount';

/** Words and marks that would tell a child whether an answer was right (D-227). */
const CORRECTNESS = ['সঠিক', 'ঠিক হয়েছে', 'এখনো হয়নি', '✓', '✔', 'correct'];

function mountPlayer(questions: AttemptQuestionView[], answered = 0, locale: 'bn' | 'en' = 'bn') {
    return mountWithApp(AttemptPlayer, {
        locale,
        attachTo: document.body,
        props: { questions, attempt: makeAttemptState({ answered, total: questions.length }) },
    });
}

function answeredAs(type: AttemptQuestionView['type'], given: AttemptQuestionView['given'], n: number) {
    return makeAttemptQuestion(type, { answered: true, given }, n);
}

describe('AttemptPlayer', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('asks "উত্তর দেবে?" before sending one answer with exactly the field its type needs', async () => {
        const { wrapper } = mountPlayer([makeAttemptQuestion('choice', {}, 1), makeAttemptQuestion('number', {}, 2)]);

        expect(wrapper.get('[data-testid="attempt-progress"]').text()).toBe('২টি প্রশ্নের মধ্যে ০টির উত্তর দিয়েছ');
        expect(wrapper.get('#attempt-counter').text()).toBe('প্রশ্ন ১ / ২');
        expect(wrapper.get('[data-testid="attempt-answer"]').attributes('disabled')).toBeDefined();

        await wrapper.findAll('input[type="radio"]')[1]!.setValue(true);
        await wrapper.get('[data-testid="attempt-question"]').trigger('submit');

        expect(wrapper.emitted('answer')).toBeUndefined();
        expect(wrapper.get('[data-testid="attempt-confirm"]').text()).toContain('উত্তর দেবে?');

        await wrapper.get('[data-testid="attempt-confirm-yes"]').trigger('click');

        expect(wrapper.emitted('answer')).toEqual([[assessmentItemId(1), { option_key: 2 }]]);
    });

    it('moves keyboard focus through the answer flow: answer, "yes", then the next question', async () => {
        const { wrapper } = mountPlayer([makeAttemptQuestion('choice', {}, 1), makeAttemptQuestion('number', {}, 2)]);

        await wrapper.findAll('input[type="radio"]')[0]!.setValue(true);
        await wrapper.get('[data-testid="attempt-question"]').trigger('submit');
        await flushPromises();

        // The answer button left the page; focus is on "হ্যাঁ", which names the prompt it answers.
        const yes = wrapper.get('[data-testid="attempt-confirm-yes"]');
        expect(document.activeElement).toBe(yes.element);
        expect(yes.attributes('aria-describedby')).toBe('attempt-confirm-prompt');
        expect(wrapper.get('#attempt-confirm-prompt').text()).toBe('উত্তর দেবে?');
        expect(wrapper.get('[data-testid="attempt-confirm"]').attributes('role')).toBe('group');

        // "না" goes back to the answer button.
        await wrapper.get('[data-testid="attempt-confirm-no"]').trigger('click');
        await flushPromises();
        expect(document.activeElement).toBe(wrapper.get('[data-testid="attempt-answer"]').element);

        await wrapper.get('[data-testid="attempt-question"]').trigger('submit');
        await wrapper.get('[data-testid="attempt-confirm-yes"]').trigger('click');
        await wrapper.setProps({
            questions: [
                answeredAs('choice', { option_key: 1, number: null, arrangement: null }, 1),
                makeAttemptQuestion('number', {}, 2),
            ],
            attempt: makeAttemptState({ answered: 1, total: 2 }),
        });
        await flushPromises();

        // Saved: focus goes on from "পরের প্রশ্ন" instead of dropping to the page.
        expect(document.activeElement).toBe(wrapper.get('[data-testid="attempt-next"]').element);
    });

    it('sends a number with Latin digits and never shows feedback after the answer is kept', async () => {
        const questions = [makeAttemptQuestion('number', {}, 1)];
        const { wrapper } = mountPlayer(questions);

        await wrapper.get('input[inputmode="numeric"]').setValue('১২');
        await wrapper.get('[data-testid="attempt-question"]').trigger('submit');
        await wrapper.get('[data-testid="attempt-confirm-yes"]').trigger('click');

        expect(wrapper.emitted('answer')).toEqual([[assessmentItemId(1), { number: '12' }]]);

        await wrapper.setProps({
            questions: [answeredAs('number', { option_key: null, number: 12, arrangement: null }, 1)],
            attempt: makeAttemptState({ answered: 1, total: 1 }),
        });
        await flushPromises();

        expect(wrapper.get('[data-testid="attempt-live"]').attributes('aria-live')).toBe('polite');
        expect(wrapper.get('[data-testid="attempt-live"]').text()).toBe('উত্তরটা রাখা হলো');
        // The last question has no "next": focus returns to the question heading, never to the page.
        expect(document.activeElement).toBe(wrapper.get('#attempt-counter').element);
        expect(wrapper.get('[data-testid="attempt-progress"]').text()).toBe('১টি প্রশ্নের মধ্যে ১টির উত্তর দিয়েছ');
        expect((wrapper.get('input[inputmode="numeric"]').element as HTMLInputElement).value).toBe('১২');
        expect(wrapper.get('input[inputmode="numeric"]').attributes('disabled')).toBeDefined();
        expect(wrapper.find('[data-testid="attempt-answer"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="answer-feedback"]').exists()).toBe(false);
        expect(wrapper.find('.answer-feedback').exists()).toBe(false);
        expect(wrapper.find('.celebration').exists()).toBe(false);
        for (const word of CORRECTNESS) {
            expect(wrapper.text()).not.toContain(word);
        }
    });

    it('shows a resumed attempt with the child’s own choice selected in every game type, disabled, and no correctness', async () => {
        const questions = [
            answeredAs('choice', { option_key: 3, number: null, arrangement: null }, 1),
            answeredAs('blank', { option_key: 2, number: null, arrangement: null }, 2),
            answeredAs('number', { option_key: null, number: 7, arrangement: null }, 3),
            answeredAs('order', { option_key: null, number: null, arrangement: [2, 3, 1] }, 4),
            answeredAs('match', { option_key: null, number: null, arrangement: [3, 1, 2] }, 5),
        ];
        const { wrapper } = mountPlayer(questions, 5);
        const review = () => wrapper.findAll('.attempt-review__item');

        // Choice: the chosen tile is checked and every tile is locked.
        let radios = wrapper.findAll<HTMLInputElement>('input[type="radio"]');
        expect(radios.map((radio) => radio.element.checked)).toEqual([false, false, true]);
        expect(radios.every((radio) => radio.element.disabled)).toBe(true);
        expect(wrapper.get('[data-testid="attempt-answered"]').text()).toBe('উত্তর দেওয়া হয়েছে');

        // Blank: the slot shows the chosen tile.
        await review()[1]!.trigger('click');
        radios = wrapper.findAll<HTMLInputElement>('input[type="radio"]');
        expect(radios.map((radio) => radio.element.checked)).toEqual([false, true]);
        expect(wrapper.get('[data-testid="blank-slot"]').text()).toContain('ক্ষ');

        // Number: in Bengali digits.
        await review()[2]!.trigger('click');
        expect((wrapper.get('input[inputmode="numeric"]').element as HTMLInputElement).value).toBe('৭');

        // Order: the child's own order.
        await review()[3]!.trigger('click');
        expect(wrapper.findAll('.learn-order__text').map((card) => card.text())).toEqual(['৩', '৬', '১২']);

        // Match: the chosen right text per left item.
        await review()[4]!.trigger('click');
        const checked = wrapper
            .findAll<HTMLInputElement>('input[type="radio"]')
            .filter((radio) => radio.element.checked)
            .map((radio) => radio.element.value);
        expect(checked).toEqual(['3', '1', '2']);

        for (const word of CORRECTNESS) {
            expect(wrapper.text()).not.toContain(word);
        }
        expect(wrapper.find('.answer-feedback').exists()).toBe(false);
    });

    it('says a removed question was taken out, offers no answer for it and counts only the others', async () => {
        const questions = [
            makeAttemptQuestion('choice', { unavailable: true, prompt: '', options: [] }, 1),
            makeAttemptQuestion('choice', {}, 2),
        ];
        const { wrapper } = mountPlayer(questions);

        // The player opens on the first question the child can still answer.
        expect(wrapper.get('#attempt-counter').text()).toBe('প্রশ্ন ২ / ২');
        await wrapper.findAll('.attempt-review__item')[0]!.trigger('click');

        expect(wrapper.get('[data-testid="attempt-removed"]').text()).toBe('এই প্রশ্নটি বাদ দেওয়া হয়েছে');
        expect(wrapper.find('[data-testid="attempt-question"]').exists()).toBe(false);
        expect(wrapper.findAll('.attempt-review__state').map((state) => state.text())).toEqual([
            'এই প্রশ্নটি বাদ দেওয়া হয়েছে',
            'এখনো উত্তর দাওনি',
        ]);

        await wrapper.get('[data-testid="attempt-hand-in"]').trigger('click');
        expect(document.body.textContent).toContain('১টি প্রশ্নের উত্তর এখনো দাওনি। জমা দিলে আর উত্তর দেওয়া যাবে না।');
    });

    it('hands in only after the confirmation, naming the unanswered count', async () => {
        const { wrapper } = mountPlayer(
            [
                answeredAs('choice', { option_key: 1, number: null, arrangement: null }, 1),
                makeAttemptQuestion('choice', {}, 2),
                makeAttemptQuestion('number', {}, 3),
            ],
            1,
        );

        await wrapper.get('[data-testid="attempt-hand-in"]').trigger('click');

        expect(wrapper.emitted('handIn')).toBeUndefined();
        const dialog = document.body.querySelector('[role="dialog"]') as HTMLElement;
        expect(dialog.textContent).toContain('জমা দেবে?');
        expect(dialog.textContent).toContain('২টি প্রশ্নের উত্তর এখনো দাওনি।');

        const confirm = [...dialog.querySelectorAll('button')].find(
            (button) => button.textContent?.trim() === 'জমা দিই',
        );
        confirm!.click();
        await flushPromises();

        expect(wrapper.emitted('handIn')).toHaveLength(1);
    });

    it('keeps a draft per question while the child moves between them', async () => {
        const { wrapper } = mountPlayer([makeAttemptQuestion('choice', {}, 1), makeAttemptQuestion('choice', {}, 2)]);

        await wrapper.findAll('input[type="radio"]')[0]!.setValue(true);
        await wrapper.get('[data-testid="attempt-next"]').trigger('click');
        expect(wrapper.findAll<HTMLInputElement>('input[type="radio"]').some((radio) => radio.element.checked)).toBe(
            false,
        );

        await wrapper.get('[data-testid="attempt-previous"]').trigger('click');
        expect(wrapper.findAll<HTMLInputElement>('input[type="radio"]')[0]!.element.checked).toBe(true);
    });

    it('reads in English with the same meaning', () => {
        const { wrapper } = mountPlayer([makeAttemptQuestion('choice', {}, 1)], 0, 'en');

        expect(wrapper.get('[data-testid="attempt-progress"]').text()).toBe('0 of 1 questions answered');
        expect(wrapper.get('[data-testid="attempt-answer"]').text()).toBe('Answer');
    });
});
