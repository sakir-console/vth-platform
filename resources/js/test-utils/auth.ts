import { type Mock, vi } from 'vitest';

import type { AuthApi, Me } from '@/api/auth';
import { ApiError } from '@/api/errors';

/** A signed-in account as GET /api/v1/me returns it; no roles, memberships or contexts by default. */
export function makeMe(overrides: Omit<Partial<Me>, 'account'> & { account?: Partial<Me['account']> } = {}): Me {
    const { account, ...rest } = overrides;

    return {
        id: '01JTESTACCOUNT000000000000',
        display_name: 'রহিম',
        locale: 'bn',
        identities: [{ type: 'phone', value: '+880 17•• •••• 78', masked: true, is_primary: true, verified: false }],
        roles: [],
        memberships: [],
        contexts: [],
        default_context: null,
        permissions: [],
        applicant: { applications: 0, open_applications: 0, max_open_applications: 3, can_create_application: true },
        instructor_applicant: { applications: 0, open_applications: 0, max_open_applications: 3, can_apply: true },
        authentication: { method: 'session', token_abilities: null },
        ...rest,
        account: {
            status: 'active',
            must_change_password: false,
            password_changed_at: null,
            temporary_password_expires_at: null,
            last_login_at: null,
            ...account,
        },
    };
}

export function apiError(
    status: number,
    code: string,
    details: Record<string, unknown> = {},
    fieldErrors = {},
): ApiError {
    return new ApiError(status, code, '', fieldErrors, undefined, details);
}

/** An AuthApi whose methods are Vitest mocks, so tests can both inject and inspect it. */
export type FakeAuthApi = AuthApi & { [Method in keyof AuthApi]: Mock };

/** An AuthApi whose calls are spies; unauthenticated by default. */
export function fakeAuthApi(overrides: Partial<Record<keyof AuthApi, Mock>> = {}): FakeAuthApi {
    const api = {
        startSession: vi.fn().mockResolvedValue(undefined),
        endSession: vi.fn().mockResolvedValue(undefined),
        me: vi.fn().mockRejectedValue(apiError(401, 'auth.unauthenticated')),
        changePassword: vi.fn().mockResolvedValue(makeMe()),
        updatePreferences: vi.fn().mockImplementation(async ({ locale }: { locale: string }) => makeMe({ locale })),
        ...overrides,
    };

    return api as unknown as FakeAuthApi;
}
