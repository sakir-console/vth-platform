import type { ApiClient, DataResponse } from './client';
import { ApiError } from './errors';

export type AccountStatus = 'pending' | 'active' | 'suspended' | 'inactive';

/** Input-format hint for the server's identifier parser. It never selects a role. */
export type LoginMode = 'phone' | 'username' | 'phone_or_email';

export interface MeIdentity {
    type: 'phone' | 'email' | 'username';
    value: string;
    masked: boolean;
    is_primary: boolean;
    verified: boolean;
}

export interface Me {
    id: string;
    display_name: string | null;
    locale: string;
    account: {
        status: AccountStatus;
        must_change_password: boolean;
        password_changed_at: string | null;
        temporary_password_expires_at: string | null;
        last_login_at: string | null;
    };
    identities: MeIdentity[];
    roles: unknown[];
    contexts: unknown[];
    authentication: { method: 'session' | 'token'; token_abilities: string[] | null };
}

export interface PasswordChangeInput {
    current_password: string;
    password: string;
    password_confirmation: string;
}

/**
 * Browser authentication through Sanctum cookie sessions. No token is ever
 * returned to or stored by the web client. A CSRF mismatch (419) refreshes
 * the CSRF cookie and retries the request once.
 */
export function createAuthApi(client: ApiClient) {
    async function withCsrfRetry<T>(run: () => Promise<T>): Promise<T> {
        try {
            return await run();
        } catch (error) {
            if (error instanceof ApiError && error.status === 419) {
                await client.ensureCsrfCookie();

                return run();
            }

            throw error;
        }
    }

    return {
        async startSession(identifier: string, password: string, loginMode: LoginMode): Promise<void> {
            await client.ensureCsrfCookie();
            await withCsrfRetry(() =>
                client.post<null>('auth/session', { body: { identifier, password, login_mode: loginMode } }),
            );
        },

        async endSession(): Promise<void> {
            await withCsrfRetry(() => client.delete<null>('auth/session'));
        },

        async me(): Promise<Me> {
            return (await client.get<DataResponse<Me>>('me')).data;
        },

        async changePassword(input: PasswordChangeInput): Promise<Me> {
            return (await withCsrfRetry(() => client.put<DataResponse<Me>>('me/password', { body: input }))).data;
        },

        async updatePreferences(preferences: { locale: string }): Promise<Me> {
            return (await withCsrfRetry(() => client.patch<DataResponse<Me>>('me/preferences', { body: preferences })))
                .data;
        },
    };
}

export type AuthApi = ReturnType<typeof createAuthApi>;
