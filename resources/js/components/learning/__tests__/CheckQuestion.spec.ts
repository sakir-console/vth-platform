import { describe, expect, it } from 'vitest';

import CheckQuestion from '@/components/learning/CheckQuestion.vue';
import { makeCheckQuestion } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

describe('CheckQuestion', () => {
    it.each(['choice', 'number', 'match', 'order', 'blank'] as const)('plays a %s question as its game', (type) => {
        const { wrapper } = mountWithApp(CheckQuestion, { props: { question: makeCheckQuestion(type) } });

        expect(wrapper.get('[data-testid="check-question"]').attributes('data-type')).toBe(type);
        expect(wrapper.find(`[data-testid="game-${type}"]`).element.tagName).toBe('FIELDSET');
        expect(wrapper.find(`[data-testid="game-${type}"] legend`).exists()).toBe(true);
        expect(wrapper.get('[data-testid="check-submit"]').text()).toBe('উত্তর দাও');
    });

    it('answers a choice with the keyboard only and sends its shown key', async () => {
        const { wrapper } = mountWithApp(CheckQuestion, {
            props: { question: makeCheckQuestion('choice') },
            attachTo: document.body,
        });
        const radios = wrapper.findAll('input[type="radio"]');

        expect(wrapper.get('[data-testid="check-submit"]').attributes('disabled')).toBeDefined();
        (radios[0]!.element as HTMLElement).focus();
        await radios[1]!.setValue(true);
        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('submit')).toEqual([[{ option_key: 2 }]]);
        wrapper.unmount();
    });

    it('accepts Bengali digits in a labelled number field and sends Latin digits', async () => {
        const { wrapper } = mountWithApp(CheckQuestion, { props: { question: makeCheckQuestion('number') } });
        const input = wrapper.get('input[inputmode="numeric"]');

        expect(wrapper.get(`label[for="${input.attributes('id')}"]`).text()).toBe('তোমার উত্তর');
        expect(input.attributes('aria-describedby')).toBeTruthy();
        expect(wrapper.text()).toContain('বাংলা বা ইংরেজি অঙ্কে লিখতে পারো');

        await input.setValue('১২');
        expect((input.element as HTMLInputElement).value).toBe('১২');
        await input.setValue('12');
        // Shown in the interface's digits.
        expect((input.element as HTMLInputElement).value).toBe('১২');

        await wrapper.get('form').trigger('submit');
        expect(wrapper.emitted('submit')).toEqual([[{ number: '12' }]]);
    });

    it('shows English digits in English and keeps a minus sign', async () => {
        const { wrapper } = mountWithApp(CheckQuestion, {
            locale: 'en',
            props: { question: makeCheckQuestion('number') },
        });
        const input = wrapper.get('input[inputmode="numeric"]');

        await input.setValue('-৭x');
        expect((input.element as HTMLInputElement).value).toBe('-7');
        expect(wrapper.get(`label[for="${input.attributes('id')}"]`).text()).toBe('Your answer');

        await wrapper.get('form').trigger('submit');
        expect(wrapper.emitted('submit')).toEqual([[{ number: '-7' }]]);
    });

    it('locks an answered question and offers no submit', () => {
        const { wrapper } = mountWithApp(CheckQuestion, {
            props: {
                question: makeCheckQuestion('choice', {
                    answer: { option_key: 2, number: null, arrangement: null, correct: true, feedback: null },
                }),
            },
        });

        expect(wrapper.find('[data-testid="check-submit"]').exists()).toBe(false);
        expect(
            wrapper.findAll('input[type="radio"]').every((radio) => radio.attributes('disabled') !== undefined),
        ).toBe(true);
    });
});
