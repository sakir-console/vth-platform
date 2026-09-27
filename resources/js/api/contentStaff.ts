import type { ApiClient, DataResponse, QueryValue } from './client';
import type { Locale, Paginated, StaffRef } from './contentTypes';
import { withCsrfRetry } from './csrf';

export type ContentRoleKey = 'content_author' | 'content_reviewer';
export const CONTENT_ROLE_KEYS: readonly ContentRoleKey[] = ['content_author', 'content_reviewer'];
export interface ContentStaffMember {
    user_id: string;
    display_name: string | null;
    email: string | null; // masked (NormalizedIdentifier::masked)
    account_status: 'pending' | 'active' | 'suspended' | 'inactive';
    awaiting_first_sign_in: boolean;
    roles: { key: ContentRoleKey; granted_at: string; granted_by: StaffRef | null }[]; // active only
    revision: string;
    created_at: string;
}
export interface CreateContentStaffInput {
    current_password: string;
    display_name: string;
    email: string;
    roles: ContentRoleKey[];
    locale: Locale | null;
}
export interface CreatedContentStaff {
    member: ContentStaffMember;
    credentials: { temporary_password: string; expires_at: string };
}
export interface UpdateContentStaffRolesInput {
    current_password: string;
    revision: string;
    changes: Partial<Record<ContentRoleKey, boolean>>;
}

/** GET /admin/content-staff filters; `status` defaults to `active` (at least one active content role). */
export interface ContentStaffQuery extends Record<string, QueryValue> {
    status?: 'active' | 'revoked' | 'all';
    q?: string;
    page?: number;
    per_page?: number;
}

/**
 * Content staff accounts (Global Admin only). A new account's temporary
 * password is returned once, by `createStaff`; callers keep it in memory only
 * until it has been shown.
 */
export function createContentStaffApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;

    return {
        staff: (query: ContentStaffQuery = {}, signal?: AbortSignal) =>
            client.get<Paginated<ContentStaffMember>>('admin/content-staff', { query, signal }),
        createStaff: (input: CreateContentStaffInput) =>
            data(
                send(() =>
                    client.post<DataResponse<CreatedContentStaff>>('admin/content-staff', {
                        body: input,
                    }),
                ),
            ),
        updateRoles: (userId: string, input: UpdateContentStaffRolesInput) =>
            data(
                send(() =>
                    client.patch<DataResponse<ContentStaffMember>>(`admin/content-staff/${userId}`, {
                        body: input,
                    }),
                ),
            ),
    };
}

export type ContentStaffApi = ReturnType<typeof createContentStaffApi>;
