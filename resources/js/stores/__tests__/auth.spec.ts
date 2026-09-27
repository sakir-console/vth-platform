import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import { setAuthApi, useAuthStore } from '@/stores/auth';
import { useLocaleStore } from '@/stores/locale';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';

describe('auth store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        window.localStorage.clear();
        window.sessionStorage.clear();
    });

    it('reads platform permissions from /me and checks them as any-of', async () => {
        setAuthApi(
            fakeAuthApi({
                me: vi.fn().mockResolvedValue(
                    makeMe({
                        contexts: [{ type: 'platform', key: 'platform' }],
                        permissions: [
                            { scope: 'platform', keys: ['platform.curriculum.view', 'platform.curriculum.review'] },
                            { scope: 'institute', institute_id: '01JABCDEFGHJKMNPQRSTVWXYZ1', keys: ['platform.x'] },
                        ],
                    }),
                ),
            }),
        );
        const auth = useAuthStore();

        await auth.bootstrap();

        expect(auth.platformPermissions).toEqual(['platform.curriculum.view', 'platform.curriculum.review']);
        expect(auth.hasPlatformPermission('platform.curriculum.review')).toBe(true);
        expect(auth.hasPlatformPermission(['platform.content.review', 'platform.curriculum.review'])).toBe(true);
        expect(auth.hasPlatformPermission(['platform.content.review', 'platform.content.author'])).toBe(false);
        expect(auth.hasPlatformPermission('platform.institute_applications.view')).toBe(false);
        // Keys listed under an institute never count as platform permissions.
        expect(auth.hasPlatformPermission('platform.x')).toBe(false);
    });

    it('grants no platform permission without a platform context', async () => {
        setAuthApi(
            fakeAuthApi({
                me: vi
                    .fn()
                    .mockResolvedValue(
                        makeMe({ permissions: [{ scope: 'platform', keys: ['platform.curriculum.view'] }] }),
                    ),
            }),
        );
        const auth = useAuthStore();

        await auth.bootstrap();

        expect(auth.hasPlatformPermission('platform.curriculum.view')).toBe(false);
    });

    it('treats 401 from /me as a guest', async () => {
        setAuthApi(fakeAuthApi());
        const auth = useAuthStore();

        await auth.bootstrap();

        expect(auth.status).toBe('guest');
        expect(auth.user).toBeNull();
    });

    it('rethrows network failures and keeps the session status unknown', async () => {
        setAuthApi(fakeAuthApi({ me: vi.fn().mockRejectedValue(apiError(0, 'client.network_error')) }));
        const auth = useAuthStore();

        await expect(auth.bootstrap()).rejects.toBeDefined();
        expect(auth.status).toBe('unknown');
    });

    it('signs in with the identifier, password and format hint, then reads /me', async () => {
        const api = fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe()) });
        setAuthApi(api);
        const auth = useAuthStore();

        await auth.login('stest0001', 'a long pass phrase', 'username');

        expect(api.startSession).toHaveBeenCalledWith('stest0001', 'a long pass phrase', 'username');
        expect(auth.status).toBe('authenticated');
        expect(auth.needsAccountSetup).toBe(true);
    });

    it('never stores a token or password in browser storage', async () => {
        setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe()) }));

        await useAuthStore().login('01712345678', 'a long pass phrase', 'phone');

        const stored = [...Object.values(window.localStorage), ...Object.values(window.sessionStorage)].join(' ');
        expect(stored).not.toMatch(/token|vth_|pass phrase/i);
    });

    it("adopts the account's language and saves later language changes", async () => {
        const api = fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe({ locale: 'en' })) });
        setAuthApi(api);
        const auth = useAuthStore();
        const locale = useLocaleStore();

        await auth.login('01712345678', 'a long pass phrase', 'phone');
        expect(locale.locale).toBe('en');
        expect(api.updatePreferences).not.toHaveBeenCalled();

        locale.setLocale('bn');
        await nextTick();

        expect(api.updatePreferences).toHaveBeenCalledWith({ locale: 'bn' });
    });

    it('does not save language changes for guests', async () => {
        const api = fakeAuthApi();
        setAuthApi(api);
        useAuthStore();

        useLocaleStore().setLocale('en');
        await nextTick();

        expect(api.updatePreferences).not.toHaveBeenCalled();
    });

    it('signs out locally even when the session had already ended', async () => {
        setAuthApi(
            fakeAuthApi({
                me: vi.fn().mockResolvedValue(makeMe()),
                endSession: vi.fn().mockRejectedValue(apiError(401, 'auth.unauthenticated')),
            }),
        );
        const auth = useAuthStore();

        await auth.bootstrap();
        await auth.logout();

        expect(auth.status).toBe('guest');
    });

    it('records a notice after a successful password change', async () => {
        setAuthApi(fakeAuthApi({ changePassword: vi.fn().mockResolvedValue(makeMe()) }));
        const auth = useAuthStore();

        await auth.changePassword({
            current_password: 'old one here',
            password: 'new pass phrase',
            password_confirmation: 'new pass phrase',
        });

        expect(auth.notice).toBe('passwordChanged');
        expect(auth.status).toBe('authenticated');
    });
});
