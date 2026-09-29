import { describe, expect, it } from 'vitest';

import ChoiceGame from '@/components/learning/games/ChoiceGame.vue';
import { makeCheckQuestion } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

describe('ChoiceGame', () => {
    it('is a fieldset whose legend is the prompt, with native radios as tiles', () => {
        const question = makeCheckQuestion('choice');
        const { wrapper } = mountWithApp(ChoiceGame, { props: { question, modelValue: null } });

        const fieldset = wrapper.get('fieldset[data-testid="game-choice"]');
        expect(fieldset.get('legend').text()).toBe('৩ × ৪ = কত?');
        expect(fieldset.get('legend').attributes('lang')).toBe('bn');
        expect(wrapper.text()).toContain('ঠিক উত্তরে চাপ দাও');

        const radios = wrapper.findAll('input[type="radio"]');
        expect(radios).toHaveLength(3);
        // One group: every radio shares a name, so the arrow keys move within it.
        expect(new Set(radios.map((radio) => radio.attributes('name'))).size).toBe(1);
        expect(wrapper.findAll('.learn-tile__text').map((tile) => tile.text())).toEqual(['৭', '১২', '৩৪']);
        // No drag handles, and nothing marks a right answer.
        expect(wrapper.find('[draggable="true"]').exists()).toBe(false);
        expect(wrapper.find('.is-correct, .is-right').exists()).toBe(false);
    });

    it('emits the shown key of the chosen option, with the keyboard as with a tap', async () => {
        const question = makeCheckQuestion('choice');
        const { wrapper } = mountWithApp(ChoiceGame, {
            props: { question, modelValue: null },
            attachTo: document.body,
        });

        const radios = wrapper.findAll('input[type="radio"]');
        (radios[0]!.element as HTMLInputElement).focus();
        await radios[2]!.setValue(true);

        expect(wrapper.emitted('update:modelValue')).toEqual([[3]]);
        wrapper.unmount();
    });
});
