import { flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import {
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_CONTENT_ID,
    MISCONCEPTION_ID,
    REMEDIATION_ID,
    RUN_ID,
} from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

import { createAppRouter } from '..';
import { installAuthGuards } from '../guards';

const MEMBERSHIP = '01JABCDEFGHJKMNPQRSTVWXYZ3';
const base = `/student/${INSTITUTE_ID}/learn`;

/** The seven learner pages of §10.1 and the Phase 5 practice launcher (§9.1), with an example address each. */
const PAGES: [name: string, path: string][] = [
    ['student-learn', base],
    ['student-learn-progress', `${base}/progress`],
    ['student-learn-subject', `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`],
    ['student-learn-lesson', `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}`],
    ['student-learn-practice', `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/practice/${MISCONCEPTION_ID}`],
    ['student-learn-run', `${base}/runs/${RUN_ID}`],
    ['student-learn-remediation', `${base}/remediations/${REMEDIATION_ID}`],
    ['student-learn-rewards', `${base}/rewards`],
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

const learner = studentMe(['institute.learning.use', 'institute.student_workspace.view']);
const pausedLearner = studentMe(['institute.student_workspace.view'], ['institute.learning.use'], ['learning']);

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

describe('learner routes (navigation only)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('declares the learner pages, the practice launcher included, with the learner meta of §10.1', () => {
        const router = createAppRouter(createMemoryHistory());

        for (const [name, path] of PAGES) {
            const resolved = router.resolve(path);

            expect(resolved.name, path).toBe(name);
            expect(resolved.meta).toEqual({
                audience: 'learner',
                metaKey: 'studentPanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.learning.use',
            });
        }

        expect(
            router.resolve({
                name: 'student-learn-subject',
                params: { instituteId: INSTITUTE_ID, classSubjectId: LEARNING_CLASS_SUBJECT_ID },
                query: { textbook_page: '28' },
            }).fullPath,
        ).toBe(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}?textbook_page=28`);
    });

    it('treats malformed identifiers as not found', () => {
        const router = createAppRouter(createMemoryHistory());

        expect(router.resolve(`${base}/runs/not-a-ulid`).name).toBe('not-found');
        expect(router.resolve(`${base}/remediations/123`).name).toBe('not-found');
        expect(router.resolve(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/x`).name).toBe('not-found');
        expect(router.resolve('/student/not-a-ulid/learn').name).toBe('not-found');
        expect(router.resolve(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/practice/not-a-ulid`).name).toBe(
            'not-found',
        );
    });

    it('sends guests to the main sign-in', async () => {
        const { router } = setup();

        await router.push(`${base}/rewards`);

        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.query.redirect).toBe(`${base}/rewards`);
    });

    it.each(PAGES)('opens %s with institute.learning.use in the institute of the URL', async (name, path) => {
        const { router } = setup(learner);

        await router.push(path);

        expect(router.currentRoute.value.name).toBe(name);
    });

    it('refuses the learner pages without the permission, and in another institute', async () => {
        const workspaceOnly = studentMe(['institute.student_workspace.view']);
        let result = setup(workspaceOnly, workspaceOnly);

        await result.router.push(base);
        expect(result.router.currentRoute.value.name).toBe('account');
        expect(result.auth.accessDenial).toEqual({ reason: 'permission_denied' });

        result = setup(learner, learner);
        await result.router.push('/student/01JABCDEFGHJKMNPQRSTVWXYZ2/learn');
        expect(result.router.currentRoute.value.name).toBe('account');
        expect(result.auth.accessDenial).toEqual({ reason: 'unknown' });
    });

    it('sends a student whose learning is paused to /account, naming the learning feature', async () => {
        const { router, auth } = setup(pausedLearner, pausedLearner);

        await router.push(`${base}/runs/${RUN_ID}`);

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'feature_disabled', feature: 'learning' });
    });

    it('names learning even while the Phase 5 features are off too (the default institute)', async () => {
        // O-11: learning, class insights and class checks all start off; the page's own permission decides.
        const defaults = studentMe(
            ['institute.student_workspace.view'],
            ['institute.learning.use', 'institute.assessments.take'],
            ['learning', 'class_insights', 'assessments'],
        );
        const { router, auth } = setup(defaults, defaults);

        await router.push(base);

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'feature_disabled', feature: 'learning' });
    });

    it('explains the paused learning feature by name on the account page', async () => {
        setAuthApi(fakeAuthApi());
        const Root = defineComponent({ render: () => h(RouterView) });
        const { wrapper, router, pinia } = mountWithApp(Root, { locale: 'bn' });
        const auth = useAuthStore(pinia);
        auth.user = makeMe();
        auth.denyAccess({ reason: 'feature_disabled', feature: 'learning' });

        await router.push('/account');
        await flushPromises();

        expect(wrapper.text()).toContain('শেখা ও অগ্রগতি');
    });
});
