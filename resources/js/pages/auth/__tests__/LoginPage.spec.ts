import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import { mountWithApp } from '@/test-utils/mount';

import LoginPage from '../LoginPage.vue';

describe('LoginPage', () => {
    const fetchSpy = vi.fn();

    beforeEach(() => {
        vi.stubGlobal('fetch', fetchSpy);
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        fetchSpy.mockReset();
        window.localStorage.clear();
    });

    it('starts at the phone step without profiles or code entry', () => {
        const { wrapper } = mountWithApp(LoginPage);

        expect(wrapper.find('[data-step="phone"]').exists()).toBe(true);
        expect(wrapper.find('[data-step="otp"]').exists()).toBe(false);
        expect(wrapper.find('.profiles').exists()).toBe(false);
        expect(wrapper.get('.steps-dots li.is-active').attributes('aria-current')).toBe('step');
    });

    it('never simulates sending or verifying a code', async () => {
        const { wrapper } = mountWithApp(LoginPage);
        const input = wrapper.get('input').element as HTMLInputElement;

        input.value = '01712345678';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="status"]').text()).toContain('লগইন ব্যবস্থা পরবর্তী ধাপে যুক্ত হবে');
        expect(wrapper.find('[data-step="otp"]').exists()).toBe(false);
        expect(fetchSpy).not.toHaveBeenCalled();
        expect(document.cookie).toBe('');
    });

    it('hides the notice again when the number is edited', async () => {
        const { wrapper } = mountWithApp(LoginPage);
        const input = wrapper.get('input').element as HTMLInputElement;

        input.value = '1712345678';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await wrapper.get('form').trigger('submit');
        input.value = '171234567';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await nextTick();

        expect(wrapper.find('[role="status"]').exists()).toBe(false);
    });
});
