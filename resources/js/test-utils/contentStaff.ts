import { type Mock, vi } from 'vitest';

import type { ContentStaffApi, ContentStaffMember, CreatedContentStaff } from '@/api/contentStaff';
import type { Paginated } from '@/api/contentTypes';

export const STAFF_USER_ID = '01JCSTAFFMEMBER00000000001';
export const GLOBAL_ADMIN_ID = '01JCSTAFFGADMN000000000001';
export const EMPTY_REVISION = '4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945';
export const AUTHOR_REVISION = 'a'.repeat(64);

export const GLOBAL_ADMIN_KEYS = [
    'platform.institute_applications.view',
    'platform.institutes.view',
    'platform.curriculum.view',
    'platform.content.view',
    'platform.content_staff.view',
    'platform.content_staff.manage',
];

export function makeStaffMember(overrides: Partial<ContentStaffMember> = {}): ContentStaffMember {
    return {
        user_id: STAFF_USER_ID,
        display_name: 'নাসরিন হক',
        email: 'n••••@test.vth.invalid',
        account_status: 'active',
        awaiting_first_sign_in: false,
        roles: [
            {
                key: 'content_author',
                granted_at: '2026-09-20T09:00:00+06:00',
                granted_by: { id: GLOBAL_ADMIN_ID, display_name: 'গ্লোবাল অ্যাডমিন' },
            },
        ],
        revision: AUTHOR_REVISION,
        created_at: '2026-09-20T09:00:00+06:00',
        ...overrides,
    };
}

export function makeCreatedStaff(overrides: Partial<ContentStaffMember> = {}): CreatedContentStaff {
    return {
        member: makeStaffMember({ awaiting_first_sign_in: true, ...overrides }),
        credentials: { temporary_password: 'Tmp-7Q2k-Xr4v-9Lm', expires_at: '2026-09-29T09:00:00+06:00' },
    };
}

export function makeStaffPage(rows: ContentStaffMember[] = [makeStaffMember()]): Paginated<ContentStaffMember> {
    return {
        data: rows,
        meta: {
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: rows.length,
            from: rows.length ? 1 : null,
            to: rows.length || null,
        },
    };
}

export type FakeContentStaffApi = { [Method in keyof ContentStaffApi]: Mock };

/** A content staff API whose calls are spies; unmocked calls reject. */
export function fakeContentStaffApi(
    overrides: Partial<Record<keyof ContentStaffApi, Mock>> = {},
): FakeContentStaffApi & ContentStaffApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        staff: reject(),
        createStaff: reject(),
        updateRoles: reject(),
        ...overrides,
    } as unknown as FakeContentStaffApi & ContentStaffApi;
}
