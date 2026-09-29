import { describe, expect, it } from 'vitest';

import CheckQuestion from '@/components/learning/CheckQuestion.vue';
import { makeCheckQuestion } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

describe('FillBlankGame', () => {
    it('shows the sentence with a labelled slot that takes the chosen tile', async () => {
        const { wrapper } = mountWithApp(CheckQuestion, {
            props: { question: makeCheckQuestion('blank') },
            attachTo: document.body,
        });

        const legend = wrapper.get('[data-testid="game-blank"] > legend');
        const slot = wrapper.get('[data-testid="blank-slot"]');
        expect(legend.text()).toContain('৩ × ৪ =');
        expect(legend.text()).toContain('হয়');
        expect(slot.text()).toBe('ফাঁকা ঘর:');
        expect(wrapper.text()).toContain('ফাঁকা ঘরে ঠিক শব্দটি বসাও');
        expect(wrapper.get('[data-testid="check-submit"]').attributes('disabled')).toBeDefined();

        const tiles = wrapper.findAll('input[type="radio"]');
        expect(tiles).toHaveLength(2);
        await tiles[0]!.setValue(true);

        expect(wrapper.get('[data-testid="blank-slot"]').text()).toBe('ফাঁকা ঘর: ১২');
        expect(wrapper.get('[data-testid="blank-slot"]').classes()).toContain('is-filled');
        // The chosen tile is not marked right or wrong before the server answers.
        expect(wrapper.find('.is-correct, .is-right').exists()).toBe(false);

        await wrapper.get('[data-testid="check-submit"]').trigger('click');
        expect(wrapper.emitted('submit')).toEqual([[{ option_key: 1 }]]);
        wrapper.unmount();
    });
});
