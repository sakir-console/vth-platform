import { flushPromises } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import CheckQuestion from '@/components/learning/CheckQuestion.vue';
import { makeCheckQuestion } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

function mountOrder() {
    return mountWithApp(CheckQuestion, {
        props: { question: makeCheckQuestion('order') },
        attachTo: document.body,
    }).wrapper;
}

type Wrapper = ReturnType<typeof mountOrder>;

const texts = (wrapper: Wrapper) => wrapper.findAll('.learn-order__text').map((card) => card.text());
const button = (wrapper: Wrapper, card: number, move: 'earlier' | 'later') =>
    wrapper.findAll('[data-testid="order-card"]')[card]!.get(`[data-move="${move}"]`);

describe('OrderGame', () => {
    it('shows the cards with "earlier" and "later" buttons, aria-disabled (never disabled) at the edges', () => {
        const wrapper = mountOrder();

        expect(wrapper.get('[data-testid="game-order"] > legend').text()).toBe('ছোট থেকে বড় সাজাও');
        expect(texts(wrapper)).toEqual(['১২', '৩', '৬']);
        expect(button(wrapper, 0, 'earlier').text()).toBe('আগে নাও');
        expect(button(wrapper, 0, 'later').text()).toBe('পরে নাও');
        expect(button(wrapper, 0, 'earlier').attributes('aria-disabled')).toBe('true');
        expect(button(wrapper, 0, 'earlier').attributes('disabled')).toBeUndefined();
        expect(button(wrapper, 2, 'later').attributes('aria-disabled')).toBe('true');
        expect(button(wrapper, 2, 'later').attributes('disabled')).toBeUndefined();
        expect(button(wrapper, 1, 'earlier').attributes('aria-disabled')).toBeUndefined();
        expect(wrapper.find('[draggable="true"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('moves a card with the keyboard, announces it and keeps focus on the moved card', async () => {
        const wrapper = mountOrder();

        // "Later" on the first card: it moves to the middle, and the same button keeps focus.
        (button(wrapper, 0, 'later').element as HTMLElement).focus();
        await button(wrapper, 0, 'later').trigger('click');
        await flushPromises();
        expect(texts(wrapper)).toEqual(['৩', '১২', '৬']);
        expect(wrapper.get('[aria-live="polite"]').text()).toBe('১২ এখন ২ নম্বরে');
        expect(document.activeElement).toBe(button(wrapper, 1, 'later').element);

        // "Later" again: it reaches the end, so focus moves to that card's "earlier" button.
        await button(wrapper, 1, 'later').trigger('click');
        await flushPromises();
        expect(texts(wrapper)).toEqual(['৩', '৬', '১২']);
        expect(document.activeElement).toBe(button(wrapper, 2, 'earlier').element);

        // A button at an edge does nothing.
        await button(wrapper, 2, 'later').trigger('click');
        await button(wrapper, 0, 'earlier').trigger('click');
        expect(texts(wrapper)).toEqual(['৩', '৬', '১২']);
        wrapper.unmount();
    });

    it("sends the keys in the child's order", async () => {
        const wrapper = mountOrder();

        await button(wrapper, 2, 'earlier').trigger('click');
        await wrapper.get('[data-testid="check-submit"]').trigger('click');

        expect(wrapper.emitted('submit')).toEqual([[{ arrangement: [1, 3, 2] }]]);
        wrapper.unmount();
    });
});
