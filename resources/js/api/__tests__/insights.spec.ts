import { describe, expect, it, vi } from 'vitest';

import { ASSESSMENT_ASSIGNMENT_ID, rosterEnrollmentId } from '@/test-utils/assessments';
import {
    GUARDIAN_STUDENT_ID,
    makeAssessmentOversightRow,
    makeClassInsights,
    makeGuardianWeeklySummary,
    makeInstituteLearningOverview,
    makeStudentInsight,
} from '@/test-utils/insights';

import { createApiClient } from '../client';
import { ApiError } from '../errors';
import { createInsightsApi } from '../insights';

interface Reply {
    status: number;
    body?: unknown;
}

const INSTITUTE = '01JABCDEFGHJKMNPQRSTVWXYZ1';
const TEACH = `/api/v1/institutes/${INSTITUTE}/my-classes/${ASSESSMENT_ASSIGNMENT_ID}`;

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

    return { api: createInsightsApi(client), calls };
}

const ok = (data: unknown): Reply => ({ status: 200, body: { data } });
const route = (call: { url: string; init: RequestInit }) => [call.init.method, call.url];

describe('insights API', () => {
    it('reads the class and child insights, the learning overview and the weekly summary and unwraps the data', async () => {
        const classInsights = makeClassInsights();
        const child = makeStudentInsight();
        const overview = makeInstituteLearningOverview();
        const weekly = makeGuardianWeeklySummary();
        const { api, calls } = setup([ok(classInsights), ok(child), ok(overview), ok(weekly), ok(weekly), ok(weekly)]);
        const enrollment = rosterEnrollmentId(1);

        expect(await api.classInsights(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID)).toEqual(classInsights);
        expect(await api.studentInsight(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, enrollment)).toEqual(child);
        expect(await api.learningOverview(INSTITUTE)).toEqual(overview);
        expect(await api.weeklySummary(GUARDIAN_STUDENT_ID)).toEqual(weekly);
        await api.weeklySummary(GUARDIAN_STUDENT_ID, null);
        await api.weeklySummary(GUARDIAN_STUDENT_ID, '2026-09-26');

        expect(calls.map(route)).toEqual([
            ['GET', `${TEACH}/insights`],
            ['GET', `${TEACH}/insights/students/${enrollment}`],
            ['GET', `/api/v1/institutes/${INSTITUTE}/oversight/learning`],
            ['GET', `/api/v1/guardian/children/${GUARDIAN_STUDENT_ID}/weekly-summary`],
            ['GET', `/api/v1/guardian/children/${GUARDIAN_STUDENT_ID}/weekly-summary`],
            ['GET', `/api/v1/guardian/children/${GUARDIAN_STUDENT_ID}/weekly-summary?week=2026-09-26`],
        ]);
        for (const call of calls) {
            expect(call.init.body).toBeUndefined();
        }
    });

    it('returns the check oversight page whole, with its meta, and sends only the page keys', async () => {
        const page = {
            data: [makeAssessmentOversightRow()],
            meta: { current_page: 2, last_page: 2, per_page: 10, total: 11, from: 11, to: 11 },
            min_group_size: 5,
        };
        const { api, calls } = setup([
            { status: 200, body: page },
            { status: 200, body: page },
        ]);

        expect(await api.assessmentOversight(INSTITUTE, {})).toEqual(page);
        await api.assessmentOversight(INSTITUTE, { page: 2, per_page: 10 });

        expect(calls.map(route)).toEqual([
            ['GET', `/api/v1/institutes/${INSTITUTE}/oversight/assessments`],
            ['GET', `/api/v1/institutes/${INSTITUTE}/oversight/assessments?page=2&per_page=10`],
        ]);
    });

    it('passes the abort signal through', async () => {
        const { api, calls } = setup([ok(makeClassInsights())]);
        const controller = new AbortController();

        await api.classInsights(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, controller.signal);

        expect(calls[0]!.init.signal).toBe(controller.signal);
    });

    it('turns a refusal into an ApiError with its code', async () => {
        const { api } = setup([
            { status: 422, body: { code: 'validation.failed', message: '…', errors: { week: ['…'] } } },
        ]);

        const failure = await api.weeklySummary(GUARDIAN_STUDENT_ID, '2026-01-03').catch((error: unknown) => error);

        expect(failure).toBeInstanceOf(ApiError);
        expect((failure as ApiError).code).toBe('validation.failed');
    });
});
