import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';

import type { Me } from '@/api/auth';
import { setAuthApi } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { STUDENT_ID } from '@/test-utils/guardians';
import { INSTITUTE_ID } from '@/test-utils/institutes';

import { createAppRouter } from '..';
import { installAuthGuards } from '../guards';

function setup(me: Me | null) {
    const pinia = createPinia();
    setActivePinia(pinia);
    setAuthApi(fakeAuthApi(me === null ? {} : { me: vi.fn().mockResolvedValue(me) }));

    const router = createAppRouter(createMemoryHistory());
    installAuthGuards(router, pinia);

    return router;
}

const studentMe = makeMe({
    contexts: [
        {
            type: 'institute',
            key: `institute:${INSTITUTE_ID}`,
            institute_id: INSTITUTE_ID,
            membership_id: '01JABCDEFGHJKMNPQRSTVWXYZ3',
            institute_name: 'রূপনগর',
            institute_name_en: null,
            roles: ['student'],
        },
    ],
    permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys: ['institute.student_workspace.view'] }],
});

describe('guardian and student routes (navigation only)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('sends guests from guardian pages to the main sign-in', async () => {
        const router = setup(null);

        await router.push('/guardian');

        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe('/guardian');
    });

    it('opens the guardian panel for a signed-in account without the Guardian role or any child', async () => {
        const router = setup(makeMe());

        await router.push('/guardian');
        expect(router.currentRoute.value.name).toBe('guardian');

        await router.push(`/guardian/children/${STUDENT_ID}`);
        expect(router.currentRoute.value.name).toBe('guardian-child');
    });

    it('sends signed-in visitors from guardian registration to a new enrolment', async () => {
        const router = setup(makeMe());

        await router.push('/guardians/register');

        expect(router.currentRoute.value.name).toBe('guardian-enrolment-new');
    });

    it('opens the student panel only with the student workspace permission for that institute', async () => {
        const router = setup(studentMe);

        await router.push(`/student/${INSTITUTE_ID}`);
        expect(router.currentRoute.value.name).toBe('student-workspace');

        await router.push(`/institute/${INSTITUTE_ID}/student-applications`);
        expect(router.currentRoute.value.name).toBe('account');
    });

    it('keeps accounts without an institute out of the student panel and treats bad identifiers as not found', async () => {
        const router = setup(makeMe());

        await router.push(`/student/${INSTITUTE_ID}`);
        expect(router.currentRoute.value.name).toBe('account');

        await router.push('/guardian/children/not-a-ulid');
        expect(router.currentRoute.value.name).toBe('not-found');
    });
});
