import type { Page } from '@playwright/test';

/** Shape of GET /api/v1/me used by mocked browser tests (see resources/js/api/auth.ts). */
export function mockAccount(overrides: { must_change_password?: boolean; display_name?: string | null } = {}) {
    return {
        id: '01JMOCKACCOUNT0000000000000',
        display_name: overrides.display_name === undefined ? 'রহিম' : overrides.display_name,
        locale: 'bn',
        identities: [{ type: 'phone', value: '+880 17•• •••• 78', masked: true, is_primary: true, verified: false }],
        roles: [],
        memberships: [],
        contexts: [],
        default_context: null,
        permissions: [],
        applicant: { applications: 0, open_applications: 0, max_open_applications: 3, can_create_application: true },
        authentication: { method: 'session', token_abilities: null },
        account: {
            status: 'active',
            must_change_password: overrides.must_change_password ?? false,
            password_changed_at: null,
            temporary_password_expires_at: null,
            last_login_at: null,
        },
    };
}

export interface LoginReply {
    status: number;
    body?: Record<string, unknown>;
}

/**
 * Replaces the auth API with in-browser mocks so interface tests need no
 * database. Returns the requests the page sent.
 */
export async function mockAuthApi(
    page: Page,
    options: {
        account?: ReturnType<typeof mockAccount>;
        signedIn?: boolean;
        login?: (attempt: number) => LoginReply;
    } = {},
) {
    let account = options.account ?? mockAccount();
    let signedIn = options.signedIn ?? false;
    const loginBodies: Record<string, unknown>[] = [];
    const passwordBodies: Record<string, unknown>[] = [];

    await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204, body: '' }));

    await page.route('**/api/v1/me', (route) =>
        signedIn
            ? route.fulfill({ status: 200, json: { data: account } })
            : route.fulfill({ status: 401, json: { message: '', code: 'auth.unauthenticated' } }),
    );

    await page.route('**/api/v1/auth/session', async (route) => {
        if (route.request().method() === 'DELETE') {
            signedIn = false;

            return route.fulfill({ status: 204, body: '' });
        }

        loginBodies.push(route.request().postDataJSON() as Record<string, unknown>);
        const reply = options.login?.(loginBodies.length) ?? { status: 204 };

        if (reply.status === 204) {
            signedIn = true;

            return route.fulfill({ status: 204, body: '' });
        }

        return route.fulfill({ status: reply.status, json: reply.body ?? {} });
    });

    await page.route('**/api/v1/me/password', async (route) => {
        passwordBodies.push(route.request().postDataJSON() as Record<string, unknown>);
        account = { ...account, account: { ...account.account, must_change_password: false } };

        return route.fulfill({ status: 200, json: { data: account } });
    });

    await page.route('**/api/v1/me/preferences', (route) => route.fulfill({ status: 200, json: { data: account } }));

    return { loginBodies, passwordBodies };
}
