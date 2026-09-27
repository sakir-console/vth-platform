import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { setContentStaffApi } from '@/composables/useContentStaffApi';
import { useAuthStore } from '@/stores/auth';
import { apiError, makeMe } from '@/test-utils/auth';
import {
    AUTHOR_REVISION,
    fakeContentStaffApi,
    GLOBAL_ADMIN_KEYS,
    makeCreatedStaff,
    makeStaffMember,
    makeStaffPage,
    STAFF_USER_ID,
} from '@/test-utils/contentStaff';
import { mountWithApp } from '@/test-utils/mount';

const Root = defineComponent({ render: () => h(RouterView) });
const PASSWORD = 'Tmp-7Q2k-Xr4v-9Lm';

/** The page is mounted without the guards, so the permissions only drive what it offers. */
function signIn(pinia: Parameters<typeof useAuthStore>[0], keys: string[] = GLOBAL_ADMIN_KEYS): void {
    useAuthStore(pinia).user = makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: [{ scope: 'platform', keys }],
    });
}

/** Lets the lazily imported page resolve and its first load settle. */
async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

async function open(): Promise<ReturnType<typeof mountWithApp>> {
    const mounted = mountWithApp(Root, { locale: 'en', attachTo: document.body });
    signIn(mounted.pinia);
    await mounted.router.push('/admin/content-staff');
    await settle();

    return mounted;
}

function button(wrapper: VueWrapper, text: string) {
    const found = wrapper.findAll('button').find((candidate) => candidate.text() === text);

    if (found === undefined) {
        throw new Error(`No button "${text}"`);
    }

    return found;
}

describe('content staff page', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setContentStaffApi(null);
        document.body.innerHTML = '';
        window.localStorage.clear();
        window.sessionStorage.clear();
    });

    it('lists staff with their roles and account state', async () => {
        const api = fakeContentStaffApi({
            staff: vi.fn().mockResolvedValue(
                makeStaffPage([
                    makeStaffMember(),
                    makeStaffMember({
                        user_id: '01JCSTAFFMEMBER00000000002',
                        display_name: null,
                        roles: [],
                        account_status: 'suspended',
                    }),
                ]),
            ),
        });
        setContentStaffApi(api);
        const { wrapper } = await open();

        expect(api.staff).toHaveBeenCalledWith({ status: 'active', page: 1 }, expect.any(AbortSignal));
        expect(wrapper.text()).toContain('নাসরিন হক');
        expect(wrapper.text()).toContain('Content author');
        expect(wrapper.text()).toContain('Unnamed account');
        expect(wrapper.text()).toContain('No active role');
        expect(wrapper.text()).toContain('Suspended');
        wrapper.unmount();
    });

    it('creates an account, reveals its temporary password once, then clears it', async () => {
        const api = fakeContentStaffApi({
            staff: vi.fn().mockResolvedValue(makeStaffPage()),
            createStaff: vi.fn().mockResolvedValue(makeCreatedStaff({ display_name: 'নাসরিন হক' })),
        });
        setContentStaffApi(api);
        const { wrapper } = await open();

        await button(wrapper, 'Add a staff member').trigger('click');
        const form = wrapper.get('[data-testid="content-staff-form"]');
        await form.get('input[name="display_name"]').setValue('নাসরিন হক');
        await form.get('input[name="email"]').setValue(' content.staff@test.vth.invalid ');
        await form.get('input[value="content_author"]').setValue(true);
        await form.get('input[name="current_password"]').setValue('my own pass phrase');
        await form.trigger('submit');
        await settle();

        expect(api.createStaff).toHaveBeenCalledWith({
            current_password: 'my own pass phrase',
            display_name: 'নাসরিন হক',
            email: 'content.staff@test.vth.invalid',
            roles: ['content_author'],
            locale: 'bn',
        });
        const dialog = wrapper.get('[data-testid="temporary-password-dialog"]');
        expect(dialog.text()).toContain(PASSWORD);
        expect(wrapper.find('[data-testid="content-staff-form"]').exists()).toBe(false);
        expect(api.staff).toHaveBeenCalledTimes(2);

        await dialog.get('input[type="checkbox"]').setValue(true);
        await button(wrapper, 'Close').trigger('click');
        await settle();

        expect(wrapper.find('[data-testid="temporary-password-dialog"]').exists()).toBe(false);
        expect(wrapper.html()).not.toContain(PASSWORD);
        expect(wrapper.text()).toContain('The account for নাসরিন হক has been created.');
        // The password never reaches browser storage or the address.
        const stored = [
            ...Object.values({ ...window.localStorage }),
            ...Object.values({ ...window.sessionStorage }),
            window.location.href,
        ].join(' ');
        expect(stored).not.toContain(PASSWORD);
        wrapper.unmount();
    });

    it('checks the roles and the password before creating, and shows a refused email on its field', async () => {
        const api = fakeContentStaffApi({
            staff: vi.fn().mockResolvedValue(makeStaffPage()),
            createStaff: vi
                .fn()
                .mockRejectedValue(
                    apiError(422, 'validation.failed', {}, { email: ['This email cannot be used for a new account.'] }),
                ),
        });
        setContentStaffApi(api);
        const { wrapper } = await open();

        await button(wrapper, 'Add a staff member').trigger('click');
        const form = wrapper.get('[data-testid="content-staff-form"]');
        await form.trigger('submit');
        await settle();

        expect(api.createStaff).not.toHaveBeenCalled();
        expect(form.text()).toContain('Choose at least one role.');
        expect(form.text()).toContain('Enter your current password.');

        await form.get('input[name="display_name"]').setValue('নাসরিন হক');
        await form.get('input[name="email"]').setValue('taken@test.vth.invalid');
        await form.get('input[value="content_reviewer"]').setValue(true);
        await form.get('input[name="current_password"]').setValue('my own pass phrase');
        await form.trigger('submit');
        await settle();

        expect(api.createStaff).toHaveBeenCalledTimes(1);
        expect(form.text()).toContain('This email cannot be used for a new account.');
        expect(form.get('input[name="email"]').attributes('aria-invalid')).toBe('true');
        expect((form.get('input[name="current_password"]').element as HTMLInputElement).value).toBe('');
        wrapper.unmount();
    });

    it('sends a role change pinned to the revision with only the changed roles', async () => {
        const api = fakeContentStaffApi({
            staff: vi.fn().mockResolvedValue(makeStaffPage()),
            updateRoles: vi.fn().mockResolvedValue(
                makeStaffMember({
                    roles: [
                        { key: 'content_author', granted_at: '2026-09-20T09:00:00+06:00', granted_by: null },
                        { key: 'content_reviewer', granted_at: '2026-09-26T09:00:00+06:00', granted_by: null },
                    ],
                }),
            ),
        });
        setContentStaffApi(api);
        const { wrapper } = await open();

        await button(wrapper, 'Change roles').trigger('click');
        const dialog = wrapper.get('[role="dialog"]');
        expect((dialog.get('input[value="content_author"]').element as HTMLInputElement).checked).toBe(true);
        await dialog.get('input[value="content_reviewer"]').setValue(true);
        await dialog.get('input[name="current_password"]').setValue('my own pass phrase');
        await dialog.get('button[type="submit"]').trigger('click');
        await settle();

        expect(api.updateRoles).toHaveBeenCalledWith(STAFF_USER_ID, {
            current_password: 'my own pass phrase',
            revision: AUTHOR_REVISION,
            changes: { content_reviewer: true },
        });
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('The roles of নাসরিন হক have been updated.');
        expect(api.staff).toHaveBeenCalledTimes(2);
        wrapper.unmount();
    });

    it('sends nothing when no role was changed', async () => {
        const api = fakeContentStaffApi({ staff: vi.fn().mockResolvedValue(makeStaffPage()) });
        setContentStaffApi(api);
        const { wrapper } = await open();

        await button(wrapper, 'Change roles').trigger('click');
        await wrapper.get('[role="dialog"] input[name="current_password"]').setValue('my own pass phrase');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await settle();

        expect(api.updateRoles).not.toHaveBeenCalled();
        expect(wrapper.get('[role="dialog"]').text()).toContain('You have not changed any role.');
        wrapper.unmount();
    });

    it('reloads the list when the roles changed elsewhere (409)', async () => {
        const api = fakeContentStaffApi({
            staff: vi.fn().mockResolvedValue(makeStaffPage()),
            updateRoles: vi.fn().mockRejectedValue(apiError(409, 'resource.conflict', { revision: 'b'.repeat(64) })),
        });
        setContentStaffApi(api);
        const { wrapper } = await open();

        await button(wrapper, 'Change roles').trigger('click');
        await wrapper.get('[role="dialog"] input[value="content_author"]').setValue(false);
        await wrapper.get('[role="dialog"] input[name="current_password"]').setValue('my own pass phrase');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await settle();

        expect(api.updateRoles).toHaveBeenCalledWith(STAFF_USER_ID, {
            current_password: 'my own pass phrase',
            revision: AUTHOR_REVISION,
            changes: { content_author: false },
        });
        expect(api.staff).toHaveBeenCalledTimes(2);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('The roles of this staff member changed in the meantime.');
        wrapper.unmount();
    });

    it('explains an account whose roles cannot be changed here', async () => {
        const api = fakeContentStaffApi({
            staff: vi.fn().mockResolvedValue(makeStaffPage()),
            updateRoles: vi.fn().mockRejectedValue(apiError(422, 'platform_role.target_ineligible')),
        });
        setContentStaffApi(api);
        const { wrapper } = await open();

        await button(wrapper, 'Change roles').trigger('click');
        await wrapper.get('[role="dialog"] input[value="content_reviewer"]').setValue(true);
        await wrapper.get('[role="dialog"] input[name="current_password"]').setValue('my own pass phrase');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await settle();

        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('The roles of this account cannot be changed here.');
        expect((dialog.get('input[name="current_password"]').element as HTMLInputElement).value).toBe('');
        expect(api.staff).toHaveBeenCalledTimes(1);
        wrapper.unmount();
    });

    it('offers no changes to an account that may only view the staff list', async () => {
        const api = fakeContentStaffApi({ staff: vi.fn().mockResolvedValue(makeStaffPage()) });
        setContentStaffApi(api);
        const mounted = mountWithApp(Root, { locale: 'en', attachTo: document.body });
        signIn(mounted.pinia, ['platform.content_staff.view']);
        await mounted.router.push('/admin/content-staff');
        await settle();

        expect(mounted.wrapper.text()).toContain('নাসরিন হক');
        expect(mounted.wrapper.findAll('button').map((candidate) => candidate.text())).not.toContain(
            'Add a staff member',
        );
        expect(mounted.wrapper.findAll('button').map((candidate) => candidate.text())).not.toContain('Change roles');
        mounted.wrapper.unmount();
    });
});
