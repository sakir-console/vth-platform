import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { CLIENT_ERROR_CODES } from '@/api';
import { setAcademicApi } from '@/composables/useAcademicApi';
import { setGuardianApi } from '@/composables/useGuardianApi';
import { setInsightsApi } from '@/composables/useInsightsApi';
import { setInstructorApi } from '@/composables/useInstructorApi';
import { setLearningApi } from '@/composables/useLearningApi';
import { setAuthApi } from '@/stores/auth';
import { fakeAcademicApi, makeStudentAcademic } from '@/test-utils/academics';
import { apiError, fakeAuthApi } from '@/test-utils/auth';
import {
    fakeGuardianApi,
    LINK_ID,
    makeChild,
    makeInvitation,
    makeOverview,
    makeStudentApplication,
    STUDENT_APPLICATION_ID,
    STUDENT_ID,
} from '@/test-utils/guardians';
import { fakeInsightsApi, makeGuardianWeeklySummary } from '@/test-utils/insights';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { directoryInstitute, fakeInstructorApi } from '@/test-utils/instructors';
import { fakeLearningApi, makeBadgeView, makeGuardianChildLearning } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

import LoginPage from '../../auth/LoginPage.vue';
import InstituteStudentNewPage from '../../institute/InstituteStudentNewPage.vue';
import GuardianChildPage from '../GuardianChildPage.vue';
import GuardianDashboardPage from '../GuardianDashboardPage.vue';
import GuardianEnrolmentNewPage from '../GuardianEnrolmentNewPage.vue';
import GuardianEnrolmentPage from '../GuardianEnrolmentPage.vue';

const CHILD_PASSWORD = 'rafi learns every day';
const STUDENT_TEMPORARY = 'Kq7mPz3xRt9wHb2N';
const GUARDIAN_TEMPORARY = 'Zt4nVb8cXw2mQr6L';

function storedValues(): string {
    const values = (storage: Storage) => Object.keys(storage).map((key) => storage.getItem(key));

    return JSON.stringify([values(localStorage), values(sessionStorage)]);
}

function button(wrapper: ReturnType<typeof mountWithApp>['wrapper'], text: string) {
    const found = wrapper.findAll('button').find((candidate) => candidate.text() === text);

    if (found === undefined) {
        throw new Error(`No button "${text}"`);
    }

    return found;
}

describe('guardian and student onboarding pages', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setAuthApi(fakeAuthApi());
    });

    afterEach(() => {
        setGuardianApi(null);
        setInstructorApi(null);
        setLearningApi(null);
        setInsightsApi(null);
        setAcademicApi(null);
        localStorage.clear();
        sessionStorage.clear();
        document.body.innerHTML = '';
    });

    it('offers guardian registration only under the Guardian sign-in option', async () => {
        const { wrapper } = mountWithApp(LoginPage);

        expect(wrapper.find('a[href="/guardians/register"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('অভিভাবক হিসেবে নিবন্ধন করুন');

        await wrapper.findAll('input[type="radio"]')[1]!.setValue(true);

        expect(wrapper.find('a[href="/guardians/register"]').exists()).toBe(false);
    });

    it('checks an enrolment before calling the API and reuses one submission key when retrying', async () => {
        setInstructorApi(fakeInstructorApi({ searchDirectory: vi.fn().mockResolvedValue([directoryInstitute]) }));
        const api = fakeGuardianApi({
            apply: vi
                .fn()
                .mockRejectedValueOnce(apiError(0, CLIENT_ERROR_CODES.network))
                .mockResolvedValueOnce(makeStudentApplication()),
        });
        setGuardianApi(api);
        const { wrapper, router } = mountWithApp(GuardianEnrolmentNewPage);
        const replace = vi.spyOn(router, 'replace');

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.apply).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('সন্তানের নাম লিখুন।');
        expect(wrapper.text()).toContain('সন্তানের সঙ্গে আপনার সম্পর্ক বেছে নিন।');

        await wrapper.get('input[name="institute_search"]').setValue('রূপনগর');
        await wrapper.get('.p-directory__search button').trigger('click');
        await flushPromises();
        await wrapper.get('input[type="radio"][name="requested_institute_id"]').setValue(true);
        await wrapper.get('input[name="student_display_name"]').setValue('রাফি আহমেদ');
        await wrapper.get('select[name="relationship"]').setValue('mother');
        await wrapper.get('input[name="declaration_accepted"]').setValue(true);

        await wrapper.get('form').trigger('submit');
        await flushPromises();
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.apply).toHaveBeenCalledTimes(2);
        const [first] = api.apply.mock.calls[0]!;
        const [second] = api.apply.mock.calls[1]!;

        expect(first).toEqual({
            requested_institute_id: INSTITUTE_ID,
            student_display_name: 'রাফি আহমেদ',
            relationship: 'mother',
            applicant_message: null,
            declaration_accepted: true,
            submission_key: expect.stringMatching(
                /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/,
            ),
        });
        expect(second.submission_key).toBe(first.submission_key);
        expect(replace).toHaveBeenCalledWith({
            name: 'guardian-enrolment',
            params: { applicationId: STUDENT_APPLICATION_ID },
        });
    });

    it('sets a child’s first password once and keeps passwords out of fields, state and storage', async () => {
        const student = { id: STUDENT_ID, display_name: 'রাফি আহমেদ', username: 'sab2c3d4' };
        const api = fakeGuardianApi({
            getApplication: vi.fn().mockResolvedValue(
                makeStudentApplication({
                    status: 'approved',
                    allowed_actions: { resubmit: false, withdraw: false, set_student_password: true },
                    student: { ...student, credentials_state: 'not_set' },
                }),
            ),
            setStudentPassword: vi.fn().mockResolvedValue(
                makeStudentApplication({
                    status: 'approved',
                    allowed_actions: { resubmit: false, withdraw: false, set_student_password: false },
                    student: { ...student, credentials_state: 'set' },
                }),
            ),
        });
        setGuardianApi(api);
        const { wrapper, pinia } = mountWithApp(GuardianEnrolmentPage);
        await flushPromises();

        expect(wrapper.text()).toContain('sab2c3d4');
        expect(wrapper.text()).toContain('এখনো পাসওয়ার্ড ঠিক করা হয়নি');

        await wrapper.get('input[name="current_password"]').setValue('my own pass phrase');
        await wrapper.get('input[name="password"]').setValue(CHILD_PASSWORD);
        await wrapper.get('input[name="password_confirmation"]').setValue('something else entirely');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.setStudentPassword).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('দুটি পাসওয়ার্ড মেলেনি।');

        await wrapper.get('input[name="current_password"]').setValue('my own pass phrase');
        await wrapper.get('input[name="password"]').setValue(CHILD_PASSWORD);
        await wrapper.get('input[name="password_confirmation"]').setValue(CHILD_PASSWORD);
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.setStudentPassword).toHaveBeenCalledWith(
            STUDENT_APPLICATION_ID,
            'my own pass phrase',
            CHILD_PASSWORD,
            CHILD_PASSWORD,
        );
        expect(wrapper.find('input[name="password"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('সন্তান এখন শিক্ষার্থী ট্যাবে sab2c3d4 ইউজারনেম দিয়ে লগইন করতে পারবে।');
        expect(JSON.stringify(pinia.state.value) + storedValues() + document.body.innerHTML).not.toContain(
            CHILD_PASSWORD,
        );
    });

    it('warns the last verified guardian before removing their own link', async () => {
        const api = fakeGuardianApi({
            getChild: vi.fn().mockResolvedValue(makeChild()),
            respondToLink: vi.fn().mockResolvedValue(makeInvitation({ status: 'revoked' })),
        });
        setGuardianApi(api);
        const { wrapper, router } = mountWithApp(GuardianChildPage, { attachTo: document.body });
        const replace = vi.spyOn(router, 'replace');
        await flushPromises();

        expect(wrapper.text()).toContain('sab2c3d4');

        await button(wrapper, 'আমার সংযোগ সরিয়ে দিন').trigger('click');

        expect(wrapper.text()).toContain('আপনিই এই সন্তানের একমাত্র যাচাই করা অভিভাবক।');
        expect(wrapper.text()).toContain('সন্তানের অ্যাকাউন্ট ও প্রতিষ্ঠানের সদস্যপদ বদলাবে না।');

        await button(wrapper, 'সংযোগ সরিয়ে দিন').trigger('click');
        await flushPromises();

        expect(api.respondToLink).toHaveBeenCalledWith(LINK_ID, 'revoke', 2);
        expect(replace).toHaveBeenCalledWith({ name: 'guardian' });
        wrapper.unmount();
    });

    it('shows the child’s learning card after the academic card, loaded for this child only', async () => {
        setGuardianApi(fakeGuardianApi({ getChild: vi.fn().mockResolvedValue(makeChild()) }));
        setAcademicApi(fakeAcademicApi({ childAcademic: vi.fn().mockResolvedValue(makeStudentAcademic()) }));
        const learning = fakeLearningApi({
            childLearning: vi
                .fn()
                .mockResolvedValue(
                    makeGuardianChildLearning({ rewards: { stars_week: 1, badges_week: [makeBadgeView()] } }),
                ),
        });
        setLearningApi(learning);
        setInsightsApi(fakeInsightsApi({ weeklySummary: vi.fn().mockResolvedValue(makeGuardianWeeklySummary()) }));
        const Root = defineComponent({ render: () => h(RouterView) });
        const { wrapper, router } = mountWithApp(Root, { attachTo: document.body });
        await router.push(`/guardian/children/${STUDENT_ID}`);
        await flushPromises();
        await flushPromises();

        expect(learning.childLearning).toHaveBeenCalledWith(STUDENT_ID, expect.any(AbortSignal));
        const card = wrapper.get('[data-testid="child-learning-card"]');
        expect(card.text()).toContain('এই সপ্তাহে ১টি তারা পেয়েছে');
        expect(card.text()).toContain('প্রথম পাঠ শেষ');
        // Phase 5: the weekly summary sits between the academic card and the learning card.
        const academic = wrapper.get('#child-academic').element.closest('section')!;
        const weekly = wrapper.get('[data-testid="weekly-summary-card"]');
        expect(academic.nextElementSibling).toBe(weekly.element);
        expect(weekly.element.nextElementSibling).toBe(card.element);
        wrapper.unmount();
    });

    it('shows an invitation with only the institute and relationship, and accepts it', async () => {
        const api = fakeGuardianApi({
            overview: vi
                .fn()
                .mockResolvedValueOnce(makeOverview({ is_guardian: false, invitations: [makeInvitation()] }))
                .mockResolvedValueOnce(makeOverview()),
            respondToLink: vi.fn().mockResolvedValue(makeInvitation({ status: 'verified' })),
        });
        setGuardianApi(api);
        const { wrapper } = mountWithApp(GuardianDashboardPage);
        await flushPromises();

        expect(wrapper.text()).toContain('রূপনগর সরকারি প্রাথমিক বিদ্যালয় আপনাকে অভিভাবক (বাবা) হিসেবে যুক্ত করেছে।');
        expect(wrapper.text()).toContain('এখনো কোনো সন্তান আপনার সঙ্গে যুক্ত হয়নি।');

        await button(wrapper, 'গ্রহণ করুন').trigger('click');
        await flushPromises();

        expect(api.respondToLink).toHaveBeenCalledWith(LINK_ID, 'accept', 1);
        expect(api.overview).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).toContain('আমন্ত্রণ গ্রহণ করা হয়েছে।');
    });

    it('shows the new student’s and guardian’s temporary passwords one after the other, never storing them', async () => {
        const api = fakeGuardianApi({
            createStudentAccount: vi.fn().mockResolvedValue({
                membership: {
                    id: '01JABCDEFGHJKMNPQRSTVWXYZ6',
                    status: 'active',
                    roles: ['student'],
                    activated_at: '2026-09-18T04:00:00Z',
                    user: { id: STUDENT_ID, display_name: 'নতুন শিক্ষার্থী' },
                },
                username: 'sxy7k2m9',
                credentials: { temporary_password: STUDENT_TEMPORARY, expires_at: '2026-09-21T04:00:00Z' },
                guardian: {
                    state: 'created',
                    link: {},
                    credentials: { temporary_password: GUARDIAN_TEMPORARY, expires_at: '2026-09-21T04:00:00Z' },
                },
            }),
        });
        setGuardianApi(api);
        const { wrapper, router, pinia } = mountWithApp(InstituteStudentNewPage, { attachTo: document.body });
        await router.push(`/institute/${INSTITUTE_ID}/students/new`);
        await flushPromises();

        await wrapper.get('input[name="display_name"]').setValue('নতুন শিক্ষার্থী');
        await wrapper.get('input[name="with_guardian"]').setValue(true);
        await wrapper.get('input[name="guardian_display_name"]').setValue('সালমা বেগম');
        await wrapper.get('select[name="guardian_relationship"]').setValue('mother');
        await wrapper.get('input[name="guardian_phone"]').setValue('01955555555');
        await wrapper.get('input[name="current_password"]').setValue('my admin pass phrase');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.createStudentAccount).toHaveBeenCalledWith(INSTITUTE_ID, {
            current_password: 'my admin pass phrase',
            display_name: 'নতুন শিক্ষার্থী',
            locale: 'bn',
            guardian: { display_name: 'সালমা বেগম', phone: '01955555555', email: null, relationship: 'mother' },
        });
        expect((wrapper.get('input[name="current_password"]').element as HTMLInputElement).value).toBe('');
        expect(wrapper.text()).toContain('ইউজারনেম: sxy7k2m9');

        const secrets = () => JSON.stringify(pinia.state.value) + storedValues() + router.currentRoute.value.fullPath;

        let dialog = wrapper.get('[data-testid="temporary-password-dialog"]');
        expect(dialog.text()).toContain(STUDENT_TEMPORARY);
        expect(dialog.text()).not.toContain(GUARDIAN_TEMPORARY);
        expect(secrets()).not.toContain(STUDENT_TEMPORARY);

        await dialog.get('input[name="credentials_recorded"]').setValue(true);
        await button(wrapper, 'বন্ধ করুন').trigger('click');
        await flushPromises();

        dialog = wrapper.get('[data-testid="temporary-password-dialog"]');
        expect(dialog.text()).toContain(GUARDIAN_TEMPORARY);
        expect(dialog.text()).toContain('সালমা বেগম');
        expect((dialog.get('input[name="credentials_recorded"]').element as HTMLInputElement).checked).toBe(false);
        expect(secrets()).not.toContain(GUARDIAN_TEMPORARY);

        await dialog.get('input[name="credentials_recorded"]').setValue(true);
        await button(wrapper, 'বন্ধ করুন').trigger('click');
        await flushPromises();

        expect(wrapper.find('[data-testid="temporary-password-dialog"]').exists()).toBe(false);
        expect(document.body.innerHTML).not.toContain(STUDENT_TEMPORARY);
        expect(document.body.innerHTML).not.toContain(GUARDIAN_TEMPORARY);
        wrapper.unmount();
    });
});
