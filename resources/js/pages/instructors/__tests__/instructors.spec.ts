import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import MemberTable from '@/components/panel/MemberTable.vue';
import TemporaryPasswordReveal from '@/components/panel/TemporaryPasswordReveal.vue';
import { setInstructorApi } from '@/composables/useInstructorApi';
import { setAuthApi } from '@/stores/auth';
import { fakeAuthApi } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import {
    directoryInstitute,
    fakeInstructorApi,
    INSTRUCTOR_APPLICATION_ID,
    makeInstructorApplication,
    makeReviewerInstructorApplication,
    makeWorkspace,
} from '@/test-utils/instructors';
import { mountWithApp } from '@/test-utils/mount';

import InstituteInstructorApplicationPage from '../../institute/InstituteInstructorApplicationPage.vue';
import InstituteInstructorNewPage from '../../institute/InstituteInstructorNewPage.vue';
import InstructorWorkspacePage from '../../instructor/InstructorWorkspacePage.vue';
import InstructorRegistrationPage from '../InstructorRegistrationPage.vue';

const TEMPORARY = 'Kq7mPz3xRt9wHb2N';

function storedValues(): string {
    const values = (storage: Storage) => Object.keys(storage).map((key) => storage.getItem(key));

    return JSON.stringify([values(localStorage), values(sessionStorage)]);
}

describe('instructor pages', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setAuthApi(fakeAuthApi());
    });

    afterEach(() => {
        setInstructorApi(null);
        localStorage.clear();
        sessionStorage.clear();
        document.body.innerHTML = '';
    });

    it('registration needs an institute from the directory and the declaration before calling the API', async () => {
        const api = fakeInstructorApi({
            searchDirectory: vi.fn().mockResolvedValue([directoryInstitute]),
            register: vi.fn().mockResolvedValue({ application: makeInstructorApplication(), session_started: true }),
        });
        setInstructorApi(api);
        const { wrapper } = mountWithApp(InstructorRegistrationPage);

        await wrapper.get('input[name="display_name"]').setValue('নাসরিন আক্তার');
        await wrapper.get('input[name="phone"]').setValue('01955555555');
        await wrapper.get('input[name="password"]').setValue('a long pass phrase');
        await wrapper.get('input[name="password_confirmation"]').setValue('a long pass phrase');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.register).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('খুঁজে একটি প্রতিষ্ঠান বেছে নিন।');
        expect(wrapper.text()).toContain('আবেদন করতে ঘোষণায় সম্মতি দিন।');

        await wrapper.get('input[name="institute_search"]').setValue('০১২৩৪৫');
        await wrapper.get('.p-directory__search button').trigger('click');
        await flushPromises();

        expect(api.searchDirectory).toHaveBeenCalledWith('০১২৩৪৫', 'instructor');
        expect(wrapper.text()).toContain('১টি প্রতিষ্ঠান পাওয়া গেছে।');

        await wrapper.get('input[type="radio"][name="requested_institute_id"]').setValue(true);
        await wrapper.get('input[name="declaration_accepted"]').setValue(true);
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.register).toHaveBeenCalledWith(
            expect.objectContaining({
                requested_institute_id: INSTITUTE_ID,
                phone: '01955555555',
                email: null,
                declaration_accepted: true,
                locale: 'bn',
            }),
        );
        expect(api.register).toHaveBeenCalledTimes(1);
    });

    it('shows a new instructor’s temporary password once and keeps it out of storage, state and the URL', async () => {
        const api = fakeInstructorApi({
            createAccount: vi.fn().mockResolvedValue({
                membership: {
                    id: '01JABCDEFGHJKMNPQRSTVWXYZ6',
                    status: 'active',
                    roles: ['instructor'],
                    activated_at: '2026-09-17T04:00:00Z',
                    user: { id: '01JABCDEFGHJKMNPQRSTVWXYZ7', display_name: 'নতুন শিক্ষক' },
                },
                application: makeReviewerInstructorApplication({ origin: 'institute_admin', status: 'approved' }),
                credentials: { temporary_password: TEMPORARY, expires_at: '2026-09-20T04:00:00Z' },
            }),
        });
        setInstructorApi(api);
        const { wrapper, router, pinia } = mountWithApp(InstituteInstructorNewPage, { attachTo: document.body });
        await router.push(`/institute/${INSTITUTE_ID}/instructors/new`);
        await flushPromises();

        await wrapper.get('input[name="display_name"]').setValue('নতুন শিক্ষক');
        await wrapper.get('input[name="phone"]').setValue('01922222222');
        await wrapper.get('input[name="current_password"]').setValue('my admin pass phrase');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.createAccount).toHaveBeenCalledWith(
            INSTITUTE_ID,
            expect.objectContaining({ current_password: 'my admin pass phrase', phone: '01922222222', email: null }),
        );
        expect((wrapper.get('input[name="current_password"]').element as HTMLInputElement).value).toBe('');

        const dialog = wrapper.get('[data-testid="temporary-password-dialog"]');
        const close = dialog.findAll('button').find((button) => button.text() === 'বন্ধ করুন');

        expect(dialog.text()).toContain(TEMPORARY);
        expect(close?.attributes('disabled')).toBeDefined();
        expect(JSON.stringify(pinia.state.value) + storedValues() + router.currentRoute.value.fullPath).not.toContain(
            TEMPORARY,
        );

        await dialog.trigger('keydown', { key: 'Escape' });
        expect(wrapper.find('[data-testid="temporary-password-dialog"]').exists()).toBe(true);

        await dialog.get('input[name="credentials_recorded"]').setValue(true);
        await close?.trigger('click');
        await flushPromises();

        expect(wrapper.find('[data-testid="temporary-password-dialog"]').exists()).toBe(false);
        expect(document.body.innerHTML).not.toContain(TEMPORARY);
        expect(wrapper.text()).toContain('নতুন শিক্ষক-এর অ্যাকাউন্ট তৈরি হয়েছে');
        wrapper.unmount();
    });

    it('closes the password dialog with Escape only after the handover is confirmed', async () => {
        const { wrapper } = mountWithApp(TemporaryPasswordReveal, {
            props: { credentials: { temporary_password: TEMPORARY, expires_at: '2026-09-20T04:00:00Z' }, name: 'রহিম' },
        });

        await wrapper.get('[role="dialog"]').trigger('keydown', { key: 'Escape' });
        expect(wrapper.emitted('close')).toBeUndefined();

        await wrapper.get('input[name="credentials_recorded"]').setValue(true);
        await wrapper.get('[role="dialog"]').trigger('keydown', { key: 'Escape' });
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('offers a new temporary password only for members the server marks as eligible', () => {
        const member = {
            id: '01JABCDEFGHJKMNPQRSTVWXYZ6',
            status: 'active' as const,
            roles: ['instructor'],
            activated_at: '2026-09-17T04:00:00Z',
            user: { id: '01JABCDEFGHJKMNPQRSTVWXYZ7', display_name: 'নতুন শিক্ষক' },
        };
        const { wrapper } = mountWithApp(MemberTable, {
            props: {
                members: [
                    { ...member, temporary_password_reissuable: true },
                    {
                        ...member,
                        id: '01JABCDEFGHJKMNPQRSTVWXYZ8',
                        roles: ['institute_admin'],
                        temporary_password_reissuable: false,
                    },
                ],
            },
        });

        const buttons = wrapper.findAll('button');

        expect(buttons).toHaveLength(1);
        expect(buttons[0]?.attributes('aria-label')).toBe('নতুন অস্থায়ী পাসওয়ার্ড — নতুন শিক্ষক');
    });

    it('approves with the version that was shown', async () => {
        const api = fakeInstructorApi({
            reviewApplication: vi.fn().mockResolvedValue(makeReviewerInstructorApplication()),
            approve: vi.fn().mockResolvedValue(
                makeReviewerInstructorApplication({
                    status: 'approved',
                    version: 4,
                    allowed_actions: { request_information: false, approve: false, reject: false },
                }),
            ),
        });
        setInstructorApi(api);
        const { wrapper, router } = mountWithApp(InstituteInstructorApplicationPage, { attachTo: document.body });
        await router.push(`/institute/${INSTITUTE_ID}/instructor-applications/${INSTRUCTOR_APPLICATION_ID}`);
        await flushPromises();

        expect(wrapper.text()).toContain('+8801955555555');

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'অনুমোদন দিন')
            ?.trigger('click');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await flushPromises();

        expect(api.approve).toHaveBeenCalledWith(INSTITUTE_ID, INSTRUCTOR_APPLICATION_ID, 3, null, null);
        expect(wrapper.text()).toContain('অনুমোদন হয়েছে।');
        wrapper.unmount();
    });

    it('shows no decisions on the reviewer’s own application', async () => {
        setInstructorApi(
            fakeInstructorApi({
                reviewApplication: vi.fn().mockResolvedValue(
                    makeReviewerInstructorApplication({
                        own_application: true,
                        allowed_actions: { request_information: false, approve: false, reject: false },
                    }),
                ),
            }),
        );
        const { wrapper } = mountWithApp(InstituteInstructorApplicationPage);
        await flushPromises();

        expect(wrapper.text()).toContain('এটি আপনার নিজের আবেদন।');
        expect(wrapper.findAll('button').some((button) => button.text() === 'অনুমোদন দিন')).toBe(false);
    });

    it('shows the instructor’s institute, profile, membership and approval without student data', async () => {
        setInstructorApi(fakeInstructorApi({ getWorkspace: vi.fn().mockResolvedValue(makeWorkspace()) }));
        const { wrapper } = mountWithApp(InstructorWorkspacePage);
        await flushPromises();

        const text = wrapper.text();

        expect(text).toContain('রূপনগর সরকারি প্রাথমিক বিদ্যালয়');
        expect(text).toContain('+880 19•• •••• 55');
        expect(text).toContain('যাচাই করা হয়নি');
        expect(text).toContain('শিক্ষক');
        expect(text).toContain('অনুমোদিত');
        expect(text).not.toContain('শিক্ষার্থী');
    });
});
