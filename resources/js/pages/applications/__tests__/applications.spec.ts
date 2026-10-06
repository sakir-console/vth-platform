import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { setInstituteApi } from '@/composables/useInstituteApi';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import {
    APPLICATION_ID,
    fakeInstituteApi,
    INSTITUTE_ID,
    makeApplication,
    makeInstituteView,
    makeReviewerApplication,
} from '@/test-utils/institutes';
import { mountWithApp } from '@/test-utils/mount';

import AdminApplicationPage from '../../admin/AdminApplicationPage.vue';
import InstituteOverviewPage from '../../institute/InstituteOverviewPage.vue';
import InstituteRegistrationPage from '../../institutes/InstituteRegistrationPage.vue';
import ApplicationEditPage from '../ApplicationEditPage.vue';

async function signIn() {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(makeMe()) }));
    await useAuthStore().bootstrap();
}

describe('institute pages', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setInstituteApi(null);
    });

    it('registration asks for a phone or email and matching passwords before calling the API', async () => {
        const api = fakeInstituteApi();
        setInstituteApi(api);
        const { wrapper } = mountWithApp(InstituteRegistrationPage);
        setAuthApi(fakeAuthApi());

        await wrapper.get('input[name="password"]').setValue('a long pass phrase');
        await wrapper.get('input[name="password_confirmation"]').setValue('something else');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.register).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('মোবাইল নম্বর বা ইমেইল — অন্তত একটি দিন।');
        expect(wrapper.text()).toContain('দুটি পাসওয়ার্ড মিলছে না।');
    });

    it('registration shows an unavailable identifier without revealing more, then clears the passwords', async () => {
        const api = fakeInstituteApi({
            register: vi
                .fn()
                .mockRejectedValue(
                    apiError(
                        422,
                        'validation.failed',
                        {},
                        { identifier: ['এই মোবাইল নম্বর বা ইমেইল দিয়ে নতুন অ্যাকাউন্ট খোলা যাচ্ছে না।'] },
                    ),
                ),
        });
        setInstituteApi(api);
        const { wrapper } = mountWithApp(InstituteRegistrationPage);

        await wrapper.get('input[name="display_name"]').setValue('রহিমা');
        await wrapper.get('input[name="phone"]').setValue('01711223344');
        await wrapper.get('input[name="password"]').setValue('a long pass phrase');
        await wrapper.get('input[name="password_confirmation"]').setValue('a long pass phrase');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.register).toHaveBeenCalledWith(
            expect.objectContaining({ phone: '01711223344', email: null, locale: 'bn' }),
        );
        expect(wrapper.get('input[name="phone"]').attributes('aria-invalid')).toBe('true');
        expect((wrapper.get('input[name="password"]').element as HTMLInputElement).value).toBe('');
    });

    it('edit page requires the declaration and shows server field errors from submission', async () => {
        await signIn();
        const application = makeApplication({ documents: [] });
        const api = fakeInstituteApi({
            getApplication: vi.fn().mockResolvedValue(application),
            submitApplication: vi
                .fn()
                .mockRejectedValue(
                    apiError(
                        422,
                        'validation.failed',
                        {},
                        { documents: ['জমা দেওয়ার আগে অন্তত একটি সহায়ক কাগজপত্র যোগ করুন।'] },
                    ),
                ),
        });
        setInstituteApi(api);

        const { wrapper, router } = mountWithApp(ApplicationEditPage);
        await router.push(`/applications/${APPLICATION_ID}/edit`);
        await flushPromises();

        const submitForm = wrapper.findAll('form').at(-1)!;
        await submitForm.trigger('submit');
        await flushPromises();
        expect(api.submitApplication).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('জমা দেওয়ার আগে ঘোষণাটি নিশ্চিত করুন।');

        await wrapper.get('input[name="declaration_accepted"]').setValue(true);
        await submitForm.trigger('submit');
        await flushPromises();

        expect(api.submitApplication).toHaveBeenCalledWith(APPLICATION_ID, 3, null);
        expect(wrapper.text()).toContain('জমা দেওয়ার আগে অন্তত একটি সহায়ক কাগজপত্র যোগ করুন।');
    });

    it('reviewer approval sends the version read and rejection needs a real reason', async () => {
        await signIn();
        const approved = makeReviewerApplication({
            status: 'approved',
            allowed_actions: { request_information: false, approve: false, reject: false, download_documents: true },
        });
        const api = fakeInstituteApi({
            reviewApplication: vi.fn().mockResolvedValue(makeReviewerApplication()),
            approve: vi.fn().mockResolvedValue({ application: approved, institute: { id: INSTITUTE_ID } }),
        });
        setInstituteApi(api);

        const { wrapper, router } = mountWithApp(AdminApplicationPage);
        await router.push(`/admin/applications/${APPLICATION_ID}`);
        await flushPromises();

        const button = (label: string) => wrapper.findAll('button').find((candidate) => candidate.text() === label)!;

        await button('প্রত্যাখ্যান করুন').trigger('click');
        await wrapper.get('textarea[name="reason"]').setValue('short');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();
        expect(api.reject).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('কমপক্ষে ১০ অক্ষর লিখুন।');

        await wrapper.findAll('[role="dialog"] button').at(-1)!.trigger('click');
        await button('অনুমোদন দিন').trigger('click');
        await wrapper.get('textarea[name="internal_note"]').setValue('ফোনে কথা হয়েছে');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(api.approve).toHaveBeenCalledWith(APPLICATION_ID, 3, null, 'ফোনে কথা হয়েছে');
        expect(wrapper.text()).toContain('আবেদনটি অনুমোদিত হয়েছে এবং প্রতিষ্ঠান তৈরি হয়েছে।');
    });

    it('institute overview completes setup through the institute in the URL', async () => {
        await signIn();
        const api = fakeInstituteApi({
            getInstitute: vi.fn().mockResolvedValue(makeInstituteView()),
            completeSetup: vi
                .fn()
                .mockResolvedValue(
                    makeInstituteView({ setup: { approved: true, profile_confirmed: true, complete: true } }),
                ),
        });
        setInstituteApi(api);

        const { wrapper, router } = mountWithApp(InstituteOverviewPage);
        await router.push(`/institute/${INSTITUTE_ID}`);
        await flushPromises();

        await wrapper
            .findAll('button')
            .find((candidate) => candidate.text() === 'তথ্য সঠিক — সেটআপ সম্পন্ন করুন')!
            .trigger('click');
        await flushPromises();

        expect(api.completeSetup).toHaveBeenCalledWith(INSTITUTE_ID);
        expect(wrapper.text()).toContain('সেটআপ সম্পন্ন হয়েছে।');
        expect(wrapper.text()).toContain('সরকারি রেকর্ডের সঙ্গে যাচাই করা হয়নি');
    });

    it('institute overview explains a paused feature but not one never switched on here', async () => {
        await signIn();
        const view = makeInstituteView();
        setInstituteApi(
            fakeInstituteApi({
                getInstitute: vi.fn().mockResolvedValue({
                    ...view,
                    features: [
                        { key: 'guardian_links', enabled: false, never_enabled: false },
                        { key: 'learning', enabled: false, never_enabled: true },
                        { key: 'class_insights', enabled: false, never_enabled: true },
                        { key: 'assessments', enabled: false, never_enabled: true },
                    ],
                }),
            }),
        );

        const { wrapper, router } = mountWithApp(InstituteOverviewPage);
        await router.push(`/institute/${INSTITUTE_ID}`);
        await flushPromises();

        const text = wrapper.text();
        expect(text).toContain('ভিটিএইচ এই প্রতিষ্ঠানে “অভিভাবক সংযোগ” এখন বন্ধ রেখেছে।');
        expect(text.match(/এখন বন্ধ রেখেছে/g)).toHaveLength(1);
    });
});
