import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { StudentGuardians } from '@/api/guardians';
import type { InstituteMember } from '@/api/institutes';
import MemberTable from '@/components/panel/MemberTable.vue';
import StudentGuardiansDialog from '@/components/panel/StudentGuardiansDialog.vue';
import { setGuardianApi } from '@/composables/useGuardianApi';
import { apiError } from '@/test-utils/auth';
import { fakeGuardianApi } from '@/test-utils/guardians';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { mountWithApp } from '@/test-utils/mount';

const RAFI = '01JABCDEFGHJKMNPQRSTVWXYZ1';
const NILA = '01JABCDEFGHJKMNPQRSTVWXYZ2';

function student(id: string, name: string, verifiedGuardians?: number): InstituteMember {
    return {
        id,
        status: 'active',
        roles: ['student'],
        activated_at: '2026-09-18T04:00:00Z',
        user: { id: `${id.slice(0, -1)}U`, display_name: name },
        ...(verifiedGuardians === undefined ? {} : { verified_guardians: verifiedGuardians }),
    };
}

const GUARDIANS: StudentGuardians = {
    student: { id: '01JABCDEFGHJKMNPQRSTVWXYZU', display_name: 'রাফি' },
    guardians: [
        {
            link_id: '01JABCDEFGHJKMNPQRSTVWXYZA',
            display_name: 'সালমা বেগম',
            relationship: 'mother',
            is_primary: true,
            verified_at: '2026-09-18T05:00:00Z',
            phone: '+880 19•• •••• 55',
        },
        {
            link_id: '01JABCDEFGHJKMNPQRSTVWXYZB',
            display_name: 'করিম আহমেদ',
            relationship: 'father',
            is_primary: false,
            verified_at: '2026-09-18T06:00:00Z',
            phone: null,
        },
    ],
};

describe('MemberTable guardian actions', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('offers “Add another guardian” or “Add guardian” and a “View guardians” action with the server’s count', async () => {
        const { wrapper } = mountWithApp(MemberTable, {
            locale: 'bn',
            props: {
                members: [student(RAFI, 'রাফি', 2), student(NILA, 'নীলা', 0)],
                guardianInstituteId: INSTITUTE_ID,
            },
        });
        const rows = wrapper.findAll('tbody tr');
        const links = rows.map((row) => row.get('a'));
        const views = rows.map((row) => row.get('button'));

        expect(links[0]!.text()).toBe('আরেকজন অভিভাবক যুক্ত করুন');
        expect(links[0]!.attributes('aria-label')).toBe('আরেকজন অভিভাবক যুক্ত করুন — রাফি');
        expect(links[0]!.attributes('href')).toBe(`/institute/${INSTITUTE_ID}/memberships/${RAFI}/guardians/new`);
        expect(views[0]!.text()).toBe('অভিভাবক দেখুন (২)');
        expect(views[0]!.attributes('aria-label')).toBe('রাফি-এর যাচাই করা অভিভাবক দেখুন (২)');

        expect(links[1]!.text()).toBe('অভিভাবক যুক্ত করুন');
        expect(views[1]!.text()).toBe('অভিভাবক দেখুন (০)');

        await views[0]!.trigger('click');

        expect(wrapper.emitted('viewGuardians')).toEqual([[student(RAFI, 'রাফি', 2)]]);
    });

    it('keeps viewing separate from adding and needs the server’s count to offer it', () => {
        const english = mountWithApp(MemberTable, {
            locale: 'en',
            props: { members: [student(RAFI, 'Rafi', 1)], guardianInstituteId: null },
        }).wrapper;

        expect(english.find('tbody a').exists()).toBe(false);
        expect(english.get('tbody button').text()).toBe('View guardians (1)');

        const withoutCount = mountWithApp(MemberTable, {
            locale: 'en',
            props: { members: [student(RAFI, 'Rafi')], guardianInstituteId: INSTITUTE_ID },
        }).wrapper;

        expect(withoutCount.get('tbody a').text()).toBe('Add guardian');
        expect(withoutCount.find('tbody button').exists()).toBe(false);
    });
});

describe('StudentGuardiansDialog', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setGuardianApi(null);
    });

    it('loads the verified guardians with relationship, primary badge and masked mobile number, and closes on Escape', async () => {
        let resolve!: (value: StudentGuardians) => void;
        const api = fakeGuardianApi({
            studentGuardians: vi.fn().mockReturnValue(
                new Promise<StudentGuardians>((done) => {
                    resolve = done;
                }),
            ),
        });
        setGuardianApi(api);
        const { wrapper } = mountWithApp(StudentGuardiansDialog, {
            props: { instituteId: INSTITUTE_ID, member: student(RAFI, 'রাফি', 2) },
        });
        const dialog = wrapper.get('[role="dialog"]');

        expect(api.studentGuardians).toHaveBeenCalledWith(INSTITUTE_ID, RAFI);
        expect(dialog.attributes('aria-modal')).toBe('true');
        expect(dialog.attributes('aria-busy')).toBe('true');
        expect(dialog.text()).toContain('যাচাই করা অভিভাবক — রাফি');
        expect(dialog.text()).toContain('লোড হচ্ছে…');

        resolve(GUARDIANS);
        await flushPromises();

        const rows = wrapper.findAll('tbody tr');
        expect(dialog.attributes('aria-busy')).toBeUndefined();
        expect(rows).toHaveLength(2);
        expect(rows[0]!.text()).toContain('সালমা বেগম');
        expect(rows[0]!.text()).toContain('প্রধান অভিভাবক');
        expect(rows[0]!.text()).toContain('মা');
        expect(rows[0]!.text()).toContain('+880 19•• •••• 55');
        expect(rows[1]!.text()).toContain('বাবা');
        expect(rows[1]!.text()).toContain('মোবাইল নম্বর নেই');
        expect(rows[1]!.text()).not.toContain('প্রধান অভিভাবক');

        await dialog.trigger('keydown', { key: 'Escape' });

        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('shows an error with retry, then the empty state', async () => {
        const api = fakeGuardianApi({
            studentGuardians: vi
                .fn()
                .mockRejectedValueOnce(apiError(500, 'server.error'))
                .mockResolvedValueOnce({ ...GUARDIANS, guardians: [] }),
        });
        setGuardianApi(api);
        const { wrapper } = mountWithApp(StudentGuardiansDialog, {
            locale: 'en',
            props: { instituteId: INSTITUTE_ID, member: student(RAFI, 'Rafi', 0) },
        });
        await flushPromises();

        const retry = wrapper.findAll('button').find((button) => button.text() === 'Try again');
        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        expect(retry).toBeDefined();

        await retry!.trigger('click');
        await flushPromises();

        expect(api.studentGuardians).toHaveBeenCalledTimes(2);
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('This student has no verified guardian yet.');
    });

    it('renders nothing without a member', () => {
        setGuardianApi(fakeGuardianApi());
        const { wrapper } = mountWithApp(StudentGuardiansDialog, {
            props: { instituteId: INSTITUTE_ID, member: null },
        });

        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });
});
