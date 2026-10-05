import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';

import type { Me } from '@/api/auth';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { ASSESSMENT_ID } from '@/test-utils/assessments';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';

import { createAppRouter } from '..';
import { installAuthGuards } from '../guards';

const MEMBERSHIP = '01JABCDEFGHJKMNPQRSTVWXYZ3';
const base = `/student/${INSTITUTE_ID}/assessments`;

/** The two student check pages of §9.1 with an example address each. */
const PAGES: [name: string, path: string][] = [
    ['student-assessments', base],
    ['student-assessment', `${base}/${ASSESSMENT_ID}`],
];

function studentMe(keys: string[], paused: string[] = [], disabled: string[] = []): Me {
    return makeMe({
        contexts: [
            {
                type: 'institute',
                key: `institute:${INSTITUTE_ID}`,
                institute_id: INSTITUTE_ID,
                membership_id: MEMBERSHIP,
                institute_name: 'রূপনগর',
                institute_name_en: null,
                roles: ['student'],
                disabled_features: disabled,
                paused_permissions: paused,
            },
        ] as Me['contexts'],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys }],
    });
}

function setup(...answers: Me[]) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const me = vi.fn();
    answers.forEach((answer) => me.mockResolvedValueOnce(answer));
    setAuthApi(fakeAuthApi(answers.length ? { me } : {}));
    const router = createAppRouter(createMemoryHistory());
    installAuthGuards(router, pinia);

    return { router, auth: useAuthStore(pinia) };
}

describe('student check routes (navigation only)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('declares the two pages with the learner meta and institute.assessments.take', () => {
        const router = createAppRouter(createMemoryHistory());

        for (const [name, path] of PAGES) {
            const resolved = router.resolve(path);

            expect(resolved.name, path).toBe(name);
            expect(resolved.meta).toEqual({
                audience: 'learner',
                metaKey: 'studentPanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.assessments.take',
            });
        }

        expect(
            router.resolve({
                name: 'student-assessment',
                params: { instituteId: INSTITUTE_ID, assessmentId: ASSESSMENT_ID },
            }).fullPath,
        ).toBe(`${base}/${ASSESSMENT_ID}`);
    });

    it('treats malformed identifiers as not found', () => {
        const router = createAppRouter(createMemoryHistory());

        expect(router.resolve(`${base}/not-a-ulid`).name).toBe('not-found');
        expect(router.resolve(`${base}/01JABCDEFGHJKMNPQRSTVWXYZI`).name).toBe('not-found');
        expect(router.resolve('/student/not-a-ulid/assessments').name).toBe('not-found');
    });

    it('sends guests to the main sign-in', async () => {
        const { router } = setup();

        await router.push(base);

        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe(base);
    });

    it.each(PAGES)('opens %s with institute.assessments.take, also while learning is off', async (name, path) => {
        const taker = studentMe(['institute.assessments.take'], ['institute.learning.use'], ['learning']);
        const { router } = setup(taker);

        await router.push(path);

        expect(router.currentRoute.value.name).toBe(name);
    });

    it('refuses the pages without the permission, and in another institute', async () => {
        const learner = studentMe(['institute.learning.use']);
        let result = setup(learner, learner);

        await result.router.push(base);
        expect(result.router.currentRoute.value.name).toBe('account');
        expect(result.auth.accessDenial).toEqual({ reason: 'permission_denied' });

        const taker = studentMe(['institute.assessments.take']);
        result = setup(taker, taker);
        await result.router.push('/student/01JABCDEFGHJKMNPQRSTVWXYZ2/assessments');
        expect(result.router.currentRoute.value.name).toBe('account');
        expect(result.auth.accessDenial).toEqual({ reason: 'unknown' });
    });

    it('names the paused assessments feature when the institute has paused class checks', async () => {
        const paused = studentMe(['institute.learning.use'], ['institute.assessments.take'], ['assessments']);
        const { router, auth } = setup(paused, paused);

        await router.push(`${base}/${ASSESSMENT_ID}`);

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'feature_disabled', feature: 'assessments' });
    });
});
