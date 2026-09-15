import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { InstituteMember } from '@/api/institutes';
import InstituteFeaturesCard from '@/components/panel/InstituteFeaturesCard.vue';
import MemberTable from '@/components/panel/MemberTable.vue';
import { setFeatureApi } from '@/composables/useFeatureApi';
import { setInstructorApi } from '@/composables/useInstructorApi';
import InstituteInstructorApplicationPage from '@/pages/institute/InstituteInstructorApplicationPage.vue';
import InstituteMemberPermissionsPage from '@/pages/institute/InstituteMemberPermissionsPage.vue';
import InstructorWorkspacePage from '@/pages/instructor/InstructorWorkspacePage.vue';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import {
    EMPTY_REVISION,
    fakeFeatureApi,
    makeMemberPermission,
    makeMemberPermissions,
    makePlatformFeature,
    MEMBERSHIP_ID,
} from '@/test-utils/features';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import {
    fakeInstructorApi,
    INSTRUCTOR_APPLICATION_ID,
    makeReviewerInstructorApplication,
    makeWorkspace,
} from '@/test-utils/instructors';
import { mountWithApp } from '@/test-utils/mount';

const SELF_USER = '01JABCDEFGHJKMNPQRSTVWXYZ2';

function instructor(id: string, userId: string, status: InstituteMember['status'] = 'active'): InstituteMember {
    return { id, status, roles: ['instructor'], activated_at: null, user: { id: userId, display_name: 'Nasrin' } };
}

function signIn(keys: string[], disabledFeatures: string[] = [], pausedPermissions: string[] = []): void {
    useAuthStore().user = makeMe({
        id: SELF_USER,
        contexts: [
            {
                type: 'institute',
                key: `institute:${INSTITUTE_ID}`,
                institute_id: INSTITUTE_ID,
                membership_id: MEMBERSHIP_ID,
                institute_name: 'রূপনগর',
                institute_name_en: null,
                roles: ['instructor'],
                disabled_features: disabledFeatures,
                paused_permissions: pausedPermissions,
            },
        ],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys }],
    });
}

describe('feature control and Instructor delegation screens', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setAuthApi(fakeAuthApi());
    });

    afterEach(() => {
        setFeatureApi(null);
        setInstructorApi(null);
        document.body.innerHTML = '';
    });

    it('offers “Permissions” only on other active instructors when the viewer may see them', () => {
        const members = [
            instructor('01JABCDEFGHJKMNPQRSTVWXYZA', '01JABCDEFGHJKMNPQRSTVWXYZB'),
            instructor('01JABCDEFGHJKMNPQRSTVWXYZC', SELF_USER),
            instructor('01JABCDEFGHJKMNPQRSTVWXYZD', '01JABCDEFGHJKMNPQRSTVWXYZE', 'suspended'),
        ];
        const { wrapper } = mountWithApp(MemberTable, {
            locale: 'en',
            props: { members, permissionsInstituteId: INSTITUTE_ID, currentUserId: SELF_USER },
        });
        const rows = wrapper.findAll('tbody tr');

        expect(rows[0]!.get('a').attributes('href')).toBe(
            `/institute/${INSTITUTE_ID}/memberships/01JABCDEFGHJKMNPQRSTVWXYZA/permissions`,
        );
        expect(rows[0]!.get('a').attributes('aria-label')).toBe('Permissions — Nasrin');
        expect(rows[1]!.find('a').exists()).toBe(false);
        expect(rows[2]!.find('a').exists()).toBe(false);

        const hidden = mountWithApp(MemberTable, { locale: 'en', props: { members } }).wrapper;
        expect(hidden.find('tbody a').exists()).toBe(false);
    });

    it('turns a feature off only with a reason, pinned to the shown version, and explains kept permissions', async () => {
        const api = fakeFeatureApi({
            platformFeatures: vi.fn().mockResolvedValue([makePlatformFeature()]),
            updateFeature: vi
                .fn()
                .mockResolvedValue([makePlatformFeature({ enabled: false, version: 1, reason: 'Paused for review' })]),
        });
        setFeatureApi(api);
        const { wrapper } = mountWithApp(InstituteFeaturesCard, {
            locale: 'en',
            attachTo: document.body,
            props: { instituteId: INSTITUTE_ID },
        });
        await flushPromises();

        await wrapper.get('tbody button').trigger('click');
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Turn off Instructor onboarding?');
        expect(dialog.text()).toContain('Permissions given to instructors for this feature are kept');

        await dialog.get('button[type="submit"]').trigger('click');
        expect(api.updateFeature).not.toHaveBeenCalled();
        expect(dialog.text()).toContain('Please write at least 10 characters.');

        await dialog.get('textarea').setValue('Paused for review');
        await dialog.get('button[type="submit"]').trigger('click');
        await flushPromises();

        expect(api.updateFeature).toHaveBeenCalledWith(
            INSTITUTE_ID,
            'instructor_onboarding',
            false,
            0,
            'Paused for review',
        );
        expect(wrapper.text()).toContain('Instructor onboarding is now off.');
        expect(wrapper.text()).toContain('Reason: Paused for review');
        wrapper.unmount();
    });

    it('reloads the latest feature settings after a version conflict', async () => {
        const api = fakeFeatureApi({
            platformFeatures: vi
                .fn()
                .mockResolvedValueOnce([makePlatformFeature({ enabled: false, version: 2 })])
                .mockResolvedValueOnce([makePlatformFeature({ enabled: true, version: 3 })]),
            updateFeature: vi.fn().mockRejectedValue(apiError(409, 'resource.conflict', { version: 3 })),
        });
        setFeatureApi(api);
        const { wrapper } = mountWithApp(InstituteFeaturesCard, {
            locale: 'en',
            attachTo: document.body,
            props: { instituteId: INSTITUTE_ID },
        });
        await flushPromises();

        await wrapper.get('tbody button').trigger('click');
        expect(wrapper.get('[role="dialog"]').text()).toContain('work again immediately');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await flushPromises();

        expect(api.updateFeature).toHaveBeenCalledWith(INSTITUTE_ID, 'instructor_onboarding', true, 2, null);
        expect(api.platformFeatures).toHaveBeenCalledTimes(2);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Someone changed this feature just now.');
        expect(wrapper.get('tbody button').text()).toBe('Turn off');
        wrapper.unmount();
    });

    it('sends only changed permissions with the revision, and keeps a paused grant removable but not addable', async () => {
        const api = fakeFeatureApi({
            memberPermissions: vi.fn().mockResolvedValue(
                makeMemberPermissions({
                    permissions: [
                        makeMemberPermission({ key: 'institute.profile.view', feature: null }),
                        makeMemberPermission({ feature_enabled: false, granted: true }),
                        makeMemberPermission({
                            key: 'institute.instructor_applications.request_information',
                            feature_enabled: false,
                        }),
                    ],
                }),
            ),
            updateMemberPermissions: vi.fn().mockResolvedValue(makeMemberPermissions({ revision: 'a'.repeat(64) })),
        });
        setFeatureApi(api);
        const { wrapper, router } = mountWithApp(InstituteMemberPermissionsPage, {
            locale: 'en',
            attachTo: document.body,
        });
        await router.push(`/institute/${INSTITUTE_ID}/memberships/${MEMBERSHIP_ID}/permissions`);
        await flushPromises();

        const boxes = wrapper.findAll('input[type="checkbox"]');
        expect(wrapper.text()).toContain('Paused because “Instructor onboarding” is off; the permission is kept');
        expect(wrapper.text()).toContain('Cannot be given while “Instructor onboarding” is off.');
        expect(boxes[1]!.attributes('disabled')).toBeUndefined();
        expect(boxes[2]!.attributes('disabled')).toBeDefined();

        await wrapper.get('form').trigger('submit');
        expect(wrapper.text()).toContain('There are no changes to save.');

        await boxes[0]!.setValue(true);
        await wrapper.get('form').trigger('submit');
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Give: View the institute profile');
        expect(dialog.text()).not.toContain('Remove:');

        await dialog.get('button[type="submit"]').trigger('click');
        await flushPromises();

        expect(api.updateMemberPermissions).toHaveBeenCalledWith(INSTITUTE_ID, MEMBERSHIP_ID, EMPTY_REVISION, {
            'institute.profile.view': true,
        });
        expect(wrapper.text()).toContain('Permissions saved.');
        wrapper.unmount();
    });

    it('reloads permissions after a revision conflict and hides saving for read-only viewers', async () => {
        const api = fakeFeatureApi({
            memberPermissions: vi
                .fn()
                .mockResolvedValueOnce(makeMemberPermissions())
                .mockResolvedValueOnce(makeMemberPermissions({ can_manage: false, revision: 'b'.repeat(64) })),
            updateMemberPermissions: vi.fn().mockRejectedValue(apiError(409, 'resource.conflict')),
        });
        setFeatureApi(api);
        const { wrapper, router } = mountWithApp(InstituteMemberPermissionsPage, {
            locale: 'en',
            attachTo: document.body,
        });
        await router.push(`/institute/${INSTITUTE_ID}/memberships/${MEMBERSHIP_ID}/permissions`);
        await flushPromises();

        await wrapper.findAll('input[type="checkbox"]')[1]!.setValue(true);
        await wrapper.get('form').trigger('submit');
        await wrapper.get('[role="dialog"] button[type="submit"]').trigger('click');
        await flushPromises();

        expect(api.memberPermissions).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).toContain('Someone changed these permissions just now.');
        expect(wrapper.text()).toContain('You can view these permissions but not change them.');
        expect(wrapper.find('form button[type="submit"]').exists()).toBe(false);
        expect(wrapper.findAll('input[type="checkbox"]').every((box) => box.attributes('disabled') !== undefined)).toBe(
            true,
        );
        wrapper.unmount();
    });

    it('shows a delegated reviewer the restricted notice without internal notes or account status', async () => {
        const api = fakeInstructorApi({
            reviewApplication: vi.fn().mockResolvedValue(
                makeReviewerInstructorApplication({
                    restricted: true,
                    applicant: {
                        id: '01JABCDEFGHJKMNPQRSTVWXYZ2',
                        display_name: 'নাসরিন আক্তার',
                        identities: [{ type: 'phone', value: '+880 19•• •••• 55', verified: false }],
                    },
                    allowed_actions: { request_information: true, approve: false, reject: false },
                }),
            ),
            requestInformation: vi.fn().mockResolvedValue(makeReviewerInstructorApplication({ restricted: true })),
        });
        setInstructorApi(api);
        const { wrapper, router } = mountWithApp(InstituteInstructorApplicationPage, {
            locale: 'en',
            attachTo: document.body,
        });
        await router.push(`/institute/${INSTITUTE_ID}/instructor-applications/${INSTRUCTOR_APPLICATION_ID}`);
        await flushPromises();

        expect(wrapper.text()).toContain('You are reviewing with delegated access');
        expect(wrapper.text()).toContain('+880 19•• •••• 55');
        expect(wrapper.text()).not.toContain('Account status');
        expect(wrapper.findAll('button').some((button) => button.text() === 'Approve')).toBe(false);

        const ask = wrapper.findAll('button').find((button) => button.text() === 'Ask for more information');
        await ask!.trigger('click');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(true);
        expect(wrapper.find('[role="dialog"] textarea[name="internal_note"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('lists delegated tools in the instructor workspace and explains a paused feature', async () => {
        setInstructorApi(fakeInstructorApi({ getWorkspace: vi.fn().mockResolvedValue(makeWorkspace()) }));
        const { wrapper, router } = mountWithApp(InstructorWorkspacePage, { locale: 'en' });
        signIn(
            ['institute.instructor_workspace.view', 'institute.profile.view'],
            ['instructor_onboarding'],
            ['institute.instructor_applications.view'],
        );
        await router.push(`/instructor/${INSTITUTE_ID}`);
        await flushPromises();

        const tools = wrapper.get('[aria-labelledby="workspace-delegated"]');
        expect(tools.findAll('a').map((link) => link.text())).toEqual(['Institute profile']);
        expect(tools.text()).toContain('VTH has turned off “Instructor onboarding” at this institute for now.');

        signIn(['institute.instructor_workspace.view']);
        await flushPromises();
        expect(wrapper.find('[aria-labelledby="workspace-delegated"]').exists()).toBe(false);
    });
});
