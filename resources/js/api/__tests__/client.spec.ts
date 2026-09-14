import { describe, expect, it, vi } from 'vitest';

import { createApiClient, readCookie } from '../client';
import { ApiError, CLIENT_ERROR_CODES } from '../errors';

function jsonResponse(status: number, body: unknown): Response {
    return new Response(body === null ? null : JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json' },
    });
}

function clientWith(fetchMock: ReturnType<typeof vi.fn>, cookie = '', locale = 'bn') {
    return createApiClient({
        baseUrl: '/api/v1/',
        getLocale: () => locale,
        fetch: fetchMock as unknown as typeof fetch,
        cookieSource: { cookie },
    });
}

function lastCall(fetchMock: ReturnType<typeof vi.fn>): [string, RequestInit] {
    return fetchMock.mock.calls.at(-1) as [string, RequestInit];
}

describe('createApiClient', () => {
    it('sends JSON, language and same-origin credentials', async () => {
        const fetchMock = vi.fn().mockResolvedValue(jsonResponse(200, { data: { ok: true } }));

        const result = await clientWith(fetchMock, '', 'en').get('/meta', { query: { page: 2, empty: undefined } });

        const [url, init] = lastCall(fetchMock);
        expect(result).toEqual({ data: { ok: true } });
        expect(url).toBe('/api/v1/meta?page=2');
        expect(init.credentials).toBe('same-origin');
        expect(init.headers).toMatchObject({ Accept: 'application/json', 'Accept-Language': 'en' });
    });

    it('reads the locale at request time', async () => {
        const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse(200, {})));
        let locale = 'bn';
        const client = createApiClient({
            baseUrl: '/api/v1',
            getLocale: () => locale,
            fetch: fetchMock as unknown as typeof fetch,
            cookieSource: { cookie: '' },
        });

        await client.get('meta');
        locale = 'en';
        await client.get('meta');

        expect((fetchMock.mock.calls[0]?.[1] as RequestInit).headers).toMatchObject({ 'Accept-Language': 'bn' });
        expect((fetchMock.mock.calls[1]?.[1] as RequestInit).headers).toMatchObject({ 'Accept-Language': 'en' });
    });

    it('sends the decoded XSRF token and a JSON body on state-changing requests only', async () => {
        const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse(200, {})));
        const client = clientWith(fetchMock, 'other=1; XSRF-TOKEN=abc%3D%3D; last=2');

        await client.post('items', { body: { name: 'রুমি' } });
        const [, postInit] = lastCall(fetchMock);
        expect(postInit.headers).toMatchObject({ 'X-XSRF-TOKEN': 'abc==', 'Content-Type': 'application/json' });
        expect(postInit.body).toBe(JSON.stringify({ name: 'রুমি' }));

        await client.get('items');
        const [, getInit] = lastCall(fetchMock);
        expect(getInit.headers).not.toHaveProperty('X-XSRF-TOKEN');
    });

    it('returns null for empty successful responses', async () => {
        const fetchMock = vi.fn().mockResolvedValue(new Response(null, { status: 204 }));

        await expect(clientWith(fetchMock).delete('items/1')).resolves.toBeNull();
    });

    it('maps the error envelope to ApiError, keeping the stable code', async () => {
        const fetchMock = vi.fn().mockResolvedValue(
            jsonResponse(422, {
                message: 'দেওয়া তথ্যে ভুল আছে।',
                code: 'validation.failed',
                errors: { name: ['নাম দিতে হবে।'] },
            }),
        );

        const error = await clientWith(fetchMock)
            .post('items', { body: {} })
            .catch((caught: unknown) => caught);

        expect(error).toBeInstanceOf(ApiError);
        expect(error).toMatchObject({
            status: 422,
            code: 'validation.failed',
            message: 'দেওয়া তথ্যে ভুল আছে।',
            fieldErrors: { name: ['নাম দিতে হবে।'] },
        });
    });

    it('flags responses without a usable envelope', async () => {
        const fetchMock = vi.fn().mockResolvedValue(new Response('<html>502</html>', { status: 502 }));

        await expect(clientWith(fetchMock).get('meta')).rejects.toMatchObject({
            status: 502,
            code: CLIENT_ERROR_CODES.unexpectedResponse,
        });
    });

    it('reports network failures as client.network_error', async () => {
        const fetchMock = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'));

        const error = await clientWith(fetchMock)
            .get('meta')
            .catch((caught: unknown) => caught);

        expect(error).toBeInstanceOf(ApiError);
        expect((error as ApiError).isNetworkError).toBe(true);
        expect((error as ApiError).status).toBe(0);
    });

    it('lets aborts propagate unchanged', async () => {
        const abort = new DOMException('The operation was aborted.', 'AbortError');
        const fetchMock = vi.fn().mockRejectedValue(abort);

        await expect(clientWith(fetchMock).get('meta')).rejects.toBe(abort);
    });

    it('requests the Sanctum CSRF cookie', async () => {
        const fetchMock = vi.fn().mockResolvedValue(new Response(null, { status: 204 }));

        await clientWith(fetchMock).ensureCsrfCookie();

        const [url, init] = lastCall(fetchMock);
        expect(url).toBe('/sanctum/csrf-cookie');
        expect(init.credentials).toBe('same-origin');
    });
});

describe('readCookie', () => {
    it('finds a cookie among others and decodes it', () => {
        expect(readCookie({ cookie: 'a=1; XSRF-TOKEN=x%2By; b=2' }, 'XSRF-TOKEN')).toBe('x+y');
        expect(readCookie({ cookie: 'a=1' }, 'XSRF-TOKEN')).toBeNull();
    });
});
