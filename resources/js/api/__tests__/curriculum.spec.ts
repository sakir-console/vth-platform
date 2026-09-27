import { describe, expect, it, vi } from 'vitest';

import { makeCurriculumDetail, makeOffering, makeVersionDetail } from '@/test-utils/curriculum';

import { createApiClient } from '../client';
import { createCurriculumApi, type CurriculumDocumentInput } from '../curriculum';

interface Reply {
    status: number;
    body?: unknown;
}

const CURRICULUM = '01JKCVRR000000000000000001';
const VERSION = '01JKCVRRV00000000000000001';
const LEVEL = '01JKGRADE00000000000000001';
const SUBJECT = '01JKMATH000000000000000001';

function setup(replies: Reply[] = []) {
    const calls: { url: string; init: RequestInit }[] = [];
    const fetch = vi.fn(async (url: RequestInfo | URL, init?: RequestInit) => {
        calls.push({ url: String(url), init: init ?? {} });
        const reply = replies.shift() ?? { status: 200, body: { data: makeVersionDetail() } };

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

    return { api: createCurriculumApi(client), calls };
}

const body = (call: { init: RequestInit }) => JSON.parse(String(call.init.body)) as unknown;

describe('curriculum API', () => {
    it('lists offerings and reads a curriculum', async () => {
        const offerings = [makeOffering()];
        const detail = makeCurriculumDetail();
        const { api, calls } = setup([
            { status: 200, body: { data: offerings } },
            { status: 200, body: { data: detail } },
        ]);

        expect(await api.offerings()).toEqual(offerings);
        expect(await api.curriculum(CURRICULUM)).toEqual(detail);
        expect(calls.map((call) => [call.init.method, call.url])).toEqual([
            ['GET', '/api/v1/admin/curricula'],
            ['GET', `/api/v1/admin/curricula/${CURRICULUM}`],
        ]);
    });

    it('starts a curriculum for an offering and a new version of it', async () => {
        const { api, calls } = setup([{ status: 201, body: { data: makeCurriculumDetail() } }]);

        await api.createCurriculum(LEVEL, SUBJECT);
        await api.createVersion(CURRICULUM, {
            textbook_edition: 'পরীক্ষা-১',
            textbook_title: { bn: 'পরীক্ষামূলক গণিত', en: null },
            section_term: null,
        });

        expect(calls[0]!.init.method).toBe('POST');
        expect(calls[0]!.url).toBe('/api/v1/admin/curricula');
        expect(body(calls[0]!)).toEqual({ academic_level_id: LEVEL, subject_id: SUBJECT });
        expect((calls[0]!.init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('token-value');
        expect(calls[1]!.url).toBe(`/api/v1/admin/curricula/${CURRICULUM}/versions`);
        expect(body(calls[1]!)).toEqual({
            textbook_edition: 'পরীক্ষা-১',
            textbook_title: { bn: 'পরীক্ষামূলক গণিত', en: null },
            section_term: null,
        });
    });

    it('saves the whole document with PUT, pinned to its version', async () => {
        const { api, calls } = setup();
        const input: CurriculumDocumentInput = {
            version: 3,
            textbook_edition: 'পরীক্ষা-১',
            section_term: 'chapter',
            page_count: null,
            textbook_title: { bn: 'পরীক্ষামূলক গণিত', en: null },
            chapters: [],
            concepts: [],
            prerequisites: [],
        };

        await api.saveDocument(VERSION, input);

        expect(calls[0]!.init.method).toBe('PUT');
        expect(calls[0]!.url).toBe(`/api/v1/admin/curriculum-versions/${VERSION}/document`);
        expect(body(calls[0]!)).toEqual(input);
    });

    it('sends each transition with its version and only the fields it takes', async () => {
        const { api, calls } = setup();

        await api.submit(VERSION, 3);
        await api.requestChanges(VERSION, 4, 'পৃষ্ঠা সংখ্যা ঠিক করুন');
        await api.publish(VERSION, 5);
        await api.discard(VERSION, 6, null);
        await api.discard(VERSION, 7, 'একই সংস্করণ দুবার শুরু হয়েছে');

        expect(
            calls.map((call) => [
                call.init.method,
                call.url.replace(`/api/v1/admin/curriculum-versions/${VERSION}/`, ''),
                body(call),
            ]),
        ).toEqual([
            ['POST', 'submit', { version: 3 }],
            ['POST', 'request-changes', { version: 4, message: 'পৃষ্ঠা সংখ্যা ঠিক করুন' }],
            ['POST', 'publish', { version: 5 }],
            ['POST', 'discard', { version: 6 }],
            ['POST', 'discard', { version: 7, reason: 'একই সংস্করণ দুবার শুরু হয়েছে' }],
        ]);
    });

    it('reads a version, its events, the concept registry and the coverage', async () => {
        const page = { data: [], meta: { current_page: 2, last_page: 2, per_page: 20, total: 21, from: 21, to: 21 } };
        const { api, calls } = setup([
            { status: 200, body: { data: makeVersionDetail() } },
            { status: 200, body: page },
            { status: 200, body: page },
            { status: 200, body: { data: { topics: [] } } },
        ]);

        await api.version(VERSION);
        expect(await api.events(VERSION, { page: 2 })).toEqual(page);
        await api.learningConcepts({ subject_id: SUBJECT, q: 'test' });
        await api.coverage(CURRICULUM);

        expect(calls.map((call) => call.url)).toEqual([
            `/api/v1/admin/curriculum-versions/${VERSION}`,
            `/api/v1/admin/curriculum-versions/${VERSION}/events?page=2`,
            `/api/v1/admin/learning-concepts?subject_id=${SUBJECT}&q=test`,
            `/api/v1/admin/curricula/${CURRICULUM}/coverage`,
        ]);
    });
});
