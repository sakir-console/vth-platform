import { beforeEach, describe, expect, it, vi } from 'vitest';

import type { InstituteMember } from '@/api/institutes';
import MemberTable from '@/components/panel/MemberTable.vue';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { mountWithApp } from '@/test-utils/mount';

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

describe('MemberTable guardian action', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('offers “Add another guardian” with the server’s verified count, and “Add guardian” without one', () => {
        const { wrapper } = mountWithApp(MemberTable, {
            locale: 'bn',
            props: {
                members: [
                    student('01JABCDEFGHJKMNPQRSTVWXYZ1', 'রাফি', 2),
                    student('01JABCDEFGHJKMNPQRSTVWXYZ2', 'নীলা', 0),
                ],
                guardianInstituteId: INSTITUTE_ID,
            },
        });
        const rows = wrapper.findAll('tbody tr');
        const links = rows.map((row) => row.get('a'));

        expect(links[0]!.text()).toBe('আরেকজন অভিভাবক যুক্ত করুন');
        expect(links[0]!.attributes('aria-label')).toBe('আরেকজন অভিভাবক যুক্ত করুন — রাফি');
        expect(rows[0]!.text()).toContain('যাচাই করা অভিভাবক: ২');
        expect(links[0]!.attributes('href')).toBe(
            `/institute/${INSTITUTE_ID}/memberships/01JABCDEFGHJKMNPQRSTVWXYZ1/guardians/new`,
        );

        expect(links[1]!.text()).toBe('অভিভাবক যুক্ত করুন');
        expect(rows[1]!.text()).toContain('যাচাই করা অভিভাবক: ০');
    });

    it('uses the English labels and shows no count or action without the guardian permission', () => {
        const members = [student('01JABCDEFGHJKMNPQRSTVWXYZ1', 'Rafi', 1)];
        const english = mountWithApp(MemberTable, {
            locale: 'en',
            props: { members, guardianInstituteId: INSTITUTE_ID },
        }).wrapper;

        expect(english.get('tbody a').text()).toBe('Add another guardian');
        expect(english.text()).toContain('Verified guardians: 1');

        const hidden = mountWithApp(MemberTable, {
            locale: 'en',
            props: { members, guardianInstituteId: null },
        }).wrapper;

        expect(hidden.find('tbody a').exists()).toBe(false);
        expect(hidden.text()).not.toContain('Verified guardians');
    });
});
