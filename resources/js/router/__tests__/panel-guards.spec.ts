import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';

import type { Me } from '@/api/auth';
import { setAuthApi } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { APPLICATION_ID, INSTITUTE_ID } from '@/test-utils/institutes';

import { createAppRouter } from '..';
import { installAuthGuards } from '../guards';

function setup(me: Me | null) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const api = fakeAuthApi(me === null ? {} : { me: vi.fn().mockResolvedValue(me) });
    setAuthApi(api);

    const router = createAppRouter(createMemoryHistory());
    installAuthGuards(router, pinia);

    return { router, api };
}

const instituteContext = {
    type: 'institute' as const,
    key: `institute:${INSTITUTE_ID}`,
    institute_id: INSTITUTE_ID,
    membership_id: '01JABCDEFGHJKMNPQRSTVWXYZ3',
    institute_name: 'রূপনগর',
    institute_name_en: null,
};

describe('panel route guards (navigation only)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('sends guests from panels to staff sign-in and from applications to sign-in', async () => {
        const { router } = setup(null);

        await router.push('/admin/applications');
        expect(router.currentRoute.value.name).toBe('staff-login');
        expect(router.currentRoute.value.query.redirect).toBe('/admin/applications');

        await router.push('/applications');
        expect(router.currentRoute.value.name).toBe('login');
    });

    it('keeps accounts without a platform context out of the Global Admin panel', async () => {
        const { router, api } = setup(makeMe());

        await router.push('/admin/applications');

        expect(router.currentRoute.value.name).toBe('account');
        // Access is re-read once in case it changed since sign-in.
        expect(api.me).toHaveBeenCalledTimes(2);
    });

    it('opens the Global Admin panel for a platform context', async () => {
        const { router } = setup(makeMe({ contexts: [{ type: 'platform', key: 'platform' }] }));

        await router.push('/admin');

        expect(router.currentRoute.value.name).toBe('admin-applications');
    });

    it('opens only institutes that are contexts of the account', async () => {
        const { router } = setup(makeMe({ contexts: [instituteContext] }));

        await router.push(`/institute/${INSTITUTE_ID.toLowerCase()}/members`);
        expect(router.currentRoute.value.name).toBe('institute-members');

        await router.push('/institute/01JABCDEFGHJKMNPQRSTVWXYZ9');
        expect(router.currentRoute.value.name).toBe('account');
    });

    it('sends signed-in visitors from institute registration to a new application', async () => {
        const { router } = setup(makeMe());

        await router.push('/institutes/register');

        expect(router.currentRoute.value.name).toBe('application-new');
    });

    it('requires a password change before any panel', async () => {
        const { router } = setup(
            makeMe({ account: { must_change_password: true }, contexts: [{ type: 'platform', key: 'platform' }] }),
        );

        await router.push('/admin/applications');

        expect(router.currentRoute.value.name).toBe('account-password');
    });

    it('treats malformed record identifiers as not found', async () => {
        const { router } = setup(makeMe());

        await router.push('/applications/not-a-ulid');
        expect(router.currentRoute.value.name).toBe('not-found');

        await router.push(`/applications/${APPLICATION_ID}`);
        expect(router.currentRoute.value.name).toBe('application');
    });
});
