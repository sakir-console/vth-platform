import { describe, expect, it, vi } from 'vitest';

import { createApiClient } from '../client';
import { createInstituteApi } from '../institutes';

interface Reply {
    status: number;
    body?: unknown;
}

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

    return { api: createInstituteApi(client), calls };
}

describe('institute API', () => {
    it('registers after obtaining the CSRF cookie and returns the created draft', async () => {
        const { api, calls } = setup([
            { status: 204 },
            { status: 201, body: { data: { application: { id: 'a1' }, session_started: true } } },
        ]);

        const result = await api.register({
            display_name: 'রহিমা',
            phone: '01711223344',
            email: null,
            password: 'a long pass phrase',
            password_confirmation: 'a long pass phrase',
            locale: 'bn',
        });

        expect(calls.map((call) => call.url)).toEqual([
            '/sanctum/csrf-cookie',
            '/api/v1/institute-applications/registrations',
        ]);
        expect(JSON.parse(String(calls[1]!.init.body))).toMatchObject({ phone: '01711223344', locale: 'bn' });
        expect(result.session_started).toBe(true);
    });

    it('uploads documents as multipart form data with the XSRF token', async () => {
        const { api, calls } = setup([{ status: 201, body: { data: { id: 'd1' } } }]);
        const file = new File(['%PDF-1.4'], 'letter.pdf', { type: 'application/pdf' });

        await api.uploadDocument('a1', file);

        const { init } = calls[0]!;
        const headers = init.headers as Record<string, string>;

        expect(calls[0]!.url).toBe('/api/v1/institute-applications/a1/documents');
        expect(init.body).toBeInstanceOf(FormData);
        expect((init.body as FormData).get('file')).toBeInstanceOf(File);
        expect(headers['Content-Type']).toBeUndefined();
        expect(headers['X-XSRF-TOKEN']).toBe('token-value');
    });

    it('pins updates and decisions to the version that was read', async () => {
        const { api, calls } = setup([
            { status: 200, body: { data: {} } },
            { status: 200, body: { data: { application: {}, institute: {} } } },
        ]);

        await api.updateApplication('a1', 4, { head_name: 'নাসরিন' });
        await api.approve('a1', 5, null, 'checked');

        expect(calls[0]!.init.method).toBe('PATCH');
        expect(JSON.parse(String(calls[0]!.init.body))).toEqual({ head_name: 'নাসরিন', version: 4 });
        expect(JSON.parse(String(calls[1]!.init.body))).toEqual({
            version: 5,
            applicant_note: null,
            internal_note: 'checked',
        });
    });

    it('sends review filters as query parameters and leaves empty ones out', async () => {
        const { api, calls } = setup([{ status: 200, body: { data: [], meta: {} } }]);

        await api.reviewQueue({ status: 'under_review', q: undefined, division: 'dhaka', page: 2 });

        expect(calls[0]!.url).toBe('/api/v1/admin/institute-applications?status=under_review&division=dhaka&page=2');
    });

    it('addresses institute data through the institute in the path only', async () => {
        const { api, calls } = setup([{ status: 200, body: { data: {} } }]);

        await api.completeSetup('i1');

        expect(calls[0]!.url).toBe('/api/v1/institutes/i1/setup/complete');
        expect(calls[0]!.init.body).toBeUndefined();
    });

    it('refreshes the CSRF cookie and retries once after a 419', async () => {
        const { api, calls } = setup([
            { status: 419, body: { message: '', code: 'auth.csrf_token_mismatch' } },
            { status: 204 },
            { status: 200, body: { data: {} } },
        ]);

        await api.submitApplication('a1', 2, null);

        expect(calls.map((call) => call.url)).toEqual([
            '/api/v1/institute-applications/a1/submit',
            '/sanctum/csrf-cookie',
            '/api/v1/institute-applications/a1/submit',
        ]);
    });

    it('builds private document download addresses under the API', () => {
        const { api } = setup();

        expect(api.documentUrl('a1', 'd1')).toBe('/api/v1/institute-applications/a1/documents/d1/download');
        expect(api.reviewerDocumentUrl('a1', 'd1')).toBe(
            '/api/v1/admin/institute-applications/a1/documents/d1/download',
        );
    });
});
