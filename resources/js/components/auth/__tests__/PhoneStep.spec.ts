import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';

import { mountWithApp } from '@/test-utils/mount';

import PhoneStep from '../PhoneStep.vue';

function type(element: HTMLInputElement, value: string): void {
    element.value = value;
    element.dispatchEvent(new Event('input', { bubbles: true }));
}

describe('PhoneStep', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('normalises input and shows Bengali digits', async () => {
        const { wrapper } = mountWithApp(PhoneStep, { attachTo: document.body });
        const input = wrapper.get('input').element as HTMLInputElement;

        type(input, '+8801712345678');
        await nextTick();

        expect(input.value).toBe('১৭১২৩৪৫৬৭৮');
    });

    it('shows Latin digits in English', async () => {
        const { wrapper } = mountWithApp(PhoneStep, { locale: 'en' });
        const input = wrapper.get('input').element as HTMLInputElement;

        type(input, '০১৭১২৩৪৫৬৭৮');
        await nextTick();

        expect(input.value).toBe('1712345678');
    });

    it('explains an empty or invalid number and does not submit it', async () => {
        const { wrapper } = mountWithApp(PhoneStep, { attachTo: document.body });

        await wrapper.get('form').trigger('submit');
        expect(wrapper.get('[role="alert"]').text()).toBe('মোবাইল নম্বরটি লিখুন।');
        expect(wrapper.get('.field').classes()).toContain('is-invalid');
        expect(wrapper.get('input').attributes('aria-invalid')).toBe('true');

        type(wrapper.get('input').element as HTMLInputElement, '2712345678');
        await wrapper.get('form').trigger('submit');
        expect(wrapper.get('[role="alert"]').text()).toBe('বাংলাদেশি মোবাইল নম্বর ১ দিয়ে শুরু হয়।');

        expect(wrapper.emitted('submit')).toBeUndefined();
    });

    it('emits a valid national number and clears the error when edited', async () => {
        const { wrapper } = mountWithApp(PhoneStep);

        await wrapper.get('form').trigger('submit');
        type(wrapper.get('input').element as HTMLInputElement, '01712345678');
        await nextTick();
        expect(wrapper.get('[role="alert"]').text()).toBe('');

        await wrapper.get('form').trigger('submit');
        expect(wrapper.emitted('submit')).toEqual([['1712345678']]);
    });
});
