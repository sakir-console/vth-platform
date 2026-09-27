import { describe, expect, it, vi } from 'vitest';

import { makeDelivery } from '@/test-utils/library';
import {
    CONTENT_ID,
    CONTENT_VERSION_ID,
    makeContentRow,
    makeContentVersion,
    makeMediaAsset,
    paginated,
} from '@/test-utils/content';

import { createApiClient } from '../client';
import { type ContentDocumentInput, createContentApi } from '../content';

interface Reply {
    status: number;
    body?: unknown;
}

const CURRICULUM = '01JKCVRR000000000000000001';
const TOPIC = '01JKTPC0000000000000000001';

function setup(replies: Reply[] = []) {
    const calls: { url: string; init: RequestInit }[] = [];
    const fetch = vi.fn(async (url: RequestInfo | URL, init?: RequestInit) => {
        calls.push({ url: String(url), init: init ?? {} });
        const reply = replies.shift() ?? { status: 200, body: { data: makeContentVersion() } };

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

    return { api: createContentApi(client), calls };
}

const body = (call: { init: RequestInit }) => JSON.parse(String(call.init.body)) as unknown;
const versionPath = `/api/v1/admin/content-versions/${CONTENT_VERSION_ID}`;

describe('content API', () => {
    it('lists contents with only the filters given', async () => {
        const page = paginated([makeContentRow()]);
        const { api, calls } = setup([
            { status: 200, body: page },
            { status: 200, body: page },
        ]);

        expect(await api.contents()).toEqual(page);
        await api.contents({ status: 'in_review', sort: 'submitted', q: undefined, page: 2 });

        expect(calls[0]!.url).toBe('/api/v1/admin/contents');
        expect(calls[1]!.url).toBe('/api/v1/admin/contents?status=in_review&sort=submitted&page=2');
    });

    it('creates a content and a new version of it', async () => {
        const { api, calls } = setup([
            { status: 201, body: { data: makeContentVersion() } },
            { status: 201, body: { data: makeContentVersion() } },
            { status: 201, body: { data: makeContentVersion() } },
        ]);
        const input = {
            curriculum_id: CURRICULUM,
            kind: 'lesson' as const,
            anchor: 'topic' as const,
            curriculum_topic_id: TOPIC,
            curriculum_exercise_id: null,
            learning_concept_ids: [],
            title: { bn: 'পরীক্ষামূলক পাঠ', en: null },
        };

        await api.createContent(input);
        await api.createVersion(CONTENT_ID);
        await api.createVersion(CONTENT_ID, { curriculum_topic_id: TOPIC });

        expect(calls.map((call) => [call.init.method, call.url])).toEqual([
            ['POST', '/api/v1/admin/contents'],
            ['POST', `/api/v1/admin/contents/${CONTENT_ID}/versions`],
            ['POST', `/api/v1/admin/contents/${CONTENT_ID}/versions`],
        ]);
        expect(body(calls[0]!)).toEqual(input);
        expect(body(calls[1]!)).toEqual({ curriculum_topic_id: null });
        expect(body(calls[2]!)).toEqual({ curriculum_topic_id: TOPIC });
        expect((calls[0]!.init.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('token-value');
    });

    it('reads a version and saves its document with PUT', async () => {
        const detail = makeContentVersion();
        const { api, calls } = setup([
            { status: 200, body: { data: detail } },
            { status: 200, body: { data: detail } },
        ]);
        const input: ContentDocumentInput = {
            version: 3,
            title: { bn: 'পাঠ', en: null },
            summary: { bn: null, en: null },
            curriculum_topic_id: TOPIC,
            curriculum_exercise_id: null,
            learning_concept_ids: [],
            page_start: null,
            page_end: null,
            estimated_minutes: null,
            variants: {
                primary: [
                    {
                        id: null,
                        type: 'callout',
                        settings: { tone: 'tip' },
                        image_media_id: null,
                        translations: { bn: { text: 'মনে রাখো' }, en: null },
                    },
                ],
                simpler_words: [],
                drawing: [],
                real_life: [],
                small_steps: [],
            },
        };

        expect(await api.version(CONTENT_VERSION_ID)).toEqual(detail);
        await api.saveDocument(CONTENT_VERSION_ID, input);

        expect(calls[0]!.url).toBe(versionPath);
        expect(calls[1]!.init.method).toBe('PUT');
        expect(calls[1]!.url).toBe(`${versionPath}/document`);
        expect(body(calls[1]!)).toEqual(input);
    });

    it('sends every transition pinned to the version', async () => {
        const { api, calls } = setup();

        await api.submit(CONTENT_VERSION_ID, 3);
        await api.requestChanges(CONTENT_VERSION_ID, 4, 'ছবির বিকল্প লেখা যোগ করুন।');
        await api.publish(CONTENT_VERSION_ID, 5);
        await api.withdraw(CONTENT_VERSION_ID, 6, 'ভুল তথ্য পাওয়া গেছে।');
        await api.discard(CONTENT_VERSION_ID, 7, null);
        await api.discard(CONTENT_VERSION_ID, 8, 'আর দরকার নেই এমন খসড়া।');

        expect(calls.map((call) => call.url)).toEqual([
            `${versionPath}/submit`,
            `${versionPath}/request-changes`,
            `${versionPath}/publish`,
            `${versionPath}/withdraw`,
            `${versionPath}/discard`,
            `${versionPath}/discard`,
        ]);
        expect(calls.map(body)).toEqual([
            { version: 3 },
            { version: 4, message: 'ছবির বিকল্প লেখা যোগ করুন।' },
            { version: 5 },
            { version: 6, reason: 'ভুল তথ্য পাওয়া গেছে।' },
            { version: 7 },
            { version: 8, reason: 'আর দরকার নেই এমন খসড়া।' },
        ]);
    });

    it('reads the events and the preview in a chosen language', async () => {
        const delivery = makeDelivery();
        const { api, calls } = setup([
            { status: 200, body: paginated([]) },
            { status: 200, body: { data: delivery } },
            { status: 200, body: { data: delivery } },
        ]);

        await api.events(CONTENT_VERSION_ID, { page: 2 });
        expect(await api.preview(CONTENT_VERSION_ID, 'en')).toEqual(delivery);
        await api.preview(CONTENT_VERSION_ID);

        expect(calls.map((call) => call.url)).toEqual([
            `${versionPath}/events?page=2`,
            `${versionPath}/preview?locale=en`,
            `${versionPath}/preview`,
        ]);
    });

    it('lists media and uploads a file with its label as multipart', async () => {
        const asset = makeMediaAsset();
        const { api, calls } = setup([
            { status: 200, body: paginated([asset]) },
            { status: 201, body: { data: asset } },
        ]);
        const file = new File([new Uint8Array([1, 2, 3])], 'apples.png', { type: 'image/png' });

        await api.media({ kind: 'image', q: 'আপেল' });
        expect(await api.uploadMedia(file, 'পরীক্ষার ছবি')).toEqual(asset);

        expect(calls[0]!.url).toBe(`/api/v1/admin/media?kind=image&q=${encodeURIComponent('আপেল')}`);
        expect(calls[1]!.init.method).toBe('POST');
        expect(calls[1]!.url).toBe('/api/v1/admin/media');
        const form = calls[1]!.init.body as FormData;
        expect(form).toBeInstanceOf(FormData);
        expect((form.get('file') as File).name).toBe('apples.png');
        expect(form.get('label')).toBe('পরীক্ষার ছবি');
        // The browser sets the multipart boundary; the client never sends a JSON content type.
        expect((calls[1]!.init.headers as Record<string, string>)['Content-Type']).toBeUndefined();
    });

    it('rejects with the API error code', async () => {
        const { api } = setup([
            {
                status: 422,
                body: {
                    code: 'media.unavailable',
                    message: 'x',
                    media_id: 'm',
                    field: 'variants.primary.0.image_media_id',
                },
            },
        ]);

        await expect(api.saveDocument(CONTENT_VERSION_ID, {} as ContentDocumentInput)).rejects.toMatchObject({
            code: 'media.unavailable',
            status: 422,
        });
    });
});
