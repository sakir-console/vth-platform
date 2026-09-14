import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import { mountWithApp } from '@/test-utils/mount';

import ResendCountdown from '../ResendCountdown.vue';

describe('ResendCountdown', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('counts down in Bengali digits, then enables resending', async () => {
        const { wrapper } = mountWithApp(ResendCountdown);

        expect(wrapper.get('.auth-step__timer').text()).toBe('০১:০০');
        expect(wrapper.get('button').attributes('disabled')).toBeDefined();

        vi.advanceTimersByTime(1000);
        await nextTick();
        expect(wrapper.get('.auth-step__timer').text()).toBe('০০:৫৯');

        vi.advanceTimersByTime(59_000);
        await nextTick();
        expect(wrapper.find('.auth-step__timer').exists()).toBe(false);
        expect(wrapper.get('button').attributes('disabled')).toBeUndefined();
        expect(vi.getTimerCount()).toBe(0);
    });

    it('restarts the countdown after resending', async () => {
        const { wrapper } = mountWithApp(ResendCountdown, { props: { seconds: 2 } });

        vi.advanceTimersByTime(2000);
        await nextTick();
        await wrapper.get('button').trigger('click');

        expect(wrapper.emitted('resend')).toHaveLength(1);
        expect(wrapper.get('.auth-step__timer').text()).toBe('০০:০২');
    });

    it('stops its interval when unmounted', () => {
        const { wrapper } = mountWithApp(ResendCountdown);

        expect(vi.getTimerCount()).toBe(1);
        wrapper.unmount();
        expect(vi.getTimerCount()).toBe(0);
    });
});
