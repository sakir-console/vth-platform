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

export type AccessScope = 'platform' | 'institute' | 'account';

export interface MeRole {
    key: string;
    scope: AccessScope;
    institute_id?: string;
}

export interface MeMembership {
    id: string;
    status: 'active' | 'suspended' | 'revoked';
    /** Account, membership and institute are all active. */
    usable: boolean;
    institute: { id: string; name: string; name_en: string | null; status: 'active' | 'suspended' | 'inactive' };
    roles: string[];
}

export type MeContext =
    | { type: 'platform'; key: 'platform' }
    | {
          type: 'institute';
          key: string;
          institute_id: string;
          membership_id: string;
          institute_name: string;
          institute_name_en: string | null;
          /** Roles held through this membership; they choose which panels to offer. */
          roles?: string[];
          /** Features turned off at this institute; explains paused pages. Permissions are already effective. */
          disabled_features?: string[];
          /** Permissions held but paused by a disabled feature; never usable, only explained. */
          paused_permissions?: string[];
          /** Disabled features never switched on at this institute: not rolled out yet, so nothing is "paused". */
          never_enabled_features?: string[];
      }
    /** The Guardian role. It grants no child by itself: each child needs a verified link. */
    | { type: 'guardian'; key: 'guardian' };

export interface MePermissions {
    scope: AccessScope;
    institute_id?: string;
    keys: string[];
}

export interface MeApplicant {
    applications: number;
    open_applications: number;
    max_open_applications: number;
    can_create_application: boolean;
}

export interface MeInstructorApplicant {
    applications: number;
    open_applications: number;
    max_open_applications: number;
    can_apply: boolean;
}

/** Guardian counts only; never child data. */
export interface MeGuardian {
    student_applications: number;
    open_student_applications: number;
    max_open_student_applications: number;
    can_apply: boolean;
    open_link_requests: number;
    pending_invitations: number;
    verified_children: number;
}

/**
 * The signed-in account. Roles, contexts and permissions describe what the
 * server currently allows; the web client uses them for navigation only and
 * every request is authorised again by Laravel.
 */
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
    roles: MeRole[];
    memberships: MeMembership[];
    contexts: MeContext[];
    default_context: string | null;
    permissions: MePermissions[];
    applicant?: MeApplicant;
    instructor_applicant?: MeInstructorApplicant;
    guardian?: MeGuardian;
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
