import { describe, expect, it, vi } from 'vitest';

import {
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_CONTENT_ID,
    makeAnswerResult,
    makeConfusionResult,
    makeGuardianChildLearning,
    makeLearnerProgress,
    makeLearnerRewards,
    makeLearnerSubject,
    makeLearningHome,
    makeLearningRun,
    makeRemediation,
    makeRemediationStepStart,
    makeRunState,
    REMEDIATION_ID,
    RUN_ID,
} from '@/test-utils/learning';

import { createApiClient } from '../client';
import { ApiError } from '../errors';
import { BADGE_KEYS, createLearningApi } from '../learning';

interface Reply {
    status: number;
    body?: unknown;
}

const INSTITUTE = '01JABCDEFGHJKMNPQRSTVWXYZ1';
const STUDENT = '01JABCDEFGHJKMNPQRSTVWXYZ9';
const KEY = '5f0c5c1e-4d7a-4b8e-9d6b-0a1b2c3d4e5f';
const BASE = `/api/v1/institutes/${INSTITUTE}/learning`;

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

    return { api: createLearningApi(client), calls };
}

const body = (call: { init: RequestInit }) => JSON.parse(String(call.init.body)) as Record<string, unknown>;
const ok = (data: unknown): Reply => ({ status: 200, body: { data } });

describe('learning API', () => {
    it('reads the home, subject, progress, run, walk, guardian card and rewards and unwraps the data', async () => {
        const home = makeLearningHome();
        const subject = makeLearnerSubject();
        const progress = makeLearnerProgress();
        const run = makeLearningRun();
        const remediation = makeRemediation();
        const child = makeGuardianChildLearning();
        const rewards = makeLearnerRewards();
        const { api, calls } = setup([
            ok(home),
            ok(subject),
            ok(progress),
            ok(run),
            ok(remediation),
            ok(child),
            ok(rewards),
        ]);

        expect(await api.home(INSTITUTE)).toEqual(home);
        expect(await api.subject(INSTITUTE, LEARNING_CLASS_SUBJECT_ID)).toEqual(subject);
        expect(await api.progress(INSTITUTE)).toEqual(progress);
        expect(await api.run(INSTITUTE, RUN_ID)).toEqual(run);
        expect(await api.remediation(INSTITUTE, REMEDIATION_ID)).toEqual(remediation);
        expect(await api.childLearning(STUDENT)).toEqual(child);
        expect(await api.rewards(INSTITUTE)).toEqual(rewards);

        expect(calls.map((call) => [call.init.method, call.url])).toEqual([
            ['GET', BASE],
            ['GET', `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}`],
            ['GET', `${BASE}/progress`],
            ['GET', `${BASE}/runs/${RUN_ID}`],
            ['GET', `${BASE}/remediations/${REMEDIATION_ID}`],
            ['GET', `/api/v1/guardian/children/${STUDENT}/learning`],
            ['GET', `${BASE}/rewards`],
        ]);
    });

    it('sends the textbook page of the subject search only when one is given', async () => {
        const { api, calls } = setup([ok(makeLearnerSubject()), ok(makeLearnerSubject()), ok(makeLearnerSubject())]);

        await api.subject(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, 28);
        await api.subject(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, null);
        await api.subject(INSTITUTE, LEARNING_CLASS_SUBJECT_ID);

        expect(calls.map((call) => call.url)).toEqual([
            `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}?textbook_page=28`,
            `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}`,
            `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}`,
        ]);
    });

    it('posts every learner write to its path with its body and the XSRF token', async () => {
        const { api, calls } = setup([
            ok(makeLearningRun()),
            ok(makeLearningRun({ kind: 'review', mode: 'check_only' })),
            ok(makeConfusionResult()),
            ok(makeRunState({ status: 'checking' })),
            ok(makeAnswerResult()),
            ok(makeRemediation()),
            ok(makeRemediationStepStart()),
            ok(makeRemediation({ status: 'abandoned', resolution: 'left' })),
        ]);
        const concept = '01JKCNCPT00000000000000001';
        const question = '01JKQST0000000000000000001';

        await api.startLesson(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, LEARNING_CONTENT_ID, { request_key: KEY });
        await api.startReview(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, { request_key: KEY, learning_concept_id: concept });
        await api.explainAgain(INSTITUTE, RUN_ID, {
            request_key: KEY,
            from_variant: 'primary',
            block_lineage_id: null,
        });
        await api.check(INSTITUTE, RUN_ID, { request_key: KEY, round_number: 1 });
        await api.answer(INSTITUTE, RUN_ID, { request_key: KEY, run_question_id: question, option_key: 2 });
        await api.startRemediation(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, {
            request_key: KEY,
            learning_concept_id: concept,
        });
        await api.startRemediationStep(INSTITUTE, REMEDIATION_ID, { request_key: KEY });
        await api.leaveRemediation(INSTITUTE, REMEDIATION_ID, { request_key: KEY });

        expect(calls.map((call) => [call.init.method, call.url])).toEqual([
            ['POST', `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}/runs`],
            ['POST', `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}/reviews`],
            ['POST', `${BASE}/runs/${RUN_ID}/confusions`],
            ['POST', `${BASE}/runs/${RUN_ID}/checks`],
            ['POST', `${BASE}/runs/${RUN_ID}/answers`],
            ['POST', `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}/remediations`],
            ['POST', `${BASE}/remediations/${REMEDIATION_ID}/runs`],
            ['POST', `${BASE}/remediations/${REMEDIATION_ID}/leave`],
        ]);
        expect(calls.map(body)).toEqual([
            { request_key: KEY },
            { request_key: KEY, learning_concept_id: concept },
            { request_key: KEY, from_variant: 'primary', block_lineage_id: null },
            { request_key: KEY, round_number: 1 },
            { request_key: KEY, run_question_id: question, option_key: 2 },
            { request_key: KEY, learning_concept_id: concept },
            { request_key: KEY },
            { request_key: KEY },
        ]);

        for (const call of calls) {
            expect(new Headers(call.init.headers).get('X-XSRF-TOKEN')).toBe('token-value');
        }
    });

    it('starts a targeted practice run with its request key and misconception (P1)', async () => {
        const run = makeLearningRun({ kind: 'practice', max_rounds: 1 });
        const { api, calls } = setup([{ status: 201, body: { data: run } }]);
        const misconception = '01JKMSCN000000000000000001';

        expect(
            await api.startPractice(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, {
                request_key: KEY,
                learning_misconception_id: misconception,
            }),
        ).toEqual(run);

        expect(calls.map((call) => [call.init.method, call.url])).toEqual([
            ['POST', `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}/practice-runs`],
        ]);
        expect(body(calls[0]!)).toEqual({ request_key: KEY, learning_misconception_id: misconception });
        expect(new Headers(calls[0]!.init.headers).get('X-XSRF-TOKEN')).toBe('token-value');
    });

    it('sends exactly the answer field of the question type: option_key, number or arrangement', async () => {
        const { api, calls } = setup([ok(makeAnswerResult()), ok(makeAnswerResult()), ok(makeAnswerResult())]);
        const question = '01JKQST0000000000000000002';

        await api.answer(INSTITUTE, RUN_ID, { request_key: KEY, run_question_id: question, option_key: 3 });
        await api.answer(INSTITUTE, RUN_ID, { request_key: KEY, run_question_id: question, number: '১২' });
        await api.answer(INSTITUTE, RUN_ID, { request_key: KEY, run_question_id: question, arrangement: [2, 3, 1] });

        expect(calls.map(body)).toEqual([
            { request_key: KEY, run_question_id: question, option_key: 3 },
            { request_key: KEY, run_question_id: question, number: '১২' },
            { request_key: KEY, run_question_id: question, arrangement: [2, 3, 1] },
        ]);
    });

    it('refreshes the CSRF cookie after a 419 and retries the write once with the same request key', async () => {
        const run = makeLearningRun();
        const { api, calls } = setup([
            { status: 419, body: { code: 'auth.csrf_token_mismatch', message: '' } },
            { status: 204 },
            { status: 201, body: { data: run } },
        ]);

        expect(
            await api.startLesson(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, LEARNING_CONTENT_ID, { request_key: KEY }),
        ).toEqual(run);

        expect(calls.map((call) => call.url)).toEqual([
            `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}/runs`,
            '/sanctum/csrf-cookie',
            `${BASE}/class-subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}/runs`,
        ]);
        expect(body(calls[0]!)).toEqual({ request_key: KEY });
        expect(body(calls[2]!)).toEqual(body(calls[0]!));
    });

    it('turns a learner refusal into an ApiError with its code and details', async () => {
        const { api } = setup([
            {
                status: 409,
                body: {
                    code: 'learning_run.invalid_step',
                    message: 'পাতাটা একটু পুরোনো হয়ে গেছে।',
                    status: 'checking',
                    current_variant: 'primary',
                },
            },
        ]);

        const failure = await api
            .check(INSTITUTE, RUN_ID, { request_key: KEY, round_number: 1 })
            .catch((error: unknown) => error);

        expect(failure).toBeInstanceOf(ApiError);
        expect((failure as ApiError).code).toBe('learning_run.invalid_step');
        expect((failure as ApiError).details.status).toBe('checking');
    });

    it('lists the badge catalogue in its pinned order', () => {
        expect(BADGE_KEYS).toEqual([
            'first_lesson',
            'lessons_5',
            'lessons_20',
            'first_mastered',
            'mastered_10',
            'topic_mastered',
            'foundation_fixed',
            'refreshers_5',
            'streak_3',
            'streak_7',
            'streak_30',
        ]);
    });
});
