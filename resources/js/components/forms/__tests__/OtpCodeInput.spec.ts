import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import { mountWithApp } from '@/test-utils/mount';

import OtpCodeInput from '../OtpCodeInput.vue';

function setup(locale: 'bn' | 'en' = 'bn') {
    const { wrapper } = mountWithApp(OtpCodeInput, {
        locale,
        attachTo: document.body,
        props: {
            groupLabel: 'code',
            digitLabel: (position: number) => `digit ${position}`,
            modelValue: '',
            'onUpdate:modelValue': (value: string) => wrapper.setProps({ modelValue: value }),
        },
    });

    const inputs = () => wrapper.findAll('input').map((input) => input.element);

    return { wrapper, inputs };
}

function type(element: HTMLInputElement, value: string): void {
    element.value = value;
    element.dispatchEvent(new Event('input', { bubbles: true }));
}

function key(element: HTMLInputElement, name: string): KeyboardEvent {
    const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true });

    element.dispatchEvent(event);

    return event;
}

describe('OtpCodeInput', () => {
    afterEach(() => {
        vi.useRealTimers();
        document.body.innerHTML = '';
    });

    it('renders six labelled boxes in a group', () => {
        const { wrapper, inputs } = setup();

        expect(wrapper.get('[role="group"]').attributes('aria-label')).toBe('code');
        expect(inputs()).toHaveLength(6);
        expect(inputs()[0]?.getAttribute('aria-label')).toBe('digit 1');
        expect(inputs()[0]?.getAttribute('autocomplete')).toBe('one-time-code');
    });

    it('accepts Bengali digits, shows them in Bangla and moves to the next box', async () => {
        const { wrapper, inputs } = setup();

        type(inputs()[0]!, '৫');
        await nextTick();

        expect(inputs()[0]?.value).toBe('৫');
        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['5']);
        expect(document.activeElement).toBe(inputs()[1]);
    });

    it('shows Latin digits in English', async () => {
        const { inputs } = setup('en');

        type(inputs()[0]!, '৭');
        await nextTick();

        expect(inputs()[0]?.value).toBe('7');
    });

    it('ignores anything that is not a digit', async () => {
        const { wrapper, inputs } = setup();

        type(inputs()[0]!, 'a');
        await nextTick();

        expect(inputs()[0]?.value).toBe('');
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    });

    it('moves back and clears the previous box on Backspace in an empty box', async () => {
        const { wrapper, inputs } = setup();

        type(inputs()[0]!, '1');
        await nextTick();
        const event = key(inputs()[1]!, 'Backspace');
        await nextTick();

        expect(event.defaultPrevented).toBe(true);
        expect(document.activeElement).toBe(inputs()[0]);
        expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual(['']);
    });

    it('moves between boxes with the arrow keys', () => {
        const { inputs } = setup();

        inputs()[2]!.focus();
        key(inputs()[2]!, 'ArrowLeft');
        expect(document.activeElement).toBe(inputs()[1]);

        key(inputs()[1]!, 'ArrowRight');
        expect(document.activeElement).toBe(inputs()[2]);
    });

    it('spreads a pasted code across the boxes and completes immediately', async () => {
        const { wrapper, inputs } = setup();

        const paste = new Event('paste', { bubbles: true, cancelable: true });
        Object.defineProperty(paste, 'clipboardData', { value: { getData: () => 'কোড: ১২৩ ৪৫৬' } });
        inputs()[0]!.dispatchEvent(paste);
        await flushPromises();

        expect(paste.defaultPrevented).toBe(true);
        expect(inputs().map((input) => input.value)).toEqual(['১', '২', '৩', '৪', '৫', '৬']);
        expect(wrapper.emitted('complete')).toEqual([['123456']]);
    });

    it('completes shortly after the last box is typed, and cancels that on unmount', async () => {
        vi.useFakeTimers();
        const { wrapper, inputs } = setup();

        for (const [index, digit] of ['1', '2', '3', '4', '5'].entries()) {
            type(inputs()[index]!, digit);
            await nextTick();
        }

        type(inputs()[5]!, '6');
        await nextTick();
        expect(wrapper.emitted('complete')).toBeUndefined();

        vi.advanceTimersByTime(120);
        expect(wrapper.emitted('complete')).toEqual([['123456']]);

        type(inputs()[5]!, '7');
        wrapper.unmount();
        vi.advanceTimersByTime(500);
        expect(vi.getTimerCount()).toBe(0);
    });
});
