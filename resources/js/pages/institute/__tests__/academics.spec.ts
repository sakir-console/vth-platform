import { flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import StudentAcademicCard from '@/components/panel/StudentAcademicCard.vue';
import { setAcademicApi } from '@/composables/useAcademicApi';
import { createAppRouter } from '@/router';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import {
    ASSIGNMENT_ID,
    ENROLLMENT_ID,
    fakeAcademicApi,
    makeEnrollmentDetail,
    makeEnrollmentRow,
    makePage,
    makeSectionDetail,
    makeSessionDetail,
    makeSessionSummary,
    makeStudentAcademic,
    SECTION_ID,
    SESSION_ID,
} from '@/test-utils/academics';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { mountWithApp } from '@/test-utils/mount';

const Root = defineComponent({ render: () => h(RouterView) });
const MEMBERSHIP_ID = '01JACADEMYMEMBR00000000001';

const ADMIN_KEYS = [
    'institute.academic_structure.view',
    'institute.academic_structure.manage',
    'institute.enrollments.view',
    'institute.enrollments.manage',
    'institute.instructor_assignments.view',
    'institute.instructor_assignments.manage',
];

function context(roles: string[]) {
    return {
        type: 'institute' as const,
        key: `institute:${INSTITUTE_ID}`,
        institute_id: INSTITUTE_ID,
        membership_id: MEMBERSHIP_ID,
        institute_name: 'রূপনগর',
        institute_name_en: null,
        roles,
    };
}

/** The pages are mounted without the guards, so the permissions only drive their navigation. */
function signIn(pinia: Parameters<typeof useAuthStore>[0]): void {
    useAuthStore(pinia).user = makeMe({
        contexts: [context(['institute_admin'])],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys: ADMIN_KEYS }],
    });
}

/** Lets the lazily imported page resolve and its first load settle. */
async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

describe('academic pages', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setAcademicApi(null);
        document.body.innerHTML = '';
    });

    it('lists activation conflicts without changing the session', async () => {
        const api = fakeAcademicApi({
            session: vi.fn().mockResolvedValue(makeSessionDetail()),
            activateSession: vi.fn().mockRejectedValue(
                apiError(422, 'academic_session.activation_conflicts', {
                    conflicts: [
                        { type: 'enrollment', id: ENROLLMENT_ID, code: 'enrollment.current_elsewhere' },
                        {
                            type: 'assignment',
                            id: ASSIGNMENT_ID,
                            code: 'instructor_assignment.instructor_ineligible',
                        },
                        // A code this build does not word yet must still read as a sentence.
                        { type: 'enrollment', id: SECTION_ID, code: 'enrollment.some_future_reason' },
                    ],
                    conflict_count: 4,
                }),
            ),
        });
        setAcademicApi(api);
        const { wrapper, router, pinia } = mountWithApp(Root, { locale: 'en', attachTo: document.body });
        signIn(pinia);
        await router.push(`/institute/${INSTITUTE_ID}/academics/sessions/${SESSION_ID}`);
        await settle();

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Activate session')!
            .trigger('click');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await settle();

        expect(api.activateSession).toHaveBeenCalledWith(INSTITUTE_ID, SESSION_ID, 1);
        expect(wrapper.text()).toContain('The session could not be activated');
        expect(wrapper.text()).toContain('is currently enrolled elsewhere');
        expect(wrapper.text()).toContain('no longer an active instructor');
        expect(wrapper.text()).toContain('cannot start with this session');
        expect(wrapper.text()).not.toContain('academics.session.conflict');
        expect(wrapper.text()).toContain('1 more');
        // The session is unchanged: the page still shows it as a draft and never reloaded it.
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(api.session).toHaveBeenCalledTimes(1);
        wrapper.unmount();
    });

    it('changes a roll number pinned to the version and reloads after a conflict', async () => {
        const roster = makePage([makeEnrollmentRow()], {
            section: { id: SECTION_ID, name: 'ক', status: 'active' as const },
            session: makeSessionSummary(),
        });
        const api = fakeAcademicApi({
            section: vi.fn().mockResolvedValue(makeSectionDetail()),
            roster: vi.fn().mockResolvedValue(roster),
            changeRoll: vi.fn().mockRejectedValueOnce(apiError(409, 'resource.conflict')),
        });
        setAcademicApi(api);
        const { wrapper, router, pinia } = mountWithApp(Root, { locale: 'en', attachTo: document.body });
        signIn(pinia);
        await router.push(`/institute/${INSTITUTE_ID}/academics/sections/${SECTION_ID}`);
        await settle();

        expect(wrapper.text()).toContain('007');
        expect(wrapper.text()).toContain('Planned');

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Change roll')!
            .trigger('click');
        await wrapper.get('[role="dialog"] input[name="roll_number"]').setValue('012');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await settle();

        expect(api.changeRoll).toHaveBeenCalledWith(INSTITUTE_ID, ENROLLMENT_ID, '012', 1);
        // A stale version reloads the roster so the next attempt starts from what the API holds.
        expect(api.roster).toHaveBeenCalledTimes(2);
        wrapper.unmount();
    });

    it('enrols an existing student and says when a student is enrolled elsewhere', async () => {
        const api = fakeAcademicApi({
            session: vi.fn().mockResolvedValue(makeSessionDetail()),
            unenrolledStudents: vi.fn().mockResolvedValue(
                makePage(
                    [
                        {
                            membership_id: MEMBERSHIP_ID,
                            student: {
                                id: '01JACADEMYSTDNT00000000001',
                                display_name: 'রাফি আহমেদ',
                                username: 'stestrafi',
                            },
                            current_enrollment: 'elsewhere' as const,
                        },
                    ],
                    { session: makeSessionSummary() },
                ),
            ),
            enroll: vi.fn().mockResolvedValue(makeEnrollmentDetail()),
        });
        setAcademicApi(api);
        const { wrapper, router, pinia } = mountWithApp(Root, { locale: 'en', attachTo: document.body });
        signIn(pinia);
        await router.push(`/institute/${INSTITUTE_ID}/academics/sessions/${SESSION_ID}/unenrolled`);
        await settle();

        expect(wrapper.text()).toContain('Enrolled elsewhere');

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Enrol')!
            .trigger('click');
        await settle();
        await wrapper.get('[role="dialog"] input[name="roll_number"]').setValue(' 007 ');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await settle();

        expect(api.enroll).toHaveBeenCalledWith(INSTITUTE_ID, MEMBERSHIP_ID, SECTION_ID, '007');
        expect(wrapper.text()).toContain('has been enrolled');
        wrapper.unmount();
    });

    it('shows a student their class, section, roll and subjects', async () => {
        setAcademicApi(fakeAcademicApi({ myEnrollment: vi.fn().mockResolvedValue(makeStudentAcademic()) }));
        const { wrapper } = mountWithApp(StudentAcademicCard, {
            locale: 'en',
            props: {
                instituteId: INSTITUTE_ID,
                headingId: 'student-academic',
                heading: 'My class',
                emptyText: 'Not enrolled yet',
            },
        });
        await settle();

        expect(wrapper.text()).toContain('Class 3');
        expect(wrapper.text()).toContain('ক');
        expect(wrapper.text()).toContain('007');
        expect(wrapper.text()).toContain('Bangla');
    });

    it('tells a student who has no enrolment yet', async () => {
        const api = fakeAcademicApi({
            myEnrollment: vi.fn().mockResolvedValue(makeStudentAcademic({ current: null })),
        });
        setAcademicApi(api);
        const { wrapper } = mountWithApp(StudentAcademicCard, {
            locale: 'en',
            props: {
                instituteId: INSTITUTE_ID,
                headingId: 'student-academic',
                heading: 'My class',
                emptyText: 'Not enrolled yet',
            },
        });
        await settle();

        expect(api.myEnrollment).toHaveBeenCalledWith(INSTITUTE_ID);
        expect(wrapper.text()).toContain('Not enrolled yet');
    });

    it("reads a guardian's child through the child endpoint", async () => {
        const api = fakeAcademicApi({ childAcademic: vi.fn().mockResolvedValue(makeStudentAcademic()) });
        setAcademicApi(api);
        const { wrapper } = mountWithApp(StudentAcademicCard, {
            locale: 'en',
            props: {
                studentId: '01JACADEMYSTDNT00000000001',
                headingId: 'child-academic',
                heading: 'Class and section',
                emptyText: 'Not enrolled yet',
            },
        });
        await settle();

        expect(api.childAcademic).toHaveBeenCalledWith('01JACADEMYSTDNT00000000001');
        expect(wrapper.text()).toContain('Class 3');
    });
});

describe('academic route guards', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    function setup(me: Me) {
        const pinia = createPinia();
        setActivePinia(pinia);
        setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(me) }));
        const router = createAppRouter(createMemoryHistory());
        installAuthGuards(router, pinia);

        return router;
    }

    it('opens the instructor class list but no admin academic page for an instructor', async () => {
        const router = setup(
            makeMe({
                contexts: [context(['instructor'])],
                permissions: [
                    { scope: 'institute', institute_id: INSTITUTE_ID, keys: ['institute.assigned_classes.view'] },
                ],
            }),
        );

        await router.push(`/instructor/${INSTITUTE_ID}/classes`);
        expect(router.currentRoute.value.name).toBe('instructor-classes');

        await router.push(`/institute/${INSTITUTE_ID}/academics`);
        expect(router.currentRoute.value.name).toBe('account');

        await router.push(`/institute/${INSTITUTE_ID}/academics/sections/${SECTION_ID}`);
        expect(router.currentRoute.value.name).toBe('account');
    });

    it('opens the admin academic pages for an Institute Admin', async () => {
        const router = setup(
            makeMe({
                contexts: [context(['institute_admin'])],
                permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys: ADMIN_KEYS }],
            }),
        );

        await router.push(`/institute/${INSTITUTE_ID}/academics`);
        expect(router.currentRoute.value.name).toBe('institute-academics');

        await router.push(`/institute/${INSTITUTE_ID}/academics/sessions/${SESSION_ID}/assignments`);
        expect(router.currentRoute.value.name).toBe('institute-academic-assignments');
    });
});

describe('planned and closed academic states', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setAcademicApi(null);
        document.body.innerHTML = '';
    });

    it('shows a planned enrolment as upcoming, not as an earlier enrolment', async () => {
        const planned = {
            ...makeStudentAcademic().current!,
            enrollment_id: ENROLLMENT_ID,
            status: 'planned' as const,
            roll_number: '001',
            session: makeSessionSummary({ name: '২০২৮', starts_on: '2028-01-01', status: 'draft' }),
        };
        setAcademicApi(
            fakeAcademicApi({ myEnrollment: vi.fn().mockResolvedValue(makeStudentAcademic({ upcoming: [planned] })) }),
        );
        const { wrapper } = mountWithApp(StudentAcademicCard, {
            locale: 'en',
            props: { instituteId: INSTITUTE_ID, headingId: 'student-academic', heading: 'My class', emptyText: 'None' },
        });
        await settle();

        expect(wrapper.text()).toContain('Upcoming enrolment');
        expect(wrapper.text()).toContain('২০২৮');
        expect(wrapper.text()).toContain('Planned');
        expect(wrapper.text()).toContain('001');
        expect(wrapper.text()).not.toContain('Earlier enrolments');
    });

    it('lists students of a closed session without offering to enrol them', async () => {
        setAcademicApi(
            fakeAcademicApi({
                unenrolledStudents: vi.fn().mockResolvedValue(
                    makePage(
                        [
                            {
                                membership_id: MEMBERSHIP_ID,
                                student: {
                                    id: '01JACADEMYSTDNT00000000001',
                                    display_name: 'রাফি',
                                    username: 'stestrafi',
                                },
                                current_enrollment: 'none' as const,
                            },
                        ],
                        { session: makeSessionSummary({ status: 'closed' }) },
                    ),
                ),
            }),
        );
        const { wrapper, router, pinia } = mountWithApp(Root, { locale: 'en', attachTo: document.body });
        signIn(pinia);
        await router.push(`/institute/${INSTITUTE_ID}/academics/sessions/${SESSION_ID}/unenrolled`);
        await settle();

        expect(wrapper.text()).toContain('This session is closed');
        expect(wrapper.text()).toContain('রাফি');
        expect(wrapper.findAll('button').some((button) => button.text() === 'Enrol')).toBe(false);
        wrapper.unmount();
    });

    it('offers no new enrolment on a section of a closed session', async () => {
        setAcademicApi(
            fakeAcademicApi({
                section: vi
                    .fn()
                    .mockResolvedValue(makeSectionDetail({ session: makeSessionSummary({ status: 'closed' }) })),
                roster: vi.fn().mockResolvedValue(
                    makePage([], {
                        section: { id: SECTION_ID, name: 'ক', status: 'active' as const },
                        session: makeSessionSummary({ status: 'closed' }),
                    }),
                ),
            }),
        );
        const { wrapper, router, pinia } = mountWithApp(Root, { locale: 'en', attachTo: document.body });
        signIn(pinia);
        await router.push(`/institute/${INSTITUTE_ID}/academics/sections/${SECTION_ID}`);
        await settle();

        expect(wrapper.findAll('a').some((link) => link.text() === 'Enrol students')).toBe(false);
        wrapper.unmount();
    });
});
