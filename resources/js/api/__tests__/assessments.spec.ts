import { describe, expect, it, vi } from 'vitest';

import {
    ASSESSMENT_ASSIGNMENT_ID,
    ASSESSMENT_ID,
    assessmentItemId,
    makeAssessmentCreateInput,
    makeAssessmentResults,
    makeAssessmentSaveInput,
    makeAttemptAnswerResult,
    makeBankPage,
    makeEndedAssessmentView,
    makePaperSheet,
    makePaperSheetInput,
    makePaperSheetRoster,
    makePracticeSheet,
    makePrintableAssessment,
    makeStudentAssessments,
    makeStudentAssessmentView,
    makeTeacherAssessment,
    makeTeacherAssessmentRow,
    rosterEnrollmentId,
} from '@/test-utils/assessments';
import { MISCONCEPTION_ID } from '@/test-utils/learning';
import { CONCEPT_ID, TOPIC_ID } from '@/test-utils/library';

import { createAssessmentsApi } from '../assessments';
import { createApiClient } from '../client';
import { ApiError } from '../errors';

interface Reply {
    status: number;
    body?: unknown;
}

const INSTITUTE = '01JABCDEFGHJKMNPQRSTVWXYZ1';
const KEY = '5f0c5c1e-4d7a-4b8e-9d6b-0a1b2c3d4e5f';
const TEACH = `/api/v1/institutes/${INSTITUTE}/my-classes/${ASSESSMENT_ASSIGNMENT_ID}`;
const CHECK = `${TEACH}/assessments/${ASSESSMENT_ID}`;
const MINE = `/api/v1/institutes/${INSTITUTE}/my-assessments`;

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

    return { api: createAssessmentsApi(client), calls };
}

const body = (call: { init: RequestInit }) => JSON.parse(String(call.init.body)) as Record<string, unknown>;
const ok = (data: unknown): Reply => ({ status: 200, body: { data } });
const route = (call: { url: string; init: RequestInit }) => [call.init.method, call.url];

describe('class checks API — teacher', () => {
    it('reads the practice sheet, a check, its results, the paper roster, a sheet and both prints', async () => {
        const sheet = makePracticeSheet();
        const check = makeTeacherAssessment();
        const results = makeAssessmentResults();
        const roster = makePaperSheetRoster();
        const paper = makePaperSheet();
        const questions = makePrintableAssessment();
        const key = makePrintableAssessment({ copy: 'key' });
        const { api, calls } = setup([
            ok(sheet),
            ok(check),
            ok(results),
            ok(roster),
            ok(paper),
            ok(questions),
            ok(key),
        ]);
        const enrollment = rosterEnrollmentId(2);

        expect(await api.practiceSheet(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, MISCONCEPTION_ID)).toEqual(sheet);
        expect(await api.show(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID)).toEqual(check);
        expect(await api.results(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID)).toEqual(results);
        expect(await api.paperSheets(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID)).toEqual(roster);
        expect(await api.paperSheet(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, enrollment)).toEqual(paper);
        expect(await api.print(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, 'questions')).toEqual(questions);
        expect(await api.print(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, 'key')).toEqual(key);

        expect(calls.map(route)).toEqual([
            ['GET', `${TEACH}/misconceptions/${MISCONCEPTION_ID}/practice-sheet`],
            ['GET', CHECK],
            ['GET', `${CHECK}/results`],
            ['GET', `${CHECK}/paper-sheets`],
            ['GET', `${CHECK}/paper-sheets/${enrollment}`],
            ['GET', `${CHECK}/print?copy=questions`],
            ['GET', `${CHECK}/print?copy=key`],
        ]);
        for (const call of calls) {
            expect(call.init.body).toBeUndefined();
        }
    });

    it('sends paper_only=1 only when the filter is on, and returns the bank page whole', async () => {
        const page = makeBankPage();
        const { api, calls } = setup([
            { status: 200, body: page },
            { status: 200, body: page },
            { status: 200, body: page },
        ]);

        expect(await api.bank(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, { paper_only: true })).toEqual(page);
        await api.bank(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, { paper_only: false });
        await api.bank(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, {
            topic_lineage_id: TOPIC_ID,
            learning_concept_id: CONCEPT_ID,
            learning_misconception_id: MISCONCEPTION_ID,
            type: 'number',
            page: 2,
            per_page: 10,
        });

        expect(calls.map((call) => call.url)).toEqual([
            `${TEACH}/question-bank?paper_only=1`,
            `${TEACH}/question-bank`,
            `${TEACH}/question-bank?topic_lineage_id=${TOPIC_ID}&learning_concept_id=${CONCEPT_ID}` +
                `&learning_misconception_id=${MISCONCEPTION_ID}&type=number&page=2&per_page=10`,
        ]);
    });

    it('lists the teacher’s checks with the status filter and returns the page with its meta', async () => {
        const page = {
            data: [makeTeacherAssessmentRow()],
            meta: { current_page: 1, last_page: 1, per_page: 20, total: 1, from: 1, to: 1 },
        };
        const { api, calls } = setup([
            { status: 200, body: page },
            { status: 200, body: page },
        ]);

        expect(await api.list(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, {})).toEqual(page);
        await api.list(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, { status: 'draft', page: 2, per_page: 5 });

        expect(calls.map(route)).toEqual([
            ['GET', `${TEACH}/assessments`],
            ['GET', `${TEACH}/assessments?status=draft&page=2&per_page=5`],
        ]);
    });

    it('posts and puts every teacher write to its path with its body and the XSRF token', async () => {
        const check = makeTeacherAssessment();
        const paper = makePaperSheet({ status: 'entered', version: 1 });
        const { api, calls } = setup([
            { status: 201, body: { data: check } },
            ok(check),
            ok(check),
            ok(check),
            ok(check),
            ok(paper),
            ok(paper),
        ]);
        const enrollment = rosterEnrollmentId(2);
        const create = makeAssessmentCreateInput();
        const save = makeAssessmentSaveInput();
        const marks = makePaperSheetInput();

        expect(await api.create(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, create)).toEqual(check);
        await api.save(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, save);
        await api.publish(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, { version: 2 });
        await api.close(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, { version: 3 });
        await api.cancel(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, { version: 4 });
        expect(await api.savePaperSheet(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, enrollment, marks)).toEqual(
            paper,
        );
        await api.savePaperSheet(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, enrollment, {
            version: 1,
            absent: true,
        });

        expect(calls.map(route)).toEqual([
            ['POST', `${TEACH}/assessments`],
            ['PUT', CHECK],
            ['POST', `${CHECK}/publish`],
            ['POST', `${CHECK}/close`],
            ['POST', `${CHECK}/cancel`],
            ['PUT', `${CHECK}/paper-sheets/${enrollment}`],
            ['PUT', `${CHECK}/paper-sheets/${enrollment}`],
        ]);
        expect(calls.map(body)).toEqual([
            create,
            save,
            { version: 2 },
            { version: 3 },
            { version: 4 },
            {
                version: null,
                absent: false,
                marks: [
                    { item_id: assessmentItemId(1), option_letter: 'B' },
                    { item_id: assessmentItemId(2), number: '২' },
                ],
            },
            { version: 1, absent: true },
        ]);

        for (const call of calls) {
            expect(new Headers(call.init.headers).get('X-XSRF-TOKEN')).toBe('token-value');
        }
    });

    it('refreshes the CSRF cookie after a 419 and repeats a PUT with the same body', async () => {
        const paper = makePaperSheet();
        const { api, calls } = setup([
            { status: 419, body: { code: 'auth.csrf_token_mismatch', message: '' } },
            { status: 204 },
            ok(paper),
        ]);
        const enrollment = rosterEnrollmentId(2);

        await api.savePaperSheet(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, enrollment, makePaperSheetInput());

        expect(calls.map(route)).toEqual([
            ['PUT', `${CHECK}/paper-sheets/${enrollment}`],
            ['GET', '/sanctum/csrf-cookie'],
            ['PUT', `${CHECK}/paper-sheets/${enrollment}`],
        ]);
        expect(body(calls[2]!)).toEqual(body(calls[0]!));
    });

    it('turns a refusal into an ApiError with its code and extra fields', async () => {
        const { api } = setup([{ status: 422, body: { code: 'assessment.draft_limit', message: '…', max: 20 } }]);

        const failure = await api
            .create(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, makeAssessmentCreateInput())
            .catch((error: unknown) => error);

        expect(failure).toBeInstanceOf(ApiError);
        expect((failure as ApiError).code).toBe('assessment.draft_limit');
        expect((failure as ApiError).details.max).toBe(20);
    });
});

describe('class checks API — student', () => {
    it('reads the child’s checks and one check and unwraps the data', async () => {
        const list = makeStudentAssessments();
        const view = makeEndedAssessmentView();
        const { api, calls } = setup([ok(list), ok(view)]);

        expect(await api.myAssessments(INSTITUTE)).toEqual(list);
        expect(await api.myAssessment(INSTITUTE, ASSESSMENT_ID)).toEqual(view);
        expect(calls.map(route)).toEqual([
            ['GET', MINE],
            ['GET', `${MINE}/${ASSESSMENT_ID}`],
        ]);
    });

    it('posts the start, an answer and the hand-in with their request keys', async () => {
        const view = makeStudentAssessmentView();
        const { api, calls } = setup([
            { status: 201, body: { data: view } },
            ok(makeAttemptAnswerResult()),
            ok(makeAttemptAnswerResult()),
            ok(makeAttemptAnswerResult()),
            ok(makeEndedAssessmentView()),
        ]);
        const item = assessmentItemId(1);

        expect(await api.startAttempt(INSTITUTE, ASSESSMENT_ID, { request_key: KEY })).toEqual(view);
        await api.answer(INSTITUTE, ASSESSMENT_ID, { request_key: KEY, item_id: item, option_key: 2 });
        await api.answer(INSTITUTE, ASSESSMENT_ID, { request_key: KEY, item_id: item, number: '১২' });
        await api.answer(INSTITUTE, ASSESSMENT_ID, { request_key: KEY, item_id: item, arrangement: [2, 3, 1] });
        await api.submit(INSTITUTE, ASSESSMENT_ID, { request_key: KEY });

        expect(calls.map(route)).toEqual([
            ['POST', `${MINE}/${ASSESSMENT_ID}/attempt`],
            ['POST', `${MINE}/${ASSESSMENT_ID}/attempt/answers`],
            ['POST', `${MINE}/${ASSESSMENT_ID}/attempt/answers`],
            ['POST', `${MINE}/${ASSESSMENT_ID}/attempt/answers`],
            ['POST', `${MINE}/${ASSESSMENT_ID}/attempt/submit`],
        ]);
        expect(calls.map(body)).toEqual([
            { request_key: KEY },
            { request_key: KEY, item_id: item, option_key: 2 },
            { request_key: KEY, item_id: item, number: '১২' },
            { request_key: KEY, item_id: item, arrangement: [2, 3, 1] },
            { request_key: KEY },
        ]);
        for (const call of calls) {
            expect(new Headers(call.init.headers).get('X-XSRF-TOKEN')).toBe('token-value');
        }
    });

    it('retries a student write once after a 419 with the same request key', async () => {
        const { api, calls } = setup([
            { status: 419, body: { code: 'auth.csrf_token_mismatch', message: '' } },
            { status: 204 },
            ok(makeAttemptAnswerResult()),
        ]);
        const input = { request_key: KEY, item_id: assessmentItemId(1), option_key: 2 as const };

        await api.answer(INSTITUTE, ASSESSMENT_ID, input);

        expect(calls.map((call) => call.url)).toEqual([
            `${MINE}/${ASSESSMENT_ID}/attempt/answers`,
            '/sanctum/csrf-cookie',
            `${MINE}/${ASSESSMENT_ID}/attempt/answers`,
        ]);
        expect(body(calls[2]!)).toEqual(input);
    });
});
