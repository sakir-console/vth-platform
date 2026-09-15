import { describe, expect, it, vi } from 'vitest';

import { createAuthApi } from '../auth';
import { createApiClient } from '../client';

function jsonResponse(status: number, body: unknown = null): Response {
    return new Response(body === null ? '' : JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

function setup(responses: Response[]) {
    const fetch = vi.fn();
    responses.forEach((response) => fetch.mockResolvedValueOnce(response));

    const client = createApiClient({
        baseUrl: '/api/v1',
        getLocale: () => 'bn',
        fetch,
        cookieSource: { cookie: 'XSRF-TOKEN=abc%3D' },
    });

    return { fetch, auth: createAuthApi(client) };
}

describe('auth API', () => {
    it('gets the CSRF cookie, then posts the identifier with the format hint only', async () => {
        const { fetch, auth } = setup([new Response(null, { status: 204 }), new Response(null, { status: 204 })]);

        await auth.startSession('01712345678', 'a long pass phrase', 'phone');

        expect(fetch.mock.calls[0]?.[0]).toBe('/sanctum/csrf-cookie');
        expect(fetch.mock.calls[1]?.[0]).toBe('/api/v1/auth/session');

        const init = fetch.mock.calls[1]?.[1] as RequestInit;
        expect(JSON.parse(String(init.body))).toEqual({
            identifier: '01712345678',
            password: 'a long pass phrase',
            login_mode: 'phone',
        });
        expect(init.credentials).toBe('same-origin');
        expect((init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('abc=');
    });

    it('refreshes the CSRF cookie and retries once after a 419', async () => {
        const { fetch, auth } = setup([
            jsonResponse(419, { message: '', code: 'auth.csrf_token_mismatch' }),
            new Response(null, { status: 204 }),
            new Response(null, { status: 204 }),
        ]);

        await auth.endSession();

        expect(fetch.mock.calls.map((call) => call[0])).toEqual([
            '/api/v1/auth/session',
            '/sanctum/csrf-cookie',
            '/api/v1/auth/session',
        ]);
    });

    it('does not retry a second 419', async () => {
        const mismatch = () => jsonResponse(419, { message: '', code: 'auth.csrf_token_mismatch' });
        const { fetch, auth } = setup([mismatch(), new Response(null, { status: 204 }), mismatch()]);

        await expect(auth.endSession()).rejects.toMatchObject({ status: 419 });
        expect(fetch).toHaveBeenCalledTimes(3);
    });

    it('keeps machine-readable error details such as retry_after', async () => {
        const { auth } = setup([
            new Response(null, { status: 204 }),
            jsonResponse(429, { message: 'x', code: 'auth.too_many_attempts', retry_after: 42 }),
        ]);

        await expect(auth.startSession('stest0001', 'wrong password', 'username')).rejects.toMatchObject({
            code: 'auth.too_many_attempts',
            details: { retry_after: 42 },
        });
    });
});
