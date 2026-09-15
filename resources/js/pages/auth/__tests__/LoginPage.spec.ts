import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { setAuthApi } from '@/stores/auth';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { mountWithApp } from '@/test-utils/mount';

import LoginPage from '../LoginPage.vue';
import StaffLoginPage from '../StaffLoginPage.vue';

async function fillAndSubmit(
    wrapper: ReturnType<typeof mountWithApp>['wrapper'],
    identifier: string,
    password: string,
) {
    await wrapper.get('input[name="identifier"]').setValue(identifier);
    await wrapper.get('input[name="password"]').setValue(password);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
}

describe('LoginPage', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        window.localStorage.clear();
    });

    it('starts with the guardian phone field and has no OTP or profile UI', () => {
        setAuthApi(fakeAuthApi());
        const { wrapper } = mountWithApp(LoginPage);
        const identifier = wrapper.get('input[name="identifier"]');

        expect(identifier.attributes('type')).toBe('tel');
        expect(wrapper.text()).toContain('মোবাইল নম্বর');
        expect(wrapper.find('.otp').exists()).toBe(false);
        expect(wrapper.find('.profiles').exists()).toBe(false);
        expect(wrapper.find('input[type="password"]').exists()).toBe(true);
    });

    it('switching to Student only changes the identifier field', async () => {
        setAuthApi(fakeAuthApi());
        const { wrapper } = mountWithApp(LoginPage);

        await wrapper.findAll('input[type="radio"]')[1]!.setValue(true);

        const identifier = wrapper.get('input[name="identifier"]');
        expect(identifier.attributes('type')).toBe('text');
        expect(identifier.attributes('autocomplete')).toBe('username');
        expect(wrapper.text()).toContain('ইউজারনেম');
    });

    it('sends the student username with the username format hint and no role', async () => {
        const api = fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe()) });
        setAuthApi(api);
        const { wrapper, router } = mountWithApp(LoginPage);
        const replace = vi.spyOn(router, 'replace');

        await wrapper.findAll('input[type="radio"]')[1]!.setValue(true);
        await fillAndSubmit(wrapper, ' stest0001 ', 'a long pass phrase');

        expect(api.startSession).toHaveBeenCalledWith('stest0001', 'a long pass phrase', 'username');
        expect(replace).toHaveBeenCalledWith({ name: 'account' });
    });

    it('validates required fields without calling the API', async () => {
        const api = fakeAuthApi();
        setAuthApi(api);
        const { wrapper } = mountWithApp(LoginPage);

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('মোবাইল নম্বরটি লিখুন।');
        expect(wrapper.text()).toContain('পাসওয়ার্ড লিখুন।');
        expect(api.startSession).not.toHaveBeenCalled();
    });

    it('shows one generic message for wrong credentials and clears the password', async () => {
        setAuthApi(fakeAuthApi({ startSession: vi.fn().mockRejectedValue(apiError(422, 'auth.invalid_credentials')) }));
        const { wrapper } = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, '01712345678', 'wrong password');

        expect(wrapper.get('[role="alert"]').text()).toBe('পরিচয় বা পাসওয়ার্ড সঠিক নয়। আবার চেষ্টা করুন।');
        expect((wrapper.get('input[name="password"]').element as HTMLInputElement).value).toBe('');
    });

    it('shows the wait time in Bengali digits when rate limited', async () => {
        setAuthApi(
            fakeAuthApi({
                startSession: vi.fn().mockRejectedValue(apiError(429, 'auth.too_many_attempts', { retry_after: 42 })),
            }),
        );
        const { wrapper } = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, '01712345678', 'wrong password');

        expect(wrapper.get('[role="alert"]').text()).toContain('৪২ সেকেন্ড');
    });

    it('explains a suspended account after the password was accepted', async () => {
        setAuthApi(fakeAuthApi({ startSession: vi.fn().mockRejectedValue(apiError(403, 'auth.account_suspended')) }));
        const { wrapper } = mountWithApp(LoginPage);

        await fillAndSubmit(wrapper, '01712345678', 'right password');

        expect(wrapper.get('[role="alert"]').text()).toContain('সাময়িকভাবে বন্ধ');
    });

    it('sends accounts that must change their password to the password page', async () => {
        setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe({ account: { must_change_password: true } })) }));
        const { wrapper, router } = mountWithApp(LoginPage);
        const replace = vi.spyOn(router, 'replace');

        await fillAndSubmit(wrapper, '01712345678', 'temporary pass');

        expect(replace).toHaveBeenCalledWith({ name: 'account-password' });
    });

    it('toggles password visibility with an accessible button', async () => {
        setAuthApi(fakeAuthApi());
        const { wrapper } = mountWithApp(LoginPage);
        const toggle = wrapper.get('button.field__toggle');

        expect(toggle.attributes('aria-pressed')).toBe('false');
        await toggle.trigger('click');

        expect(wrapper.get('input[name="password"]').attributes('type')).toBe('text');
        expect(toggle.attributes('aria-pressed')).toBe('true');
    });

    it('gives truthful recovery guidance instead of a reset link', () => {
        setAuthApi(fakeAuthApi());
        const { wrapper } = mountWithApp(LoginPage);

        expect(wrapper.get('.auth-recovery').text()).toContain('প্রতিষ্ঠানের সঙ্গে যোগাযোগ করুন');
        expect(wrapper.find('a[href*="reset"], a[href*="forgot"]').exists()).toBe(false);
    });
});

describe('StaffLoginPage', () => {
    it('uses a phone-or-email field and the staff format hint', async () => {
        const api = fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe()) });
        setAuthApi(api);
        vi.stubGlobal('scrollTo', vi.fn());
        const { wrapper } = mountWithApp(StaffLoginPage);

        expect(wrapper.get('input[name="identifier"]').attributes('inputmode')).toBe('email');
        await fillAndSubmit(wrapper, 'staff@test.vth.invalid', 'a long pass phrase');

        expect(api.startSession).toHaveBeenCalledWith('staff@test.vth.invalid', 'a long pass phrase', 'phone_or_email');
    });
});
