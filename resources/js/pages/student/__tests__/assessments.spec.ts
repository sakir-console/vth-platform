import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import type { StudentWorkspace } from '@/api/guardians';
import { setAcademicApi } from '@/composables/useAcademicApi';
import { setAssessmentsApi } from '@/composables/useAssessmentsApi';
import { setGuardianApi } from '@/composables/useGuardianApi';
import { setLearningApi } from '@/composables/useLearningApi';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi } from '@/stores/auth';
import { fakeAcademicApi, makeStudentAcademic } from '@/test-utils/academics';
import {
    ASSESSMENT_ID,
    assessmentItemId,
    fakeAssessmentsApi,
    makeAttemptAnswerResult,
    makeAttemptQuestion,
    makeAttemptState,
    makeEndedAssessmentView,
    makeResultCount,
    makeStudentAssessmentRow,
    makeStudentAssessments,
    makeStudentAssessmentView,
} from '@/test-utils/assessments';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { fakeGuardianApi } from '@/test-utils/guardians';
import { directoryInstitute } from '@/test-utils/instructors';
import {
    fakeLearningApi,
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_INSTITUTE_ID,
    makeLearningHome,
    makePracticeOffer,
    MISCONCEPTION_ID,
} from '@/test-utils/learning';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../StudentAssessmentPage.vue';
import '../StudentAssessmentsPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = LEARNING_INSTITUTE_ID;
const base = `/student/${INSTITUTE}/assessments`;
const TAKE = 'institute.assessments.take';

function studentMe(keys: string[], paused: string[] = [], disabled: string[] = []): Me {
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
                disabled_features: disabled,
                paused_permissions: paused,
            },
        ] as Me['contexts'],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE, keys }],
    });
}

const taker = studentMe([TAKE, 'institute.learning.use', 'institute.student_workspace.view']);

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

async function open(path: string, me: Me = taker, locale: 'bn' | 'en' = 'bn') {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(me) }));
    const mounted = mountWithApp(Root, { locale, attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await settle();

    return mounted;
}

const CORRECTNESS = ['সঠিক', '✓', 'is_correct'];

describe('student class checks', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setAssessmentsApi(null);
        setLearningApi(null);
        setGuardianApi(null);
        setAcademicApi(null);
        document.body.innerHTML = '';
    });

    it('lists open, upcoming and ended checks with their state in words and the result once ended', async () => {
        const api = fakeAssessmentsApi({
            myAssessments: vi.fn().mockResolvedValue(
                makeStudentAssessments({
                    assessments: [
                        makeStudentAssessmentRow({ attempt: { status: 'open', answered: 1 } }),
                        makeStudentAssessmentRow({
                            id: fixtureId('ASMT', 2),
                            title: 'গুণের যাচাই',
                            phase: 'upcoming',
                            opens_on: '2026-10-06',
                            closes_on: '2026-10-08',
                        }),
                        makeStudentAssessmentRow({
                            id: fixtureId('ASMT', 3),
                            title: 'আগের যাচাই',
                            phase: 'ended',
                            attempt: { status: 'submitted', answered: 4 },
                            result: makeResultCount(),
                        }),
                    ],
                }),
            ),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(base);

        expect(api.myAssessments).toHaveBeenCalledWith(INSTITUTE, expect.any(AbortSignal));
        expect(wrapper.get('h1').text()).toBe('শ্রেণির যাচাই');
        expect(wrapper.findAll('.learn-section-title').map((title) => title.text())).toEqual([
            'এখন খোলা',
            'সামনে আসছে',
            'শেষ হওয়া যাচাই',
        ]);
        const open_ = wrapper.get('[data-testid="checks-open"]');
        expect(open_.text()).toContain('যুক্তবর্ণের ছোট যাচাই');
        expect(open_.text()).toContain('খোলা আছে');
        expect(open_.get('[data-testid="check-state"]').text()).toBe('চলছে');
        expect(open_.get('a').attributes('href')).toBe(`${base}/${ASSESSMENT_ID}`);
        expect(wrapper.get('[data-testid="checks-upcoming"]').text()).toContain('এখনো শুরু করোনি');
        const ended = wrapper.get('[data-testid="checks-ended"]');
        expect(ended.get('[data-testid="check-state"]').text()).toBe('জমা দেওয়া হয়েছে');
        expect(ended.get('[data-testid="check-result"]').text()).toBe('৪টির মধ্যে ৩টি ঠিক হয়েছে');
    });

    it('says so when there are no checks', async () => {
        setAssessmentsApi(
            fakeAssessmentsApi({
                myAssessments: vi.fn().mockResolvedValue(makeStudentAssessments({ assessments: [] })),
            }),
        );
        const { wrapper } = await open(base);

        expect(wrapper.get('[data-testid="assessments-empty"]').text()).toBe('এখন কোনো যাচাই নেই।');
    });

    it('introduces a check, starts it (S3), answers after the confirm step (S4) and hands in (S5)', async () => {
        const started = makeStudentAssessmentView({
            questions: [makeAttemptQuestion('choice', {}, 1), makeAttemptQuestion('number', {}, 2)],
            attempt: makeAttemptState({ total: 2 }),
        });
        const api = fakeAssessmentsApi({
            myAssessment: vi
                .fn()
                .mockResolvedValue(
                    makeStudentAssessmentView({ attempt: null, questions: [], assessment: makeStudentAssessmentRow() }),
                ),
            startAttempt: vi.fn().mockResolvedValue(started),
            answer: vi
                .fn()
                .mockResolvedValue(makeAttemptAnswerResult({ attempt: makeAttemptState({ answered: 1, total: 2 }) })),
            submit: vi.fn().mockResolvedValue(
                makeStudentAssessmentView({
                    assessment: makeStudentAssessmentRow({ attempt: { status: 'submitted', answered: 1 } }),
                    attempt: makeAttemptState({ status: 'submitted', answered: 1, total: 2 }),
                    questions: [],
                }),
            ),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${base}/${ASSESSMENT_ID}`);

        expect(api.myAssessment).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ID, expect.any(AbortSignal));
        const intro = wrapper.get('[data-testid="check-intro"]');
        expect(intro.text()).toContain('যুক্তবর্ণের ছোট যাচাই');
        expect(intro.text()).toContain('৪টি প্রশ্ন');
        expect(intro.text()).toContain('একবার উত্তর দিলে আর বদলানো যাবে না; যাচাই শেষ হলে কয়টি ঠিক হলো দেখবে');

        await wrapper.get('[data-testid="check-start"]').trigger('click');
        await settle();

        expect(api.startAttempt).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ID, { request_key: expect.any(String) });
        expect(wrapper.find('[data-testid="attempt-player"]').exists()).toBe(true);

        await wrapper.findAll('input[type="radio"]')[1]!.setValue(true);
        await wrapper.get('[data-testid="attempt-question"]').trigger('submit');
        expect(api.answer).not.toHaveBeenCalled();
        await wrapper.get('[data-testid="attempt-confirm-yes"]').trigger('click');
        await settle();

        expect(api.answer).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ID, {
            request_key: expect.stringMatching(/^[0-9a-f-]{36}$/),
            item_id: assessmentItemId(1),
            option_key: 2,
        });
        expect(wrapper.get('[data-testid="attempt-progress"]').text()).toBe('২টি প্রশ্নের মধ্যে ১টির উত্তর দিয়েছ');
        expect(wrapper.get('[data-testid="attempt-live"]').text()).toBe('উত্তরটা রাখা হলো');
        for (const word of CORRECTNESS) {
            expect(wrapper.text()).not.toContain(word);
        }

        await wrapper.get('[data-testid="attempt-hand-in"]').trigger('click');
        expect(document.body.textContent).toContain('১টি প্রশ্নের উত্তর এখনো দাওনি।');
        const confirm = [...document.body.querySelectorAll('[role="dialog"] button')].find(
            (candidate) => candidate.textContent?.trim() === 'জমা দিই',
        ) as HTMLButtonElement;
        confirm.click();
        await settle();

        expect(api.submit).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ID, { request_key: expect.any(String) });
        expect(wrapper.get('[data-testid="check-handed-in"]').text()).toBe(
            'জমা হয়েছে! যাচাই শেষ হলে কয়টি ঠিক হলো দেখবে।',
        );
    });

    it('reloads the check gently when an answer was already given in another tab', async () => {
        const api = fakeAssessmentsApi({
            myAssessment: vi
                .fn()
                .mockResolvedValueOnce(makeStudentAssessmentView())
                .mockResolvedValueOnce(
                    makeStudentAssessmentView({
                        questions: [
                            makeAttemptQuestion(
                                'choice',
                                { answered: true, given: { option_key: 3, number: null, arrangement: null } },
                                1,
                            ),
                        ],
                        attempt: makeAttemptState({ answered: 1, total: 1 }),
                    }),
                ),
            answer: vi
                .fn()
                .mockRejectedValue(apiError(409, 'assessment.item_answered', { item_id: assessmentItemId(1) })),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${base}/${ASSESSMENT_ID}`);

        await wrapper.findAll('input[type="radio"]')[0]!.setValue(true);
        await wrapper.get('[data-testid="attempt-question"]').trigger('submit');
        await wrapper.get('[data-testid="attempt-confirm-yes"]').trigger('click');
        await settle();

        expect(api.myAssessment).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).toContain('এই প্রশ্নের উত্তর তুমি আগেই দিয়েছ।');
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        const radios = wrapper.findAll<HTMLInputElement>('input[type="radio"]');
        expect(radios.map((radio) => radio.element.checked)).toEqual([false, false, true]);
    });

    it('explains a check that is not open yet, without a start button', async () => {
        setAssessmentsApi(
            fakeAssessmentsApi({
                myAssessment: vi.fn().mockResolvedValue(
                    makeStudentAssessmentView({
                        assessment: makeStudentAssessmentRow({ phase: 'upcoming', opens_on: '2026-10-06' }),
                        attempt: null,
                        questions: [],
                    }),
                ),
            }),
        );
        const { wrapper } = await open(`${base}/${ASSESSMENT_ID}`, taker, 'en');

        expect(wrapper.get('[data-testid="check-upcoming"]').text()).toMatch(/^This check opens on .*2026\.$/);
        expect(wrapper.find('[data-testid="check-start"]').exists()).toBe(false);
    });

    it('after the end shows "N of M right" and the practice cards the view carries', async () => {
        const api = fakeAssessmentsApi({ myAssessment: vi.fn().mockResolvedValue(makeEndedAssessmentView()) });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${base}/${ASSESSMENT_ID}`);

        expect(wrapper.get('[data-testid="check-result"]').text()).toBe('৪টির মধ্যে ৩টি ঠিক হয়েছে');
        expect(wrapper.find('[data-testid="attempt-player"]').exists()).toBe(false);
        const practice = wrapper.get('[data-testid="check-practice"]');
        expect(practice.text()).toContain('৩ মিনিটের অনুশীলন');
        expect(practice.get('a').attributes('href')).toBe(
            `/student/${INSTITUTE}/learn/subjects/${LEARNING_CLASS_SUBJECT_ID}/practice/${MISCONCEPTION_ID}`,
        );
    });

    it('after the end with too few questions says only "জমা হয়েছে", and shows no practice while learning is paused', async () => {
        setAssessmentsApi(
            fakeAssessmentsApi({
                myAssessment: vi.fn().mockResolvedValue(makeEndedAssessmentView({ result: null, practice: [] })),
            }),
        );
        const { wrapper } = await open(`${base}/${ASSESSMENT_ID}`);

        expect(wrapper.get('[data-testid="check-handed-in-short"]').text()).toBe('জমা হয়েছে');
        expect(wrapper.find('[data-testid="check-result"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="check-practice"]').exists()).toBe(false);
    });

    it('learn home: a checks card with the number of open checks not handed in, read from S1', async () => {
        setLearningApi(
            fakeLearningApi({
                home: vi.fn().mockResolvedValue(
                    makeLearningHome({
                        practice_offers: [makePracticeOffer()],
                        refreshers_due: [],
                    }),
                ),
            }),
        );
        const api = fakeAssessmentsApi({
            myAssessments: vi.fn().mockResolvedValue(
                makeStudentAssessments({
                    assessments: [
                        makeStudentAssessmentRow(),
                        makeStudentAssessmentRow({
                            id: fixtureId('ASMT', 2),
                            attempt: { status: 'open', answered: 2 },
                        }),
                        makeStudentAssessmentRow({
                            id: fixtureId('ASMT', 3),
                            attempt: { status: 'submitted', answered: 4 },
                        }),
                        makeStudentAssessmentRow({ id: fixtureId('ASMT', 4), phase: 'upcoming' }),
                    ],
                }),
            ),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(`/student/${INSTITUTE}/learn`);

        const card = wrapper.get('[data-testid="learn-checks"]');
        expect(card.text()).toContain('২টি যাচাই এখন খোলা আছে');
        expect(card.get('a').attributes('href')).toBe(base);
        // The practice cards sit above the refreshers and the subjects.
        const practice = wrapper.get('[data-testid="learn-practice"]');
        expect(practice.text()).toContain('৩ মিনিটের অনুশীলন');
        expect(practice.element.compareDocumentPosition(card.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it('learn home: no checks card and no S1 request without the permission', async () => {
        setLearningApi(fakeLearningApi({ home: vi.fn().mockResolvedValue(makeLearningHome()) }));
        const api = fakeAssessmentsApi();
        setAssessmentsApi(api);
        const { wrapper } = await open(
            `/student/${INSTITUTE}/learn`,
            studentMe(['institute.learning.use', 'institute.student_workspace.view']),
        );

        expect(wrapper.find('[data-testid="learn-checks"]').exists()).toBe(false);
        expect(api.myAssessments).not.toHaveBeenCalled();
    });

    it('workspace: links to the checks with the permission, also while learning is paused', async () => {
        const workspace: StudentWorkspace = {
            institute: { ...directoryInstitute, status: 'active' },
            profile: { display_name: 'রাফি', username: 'rafi2027', account_status: 'active' },
            membership: {
                id: fixtureId('MBR'),
                status: 'active',
                roles: ['student'],
                activated_at: '2026-09-01T09:00:00+06:00',
                permissions: [],
            },
            guardians: [],
        };
        setGuardianApi(fakeGuardianApi({ getStudentWorkspace: vi.fn().mockResolvedValue(workspace) }));
        setAcademicApi(fakeAcademicApi({ myEnrollment: vi.fn().mockResolvedValue(makeStudentAcademic()) }));
        const { wrapper } = await open(
            `/student/${INSTITUTE}`,
            studentMe([TAKE, 'institute.student_workspace.view'], ['institute.learning.use'], ['learning']),
        );

        const link = wrapper.get('[data-testid="workspace-checks"]');
        expect(link.attributes('href')).toBe(base);
        expect(wrapper.find('[data-testid="workspace-learn"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('তোমার প্রতিষ্ঠান এখন শেখার অংশটি বন্ধ রেখেছে।');
    });

    it('keeps no answer or result in browser storage', async () => {
        setAssessmentsApi(fakeAssessmentsApi({ myAssessment: vi.fn().mockResolvedValue(makeEndedAssessmentView()) }));
        localStorage.clear();
        sessionStorage.clear();
        await open(`${base}/${ASSESSMENT_ID}`);

        const stored = JSON.stringify([
            Object.keys(localStorage).map((key) => localStorage.getItem(key)),
            Object.keys(sessionStorage).map((key) => sessionStorage.getItem(key)),
        ]);
        expect(stored).not.toContain('যুক্তবর্ণের ছোট যাচাই');
        expect(stored).not.toContain('"correct"');
    });
});
