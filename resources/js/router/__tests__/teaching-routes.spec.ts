import { flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, RouterLink } from 'vue-router';
import { defineComponent, h, toRef } from 'vue';

import type { Me } from '@/api/auth';
import { useInstituteNav } from '@/composables/usePanelNav';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { ASSESSMENT_ID, rosterEnrollmentId } from '@/test-utils/assessments';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { LIBRARY_ASSIGNMENT_ID } from '@/test-utils/library';
import { MISCONCEPTION_ID } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

import { createAppRouter } from '..';
import { installAuthGuards } from '../guards';

const MEMBERSHIP = '01JABCDEFGHJKMNPQRSTVWXYZ3';
const I = `/instructor/${INSTITUTE_ID}/classes/${LIBRARY_ASSIGNMENT_ID}`;
const A = `${I}/assessments/${ASSESSMENT_ID}`;
const INSIGHTS = 'institute.class_insights.view';
const MANAGE = 'institute.assessments.manage';
const OVERVIEW = 'institute.learning_overview.view';
const OVERSEE = 'institute.assessments.oversee';
const ACADEMICS = 'institute.academic_structure.view';

/** Every Phase 5 staff page of §9.1: name, example address, permission and panel. */
const PAGES: [name: string, path: string, permission: string, panel: string][] = [
    ['instructor-class-insights', `${I}/insights`, INSIGHTS, 'instructorPanel'],
    ['instructor-student-insight', `${I}/insights/students/${rosterEnrollmentId(1)}`, INSIGHTS, 'instructorPanel'],
    [
        'instructor-practice-sheet',
        `${I}/misconceptions/${MISCONCEPTION_ID}/practice-sheet`,
        INSIGHTS,
        'instructorPanel',
    ],
    ['instructor-assessments', `${I}/assessments`, MANAGE, 'instructorPanel'],
    ['instructor-assessment', A, MANAGE, 'instructorPanel'],
    ['instructor-assessment-results', `${A}/results`, MANAGE, 'instructorPanel'],
    ['instructor-assessment-marks', `${A}/marks`, MANAGE, 'instructorPanel'],
    ['instructor-assessment-print', `${A}/print/questions`, MANAGE, 'instructorPanel'],
    ['instructor-assessment-print', `${A}/print/key`, MANAGE, 'instructorPanel'],
    ['institute-learning-overview', `/institute/${INSTITUTE_ID}/learning-overview`, OVERVIEW, 'institutePanel'],
    ['institute-assessments', `/institute/${INSTITUTE_ID}/assessments`, OVERSEE, 'institutePanel'],
];

function staffMe(roles: string[], keys: string[], paused: string[] = [], disabled: string[] = []): Me {
    return makeMe({
        contexts: [
            {
                type: 'institute',
                key: `institute:${INSTITUTE_ID}`,
                institute_id: INSTITUTE_ID,
                membership_id: MEMBERSHIP,
                institute_name: 'রূপনগর',
                institute_name_en: null,
                roles,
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

describe('teacher and Institute Admin Phase 5 routes (navigation only)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it.each(PAGES)('declares %s at %s with its permission', (name, path, permission, panel) => {
        const router = createAppRouter(createMemoryHistory());
        const resolved = router.resolve(path);

        expect(resolved.name).toBe(name);
        expect(resolved.meta).toEqual({
            audience: 'staff',
            metaKey: panel,
            requiresAuth: true,
            context: 'institute',
            permission,
        });
    });

    it('builds the addresses from names and ULID parameters', () => {
        const router = createAppRouter(createMemoryHistory());
        const base = { instituteId: INSTITUTE_ID, assignmentId: LIBRARY_ASSIGNMENT_ID };

        expect(router.resolve({ name: 'instructor-class-insights', params: base }).fullPath).toBe(`${I}/insights`);
        expect(
            router.resolve({
                name: 'instructor-assessment-print',
                params: { ...base, assessmentId: ASSESSMENT_ID, copy: 'key' },
            }).fullPath,
        ).toBe(`${A}/print/key`);
        expect(
            router.resolve({
                name: 'instructor-assessment-marks',
                params: { ...base, assessmentId: ASSESSMENT_ID },
                query: { enrollment: rosterEnrollmentId(2) },
            }).fullPath,
        ).toBe(`${A}/marks?enrollment=${rosterEnrollmentId(2)}`);
    });

    it('treats malformed identifiers and unknown print copies as not found', () => {
        const router = createAppRouter(createMemoryHistory());

        for (const path of [
            `/instructor/${INSTITUTE_ID}/classes/not-a-ulid/insights`,
            `${I}/insights/students/01JABCDEFGHJKMNPQRSTVWXYZI`,
            `${I}/misconceptions/short/practice-sheet`,
            `${I}/assessments/not-a-ulid`,
            `${A}/print/answers`,
            `${A}/print`,
            '/institute/not-a-ulid/learning-overview',
            '/institute/01JABCDEFGHJKMNPQRSTVWXYZU/assessments',
        ]) {
            expect(router.resolve(path).name, path).toBe('not-found');
        }
    });

    it('opens a teacher page with its permission and refuses it without', async () => {
        const teacher = staffMe(['instructor'], [INSIGHTS, MANAGE, 'institute.assigned_classes.view']);
        let result = setup(teacher);

        await result.router.push(`${I}/insights`);
        expect(result.router.currentRoute.value.name).toBe('instructor-class-insights');

        const checksOnly = staffMe(['instructor'], [MANAGE]);
        result = setup(checksOnly, checksOnly);
        await result.router.push(`${I}/insights`);
        expect(result.router.currentRoute.value.name).toBe('account');
        expect(result.auth.accessDenial).toEqual({ reason: 'permission_denied' });
    });

    it('names the paused feature (D-101)', async () => {
        const paused = staffMe(['instructor'], [MANAGE], [INSIGHTS], ['class_insights']);
        const { router, auth } = setup(paused, paused);

        await router.push(`${I}/insights`);

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'feature_disabled', feature: 'class_insights' });
    });

    it('never sends an Institute Admin without the permission to a teacher page', async () => {
        const admin = staffMe(['institute_admin'], [OVERVIEW, OVERSEE, ACADEMICS]);
        const { router, auth } = setup(admin, admin);

        await router.push(`${A}/results`);

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'permission_denied' });
    });
});

describe('Institute Admin navigation (§9.2)', () => {
    const Nav = defineComponent({
        props: { instituteId: { type: String, required: true } },
        setup(props) {
            const nav = useInstituteNav(toRef(props, 'instituteId'));

            return () =>
                h(
                    'nav',
                    nav.value.items.map((item) => h(RouterLink, { to: item.to }, () => item.label)),
                );
        },
    });

    async function navFor(keys: string[]) {
        setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(staffMe(['institute_admin'], keys)) }));
        const { wrapper, pinia } = mountWithApp(Nav, { props: { instituteId: INSTITUTE_ID } });
        await useAuthStore(pinia).bootstrap();
        await flushPromises();

        return wrapper.findAll('a').map((link) => [link.text(), link.attributes('href')]);
    }

    it('shows each Phase 5 link only with its permission and academics', async () => {
        expect(await navFor([OVERVIEW, OVERSEE, ACADEMICS])).toEqual(
            expect.arrayContaining([
                ['শেখার সারাংশ', `/institute/${INSTITUTE_ID}/learning-overview`],
                ['শ্রেণির যাচাই', `/institute/${INSTITUTE_ID}/assessments`],
            ]),
        );

        const withoutAcademics = await navFor([OVERVIEW, OVERSEE]);
        expect(withoutAcademics.map(([, href]) => href)).not.toContain(`/institute/${INSTITUTE_ID}/learning-overview`);
        expect(withoutAcademics.map(([, href]) => href)).not.toContain(`/institute/${INSTITUTE_ID}/assessments`);

        const overviewOnly = (await navFor([OVERVIEW, ACADEMICS])).map(([, href]) => href);
        expect(overviewOnly).toContain(`/institute/${INSTITUTE_ID}/learning-overview`);
        expect(overviewOnly).not.toContain(`/institute/${INSTITUTE_ID}/assessments`);

        const overseeOnly = (await navFor([OVERSEE, ACADEMICS])).map(([, href]) => href);
        expect(overseeOnly).not.toContain(`/institute/${INSTITUTE_ID}/learning-overview`);
        expect(overseeOnly).toContain(`/institute/${INSTITUTE_ID}/assessments`);
    });
});
