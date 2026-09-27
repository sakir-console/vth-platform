import { describe, expect, it, vi } from 'vitest';

import { createApiClient } from '../client';
import { createContentStaffApi } from '../contentStaff';

interface Reply {
    status: number;
    body?: unknown;
}

const STAFF_USER_ID = '01JCSTAFFMEMBER00000000001';

function setup(replies: Reply[] = []) {
    const calls: { url: string; init: RequestInit }[] = [];
    const fetch = vi.fn(async (url: RequestInfo | URL, init?: RequestInit) => {
        calls.push({ url: String(url), init: init ?? {} });
        const reply = replies.shift() ?? { status: 204 };

        return reply.body === undefined
            ? new Response(null, { status: reply.status })
            : new Response(JSON.stringify(reply.body), {
                  status: reply.status,
                  headers: { 'Content-Type': 'application/json' },
              });
    });

    const client = createApiClient({
        baseUrl: '/api/v1',
        getLocale: () => 'bn',
        fetch: fetch as unknown as typeof globalThis.fetch,
        cookieSource: { cookie: 'XSRF-TOKEN=token-value' },
    });

    return { api: createContentStaffApi(client), calls };
}

describe('content staff API', () => {
    it('lists staff with its filters and leaves out empty ones', async () => {
        const page = {
            data: [],
            meta: { current_page: 1, last_page: 1, per_page: 20, total: 0, from: null, to: null },
        };
        const { api, calls } = setup([{ status: 200, body: page }]);

        const result = await api.staff({ status: 'revoked', q: 'নাসরিন', page: 2, per_page: undefined });

        expect(calls[0]!.url).toBe(
            `/api/v1/admin/content-staff?status=revoked&q=${encodeURIComponent('নাসরিন')}&page=2`,
        );
        expect(calls[0]!.init.method ?? 'GET').toBe('GET');
        expect(result).toEqual(page);
    });

    it('creates a staff account and returns the one-time credentials', async () => {
        const created = {
            member: { user_id: STAFF_USER_ID, roles: [] },
            credentials: { temporary_password: 'Tmp-7Q2k-Xr4v-9Lm', expires_at: '2026-09-29T09:00:00+06:00' },
        };
        const { api, calls } = setup([{ status: 201, body: { data: created } }]);
        const input = {
            current_password: 'my own pass phrase',
            display_name: 'নাসরিন হক',
            email: 'content.staff@test.vth.invalid',
            roles: ['content_author' as const],
            locale: 'bn' as const,
        };

        const result = await api.createStaff(input);

        expect(calls[0]!.url).toBe('/api/v1/admin/content-staff');
        expect(calls[0]!.init.method).toBe('POST');
        expect(new Headers(calls[0]!.init.headers).get('X-XSRF-TOKEN')).toBe('token-value');
        expect(JSON.parse(String(calls[0]!.init.body))).toEqual(input);
        expect(result.credentials.temporary_password).toBe('Tmp-7Q2k-Xr4v-9Lm');
    });

    it('sends a role change with the revision and only the listed changes', async () => {
        const { api, calls } = setup([{ status: 200, body: { data: { user_id: STAFF_USER_ID } } }]);

        await api.updateRoles(STAFF_USER_ID, {
            current_password: 'my own pass phrase',
            revision: 'a'.repeat(64),
            changes: { content_reviewer: true },
        });

        expect(calls[0]!.url).toBe(`/api/v1/admin/content-staff/${STAFF_USER_ID}`);
        expect(calls[0]!.init.method).toBe('PATCH');
        expect(JSON.parse(String(calls[0]!.init.body))).toEqual({
            current_password: 'my own pass phrase',
            revision: 'a'.repeat(64),
            changes: { content_reviewer: true },
        });
    });

    it('refreshes the CSRF cookie once after a 419 and retries', async () => {
        const { api, calls } = setup([
            { status: 419, body: { code: 'http.csrf_mismatch', message: '' } },
            { status: 204 },
            { status: 200, body: { data: { user_id: STAFF_USER_ID } } },
        ]);

        await api.updateRoles(STAFF_USER_ID, {
            current_password: 'my own pass phrase',
            revision: 'a'.repeat(64),
            changes: { content_author: false },
        });

        expect(calls.map((call) => call.url)).toEqual([
            `/api/v1/admin/content-staff/${STAFF_USER_ID}`,
            '/sanctum/csrf-cookie',
            `/api/v1/admin/content-staff/${STAFF_USER_ID}`,
        ]);
    });

    it('rejects with the API code of a refusal', async () => {
        const { api } = setup([{ status: 422, body: { code: 'platform_role.target_ineligible', message: 'refused' } }]);

        await expect(
            api.updateRoles(STAFF_USER_ID, {
                current_password: 'my own pass phrase',
                revision: 'a'.repeat(64),
                changes: { content_author: true },
            }),
        ).rejects.toMatchObject({ status: 422, code: 'platform_role.target_ineligible' });
    });
});
