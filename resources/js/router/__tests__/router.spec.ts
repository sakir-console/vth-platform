import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';

import { createAppRouter } from '..';

describe('router', () => {
    beforeEach(() => {
        // jsdom does not implement scrolling; scrollBehavior calls it on navigation.
        vi.stubGlobal('scrollTo', vi.fn());
    });

    // The first navigations load five lazy page modules cold; in a full, saturated run that
    // transform alone can exceed Vitest's 5 s default (about 2 s when the file runs alone).
    it('serves the public, sign-in and account pages with their metadata', { timeout: 20_000 }, async () => {
        const router = createAppRouter(createMemoryHistory());

        for (const [path, name, metaKey] of [
            ['/', 'home', 'home'],
            ['/login', 'login', 'login'],
            ['/staff/login', 'staff-login', 'staffLogin'],
            ['/account', 'account', 'account'],
            ['/account/password', 'account-password', 'accountPassword'],
        ] as const) {
            await router.push(path);

            expect(router.currentRoute.value.name).toBe(name);
            expect(router.currentRoute.value.meta.metaKey).toBe(metaKey);
        }
    });

    it('marks sign-in pages as guest-only and account pages as signed-in', () => {
        const router = createAppRouter(createMemoryHistory());
        const meta = (name: string) => router.getRoutes().find((route) => route.name === name)?.meta;

        expect(meta('login')?.guestOnly).toBe(true);
        expect(meta('staff-login')?.guestOnly).toBe(true);
        expect(meta('account')?.requiresAuth).toBe(true);
        expect(meta('account-password')).toMatchObject({ requiresAuth: true, allowWhilePasswordChangeRequired: true });
        expect(meta('home')?.requiresAuth).toBeUndefined();
    });

    it('resolves unknown deep links to the not-found page', async () => {
        const router = createAppRouter(createMemoryHistory());

        await router.push('/some/deep/link?x=1');

        expect(router.currentRoute.value.name).toBe('not-found');
        expect(router.currentRoute.value.meta.metaKey).toBe('notFound');
    });

    it('no longer has the retired OTP-era visual fixture route', async () => {
        const router = createAppRouter(createMemoryHistory());

        await router.push('/__visual/login/otp');

        expect(router.hasRoute('visual-login')).toBe(false);
        expect(router.currentRoute.value.name).toBe('not-found');
    });
});
