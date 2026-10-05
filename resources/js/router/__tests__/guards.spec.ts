import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';

import { setAuthApi } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';

import { createAppRouter } from '..';
import { installAuthGuards, safeRedirect } from '../guards';

function setup(api = fakeAuthApi()) {
    const pinia = createPinia();
    setActivePinia(pinia);
    setAuthApi(api);

    const router = createAppRouter(createMemoryHistory());
    installAuthGuards(router, pinia);

    return { router, api };
}

describe('auth route guards', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        window.localStorage.clear();
    });

    // The first navigation loads the home page module cold; in a full, saturated run that
    // transform can exceed Vitest's 5 s default.
    it('never asks the API about the session on public pages', { timeout: 20_000 }, async () => {
        const { router, api } = setup();

        await router.push('/');

        expect(router.currentRoute.value.name).toBe('home');
        expect(api.me).not.toHaveBeenCalled();
    });

    it('sends guests from account pages to sign-in, remembering where they were going', async () => {
        const { router } = setup();

        await router.push('/account/password');

        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe('/account/password');
    });

    it('lets guests open the sign-in pages', async () => {
        const { router, api } = setup();

        await router.push('/staff/login');

        expect(router.currentRoute.value.name).toBe('staff-login');
        expect(api.me).toHaveBeenCalledTimes(1);
    });

    it('sends signed-in accounts from sign-in pages to their account', async () => {
        const { router } = setup(fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe()) }));

        await router.push('/login');

        expect(router.currentRoute.value.name).toBe('account');
    });

    it('keeps accounts that must change their password on the password page', async () => {
        const me = makeMe({ account: { must_change_password: true } });
        const { router } = setup(fakeAuthApi({ me: vi.fn().mockResolvedValue(me) }));

        await router.push('/account');
        expect(router.currentRoute.value.name).toBe('account-password');

        await router.push('/login');
        expect(router.currentRoute.value.name).toBe('account-password');
    });

    it('treats a network failure on an account page as signed out', async () => {
        const { router } = setup(fakeAuthApi({ me: vi.fn().mockRejectedValue(new TypeError('offline')) }));

        await router.push('/account');

        expect(router.currentRoute.value.name).toBe('login');
    });
});

describe('safeRedirect', () => {
    it('follows only same-site paths that are not sign-in pages', () => {
        expect(safeRedirect('/account')).toBe('/account');
        expect(safeRedirect(['/account/password'])).toBe('/account/password');
        expect(safeRedirect('https://evil.example/account')).toBeNull();
        expect(safeRedirect('//evil.example')).toBeNull();
        expect(safeRedirect('/\\evil.example')).toBeNull();
        expect(safeRedirect('/login')).toBeNull();
        expect(safeRedirect('/staff/login?x=1')).toBeNull();
        expect(safeRedirect(undefined)).toBeNull();
    });
});
