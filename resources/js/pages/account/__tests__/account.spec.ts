import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { setAuthApi, useAuthStore } from '@/stores/auth';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { mountWithApp } from '@/test-utils/mount';

import AccountPage from '../AccountPage.vue';
import ChangePasswordPage from '../ChangePasswordPage.vue';

async function signIn(me = makeMe()) {
    const api = fakeAuthApi({ me: vi.fn().mockResolvedValue(me) });
    setAuthApi(api);
    await useAuthStore().bootstrap();

    return api;
}

describe('AccountPage', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('shows a truthful account-setup state instead of a dashboard', async () => {
        const { wrapper } = mountWithApp(AccountPage);
        await signIn();
        await flushPromises();

        expect(wrapper.text()).toContain('অ্যাকাউন্ট সেটআপ বাকি');
        expect(wrapper.text()).toContain('+880 17•• •••• 78');
        expect(wrapper.text()).toContain('যাচাই করা হয়নি');
    });

    it('signs out and returns to the sign-in page', async () => {
        const { wrapper, router } = mountWithApp(AccountPage);
        const api = await signIn();
        await flushPromises();
        const replace = vi.spyOn(router, 'replace');

        await wrapper.get('button.btn--brand').trigger('click');
        await flushPromises();

        expect(api.endSession).toHaveBeenCalled();
        expect(replace).toHaveBeenCalledWith({ name: 'login' });
    });
});

describe('ChangePasswordPage', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    async function fill(
        wrapper: ReturnType<typeof mountWithApp>['wrapper'],
        current: string,
        next: string,
        confirm: string,
    ) {
        const inputs = wrapper.findAll('input');
        await inputs[0]!.setValue(current);
        await inputs[1]!.setValue(next);
        await inputs[2]!.setValue(confirm);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
    }

    it('explains a required change for temporary passwords and offers no way around it', async () => {
        const { wrapper } = mountWithApp(ChangePasswordPage);
        await signIn(makeMe({ account: { must_change_password: true } }));
        await flushPromises();

        expect(wrapper.text()).toContain('অস্থায়ী পাসওয়ার্ড দিয়ে ঢুকেছেন');
        expect(wrapper.text()).not.toContain('অ্যাকাউন্টে ফিরে যান');
    });

    it('checks the confirmation before calling the API', async () => {
        const { wrapper } = mountWithApp(ChangePasswordPage);
        const api = await signIn();

        await fill(wrapper, 'current pass', 'new pass phrase', 'different phrase');

        expect(wrapper.text()).toContain('দুটি নতুন পাসওয়ার্ড মিলছে না।');
        expect(api.changePassword).not.toHaveBeenCalled();
    });

    it('shows a wrong current password on its own field', async () => {
        const { wrapper } = mountWithApp(ChangePasswordPage);
        const api = await signIn();
        api.changePassword.mockRejectedValue(apiError(422, 'auth.current_password_incorrect'));

        await fill(wrapper, 'wrong current', 'new pass phrase', 'new pass phrase');

        expect(wrapper.text()).toContain('বর্তমান পাসওয়ার্ডটি সঠিক নয়।');
        expect(wrapper.findAll('input')[0]!.attributes('aria-invalid')).toBe('true');
    });

    it('returns to the account page after a successful change', async () => {
        const { wrapper, router } = mountWithApp(ChangePasswordPage);
        const api = await signIn();
        const replace = vi.spyOn(router, 'replace');

        await fill(wrapper, 'current pass', 'new pass phrase', 'new pass phrase');

        expect(api.changePassword).toHaveBeenCalledWith({
            current_password: 'current pass',
            password: 'new pass phrase',
            password_confirmation: 'new pass phrase',
        });
        expect(replace).toHaveBeenCalledWith({ name: 'account' });
    });
});
