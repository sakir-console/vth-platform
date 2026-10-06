import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { LearningRun } from '@/api/learning';
import type { Me } from '@/api/auth';
import { setLearningApi } from '@/composables/useLearningApi';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi } from '@/stores/auth';
import { makeStaffMisconceptionRef } from '@/test-utils/assessments';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import {
    fakeLearningApi,
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_INSTITUTE_ID,
    makeLearnerMisconception,
    makeLearnerSubject,
    makeLearningRun,
    makeMistakeProgress,
    makePracticeOffer,
    makeRunDelivery,
    makeRunResult,
    MISCONCEPTION_ID,
    RUN_ID,
} from '@/test-utils/learning';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../StudentPracticeLaunchPage.vue';
import '../StudentRunPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = LEARNING_INSTITUTE_ID;
const base = `/student/${INSTITUTE}/learn`;
const launcher = `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/practice/${MISCONCEPTION_ID}`;

function studentMe(): Me {
    return makeMe({
        contexts: [
            {
                type: 'institute',
                key: `institute:${INSTITUTE}`,
                institute_id: INSTITUTE,
                membership_id: fixtureId('MBR'),
                institute_name: 'রূপনগর',
                institute_name_en: null,
                roles: ['student'],
                disabled_features: [],
                paused_permissions: [],
            },
        ] as Me['contexts'],
        permissions: [
            {
                scope: 'institute',
                institute_id: INSTITUTE,
                keys: ['institute.learning.use', 'institute.student_workspace.view'],
            },
        ],
    });
}

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

async function open(path: string, locale: 'bn' | 'en' = 'bn') {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(studentMe()) }));
    const mounted = mountWithApp(Root, { locale, attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await settle();

    return mounted;
}

/** A practice run on its remedy deck: kind practice, one round, the target named by its child-facing title. */
function practiceRun(overrides: Partial<LearningRun> = {}): LearningRun {
    return makeLearningRun({
        kind: 'practice',
        max_rounds: 1,
        title: 'পরীক্ষামূলক অনুশীলন-সেট',
        focus_misconception: makeLearnerMisconception(),
        available_variants: ['primary'],
        next_variant: null,
        lesson: { ...makeRunDelivery(), estimated_minutes: 3 },
        ...overrides,
    });
}

describe('targeted practice (Phase 5)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setLearningApi(null);
        document.body.innerHTML = '';
    });

    it('launcher: starts the practice (P1) and replaces its address with the run; a retry keeps the key', async () => {
        const api = fakeLearningApi({
            startPractice: vi
                .fn()
                .mockRejectedValueOnce(apiError(0, 'client.network_error'))
                .mockResolvedValueOnce(practiceRun()),
            run: vi.fn().mockResolvedValue(practiceRun()),
        });
        setLearningApi(api);
        const { wrapper, router } = await open(launcher);
        const replace = vi.spyOn(router, 'replace');

        const retry = wrapper.findAll('button').find((button) => button.text() === 'আবার চেষ্টা করুন');
        expect(retry).toBeDefined();
        await retry!.trigger('click');
        await settle();

        expect(api.startPractice).toHaveBeenCalledTimes(2);
        const [first, second] = api.startPractice.mock.calls;
        expect(first!.slice(0, 2)).toEqual([INSTITUTE, LEARNING_CLASS_SUBJECT_ID]);
        expect(first![2]).toEqual({
            request_key: expect.stringMatching(/^[0-9a-f-]{36}$/),
            learning_misconception_id: MISCONCEPTION_ID,
        });
        expect(second![2]).toEqual(first![2]);
        expect(replace).toHaveBeenCalledWith({
            name: 'student-learn-run',
            params: { instituteId: INSTITUTE, runId: RUN_ID },
        });
        await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe(`${base}/runs/${RUN_ID}`), {
            timeout: 5000,
        });
    });

    it.each([
        ['practised_today', 'আজকের অনুশীলন হয়ে গেছে — কাল আবার দেখব'],
        ['daily_limit', 'আজ অনেক অনুশীলন হলো!'],
        ['not_recurring', 'এই অনুশীলনটা এখন খোলা নেই। পরে আবার দেখো।'],
        ['something_new', 'এই অনুশীলনটা এখন খোলা নেই। পরে আবার দেখো।'],
    ])('launcher: a practice not offered (%s) is said calmly, never as an error', async (reason, text) => {
        setLearningApi(
            fakeLearningApi({
                startPractice: vi.fn().mockRejectedValue(apiError(409, 'learning_practice.not_offered', { reason })),
            }),
        );
        const { wrapper, router } = await open(launcher);

        expect(wrapper.get('[data-testid="practice-not-offered"]').text()).toContain(text);
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe(launcher);
        expect(wrapper.get('[data-testid="practice-not-offered"] a').attributes('href')).toBe(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`,
        );
    });

    it('run page: labels a practice run with its minutes and the child-facing title, never the staff title', async () => {
        setLearningApi(fakeLearningApi({ run: vi.fn().mockResolvedValue(practiceRun()) }));
        const { wrapper } = await open(`${base}/runs/${RUN_ID}`);

        const header = wrapper.get('[data-testid="practice-header"]');
        expect(header.text()).toBe('৩ মিনিটের অনুশীলন · ক্ষ আর ক্ত আলাদা করে চেনা');
        expect(header.get('span[lang="bn"]').text()).toBe('ক্ষ আর ক্ত আলাদা করে চেনা');
        expect(wrapper.text()).not.toContain(makeStaffMisconceptionRef().title);
        // The page is titled as a practice, never "পাঠ".
        expect(wrapper.get('h1').text()).toBe('অনুশীলন');
    });

    it('run page: a finished practice has its own headline and no next lesson or lesson line', async () => {
        setLearningApi(
            fakeLearningApi({
                run: vi.fn().mockResolvedValue(
                    practiceRun({
                        status: 'completed',
                        outcome: 'passed',
                        result: makeRunResult({
                            next: {
                                type: 'next_lesson',
                                class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                                content_id: fixtureId('CNTNT', 2),
                                title: 'ভাগের পাঠ',
                                lang: 'bn',
                            },
                        }),
                    }),
                ),
            }),
        );
        const { wrapper } = await open(`${base}/runs/${RUN_ID}`);

        expect(wrapper.get('#run-result-title').text()).toBe('দারুণ! অনুশীলনটা ভালো হয়েছে');
        expect(wrapper.text()).not.toContain('পাঠটা শেষ করেছ!');
        expect(wrapper.text()).not.toContain('পরের পাঠ');
        expect(wrapper.get('[data-testid="next-step"] a').attributes('href')).toBe(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`,
        );
    });

    it('run page: a closed practice run starts again through the practice launcher, not the lesson', async () => {
        setLearningApi(
            fakeLearningApi({
                run: vi.fn().mockResolvedValue(practiceRun({ status: 'expired', closed_reason: 'idle' })),
            }),
        );
        const { wrapper } = await open(`${base}/runs/${RUN_ID}`);

        const again = wrapper.findAll('a').find((link) => link.text() === 'অনুশীলনটা আবার শুরু করো');
        expect(again?.attributes('href')).toBe(launcher);
    });

    it('subject page: the mistakes to practise with their card, and those no longer hard', async () => {
        setLearningApi(
            fakeLearningApi({
                subject: vi.fn().mockResolvedValue(
                    makeLearnerSubject({
                        mistakes: [
                            makeMistakeProgress({ offer: makePracticeOffer({ open_run_id: RUN_ID }) }),
                            makeMistakeProgress({
                                misconception: makeLearnerMisconception({
                                    learning_misconception_id: fixtureId('MSCN', 2),
                                    learner_title: 'দশক আর একক আলাদা করা',
                                }),
                                state: 'fading',
                                offer: null,
                            }),
                        ],
                    }),
                ),
            }),
        );
        const { wrapper } = await open(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`);

        const list = wrapper.get('[data-testid="mistake-list"]');
        expect(list.text()).toContain('যা একটু অনুশীলন করব');
        expect(list.text()).toContain('যা এখন আর কঠিন লাগছে না');
        expect(list.get('[data-testid="practice-offer-go"]').attributes('href')).toBe(`${base}/runs/${RUN_ID}`);
        expect(list.get('[data-testid="mistake-fading"]').text()).toBe('দশক আর একক আলাদা করা');
    });
});
