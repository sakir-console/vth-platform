import { describe, expect, it, vi } from 'vitest';

import { makeDelivery, makeLibraryRow, makeLibrarySubject } from '@/test-utils/library';

import { createApiClient } from '../client';
import { ApiError } from '../errors';
import { createLibraryApi } from '../library';

interface Reply {
    status: number;
    body?: unknown;
}

const INSTITUTE = '01JABCDEFGHJKMNPQRSTVWXYZ1';
const CLASS_SUBJECT = '01JKCSVBJ00000000000000001';
const ASSIGNMENT = '01JKASGN000000000000000001';
const CONTENT = '01JKCNTNT00000000000000001';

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

    return { api: createLibraryApi(client), calls };
}

describe('library API', () => {
    it('lists the institute class subjects and unwraps the data', async () => {
        const rows = [makeLibraryRow()];
        const { api, calls } = setup([{ status: 200, body: { data: rows } }]);

        expect(await api.librarySubjects(INSTITUTE)).toEqual(rows);
        expect(calls[0]!.url).toBe(`/api/v1/institutes/${INSTITUTE}/content-library`);
        expect(calls[0]!.init.method).toBe('GET');
    });

    it('reads a class subject, sending the textbook page only when one is searched', async () => {
        const subject = makeLibrarySubject();
        const { api, calls } = setup([
            { status: 200, body: { data: subject } },
            { status: 200, body: { data: subject } },
        ]);

        expect(await api.librarySubject(INSTITUTE, CLASS_SUBJECT)).toEqual(subject);
        await api.librarySubject(INSTITUTE, CLASS_SUBJECT, 28);

        expect(calls[0]!.url).toBe(`/api/v1/institutes/${INSTITUTE}/content-library/class-subjects/${CLASS_SUBJECT}`);
        expect(calls[1]!.url).toBe(
            `/api/v1/institutes/${INSTITUTE}/content-library/class-subjects/${CLASS_SUBJECT}?textbook_page=28`,
        );
    });

    it('reads library and instructor lessons and the instructor curriculum', async () => {
        const delivery = makeDelivery();
        const { api, calls } = setup([
            { status: 200, body: { data: delivery } },
            { status: 200, body: { data: makeLibrarySubject() } },
            { status: 200, body: { data: delivery } },
        ]);

        expect(await api.libraryLesson(INSTITUTE, CLASS_SUBJECT, CONTENT)).toEqual(delivery);
        await api.myClassCurriculum(INSTITUTE, ASSIGNMENT, 26);
        await api.myClassLesson(INSTITUTE, ASSIGNMENT, CONTENT);

        expect(calls.map((call) => call.url)).toEqual([
            `/api/v1/institutes/${INSTITUTE}/content-library/class-subjects/${CLASS_SUBJECT}/lessons/${CONTENT}`,
            `/api/v1/institutes/${INSTITUTE}/my-classes/${ASSIGNMENT}/curriculum?textbook_page=26`,
            `/api/v1/institutes/${INSTITUTE}/my-classes/${ASSIGNMENT}/lessons/${CONTENT}`,
        ]);
    });

    it('turns a refusal into an ApiError with its code and details', async () => {
        const { api } = setup([
            {
                status: 403,
                body: { code: 'institute.feature_disabled', message: 'বন্ধ', feature: 'content_library' },
            },
        ]);

        const failure = await api.librarySubjects(INSTITUTE).catch((error: unknown) => error);

        expect(failure).toBeInstanceOf(ApiError);
        expect((failure as ApiError).code).toBe('institute.feature_disabled');
        expect((failure as ApiError).details.feature).toBe('content_library');
    });
});
