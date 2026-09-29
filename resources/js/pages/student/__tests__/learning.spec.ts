import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import type { StudentWorkspace } from '@/api/guardians';
import { setAcademicApi } from '@/composables/useAcademicApi';
import { setGuardianApi } from '@/composables/useGuardianApi';
import { setLearningApi } from '@/composables/useLearningApi';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi } from '@/stores/auth';
import { fakeAcademicApi, makeStudentAcademic } from '@/test-utils/academics';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { fakeGuardianApi } from '@/test-utils/guardians';
import { directoryInstitute } from '@/test-utils/instructors';
import {
    fakeLearningApi,
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_CONTENT_ID,
    LEARNING_INSTITUTE_ID,
    makeConceptProgress,
    makeConceptRef,
    makeDueRefresher,
    makeFoundationConcept,
    makeFoundationOffer,
    makeLearnerProgress,
    makeLearnerRewards,
    makeLearnerSubject,
    makeLearningHome,
    makeLearningHomeWithoutClass,
    makeLearningRun,
    makeRemediation,
    REMEDIATION_ID,
    RUN_ID,
} from '@/test-utils/learning';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../StudentRunPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = LEARNING_INSTITUTE_ID;
const base = `/student/${INSTITUTE}/learn`;
const LEARNER_KEYS = ['institute.learning.use', 'institute.student_workspace.view'];

function studentMe(keys: string[] = LEARNER_KEYS, paused: string[] = []): Me {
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
                disabled_features: paused.length ? ['learning'] : [],
                paused_permissions: paused,
            },
        ] as Me['contexts'],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE, keys }],
    });
}

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

/** Mounts the app with the real guards, so /me decides which pages open. */
async function open(path: string, me: Me = studentMe(), locale: 'bn' | 'en' = 'bn') {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(me) }));
    const mounted = mountWithApp(Root, { locale, attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await settle();

    return mounted;
}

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

describe('learner pages', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setLearningApi(null);
        setGuardianApi(null);
        setAcademicApi(null);
        document.body.innerHTML = '';
    });

    it("home without a current class: suggests asking the teacher and keeps the child's own stars", async () => {
        const api = fakeLearningApi({
            home: vi
                .fn()
                .mockResolvedValue(
                    makeLearningHomeWithoutClass({ rewards: { stars_total: 0, streak: 0, studied_today: false } }),
                ),
        });
        setLearningApi(api);
        const { wrapper } = await open(base);

        expect(api.home).toHaveBeenCalledWith(INSTITUTE, expect.any(AbortSignal));
        expect(wrapper.get('h1').text()).toBe('শেখা');
        expect(wrapper.text()).toContain('তোমার শিক্ষককে জিজ্ঞেস করো');
        const summary = wrapper.get('[data-testid="reward-summary"]');
        expect(summary.text()).toContain('মোট ০টি তারা');
        expect(summary.text()).toContain('আজ তোমার প্রথম শেখার দিন হোক!');
        expect(summary.text()).not.toContain('নতুন করে শুরু');
        expect(summary.get('a').attributes('href')).toBe(`${base}/rewards`);
        // The learner navigation: learn, progress, rewards and my page.
        expect(wrapper.get('.panel-nav').text()).toContain('তারা ও ব্যাজ');
        expect(wrapper.find('.learn-subject').exists()).toBe(false);
    });

    it('home with a class: continue, offers, refreshers and subject cards; a refresher starts its review run', async () => {
        const api = fakeLearningApi({
            home: vi.fn().mockResolvedValue(
                makeLearningHome({
                    foundation_offers: [makeFoundationOffer()],
                    refreshers_due: [makeDueRefresher()],
                }),
            ),
            startReview: vi.fn().mockResolvedValue(makeLearningRun({ kind: 'review' })),
            run: vi.fn().mockResolvedValue(makeLearningRun({ kind: 'review' })),
        });
        setLearningApi(api);
        const { wrapper, router } = await open(base);

        expect(wrapper.get('[data-testid="reward-summary"]').text()).toContain('মোট ১৩টি তারা');
        expect(wrapper.get('[data-testid="reward-summary"]').text()).toContain('টানা ১ দিন শিখেছ');
        expect(wrapper.text()).toContain('যেখানে থেমেছিলে');
        expect(wrapper.find(`a[href="${base}/runs/${RUN_ID}"]`).exists()).toBe(true);
        expect(wrapper.get('[data-testid="foundation-offer"]').text()).toContain(
            'চলো দেখি “গুণ”-এর আগের কোন ধাপটা ঝালিয়ে নিলে সহজ হবে',
        );
        const subject = wrapper.get('.learn-subject');
        expect(subject.text()).toContain('গণিত');
        expect(subject.text()).toContain('২টি পাঠের ১টি শেষ');
        expect(subject.find(`a[href="${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}"]`).exists()).toBe(true);
        expect(wrapper.find(`a[href="${base}/progress"]`).exists()).toBe(true);

        const start = wrapper.findAll('button').find((button) => button.text() === 'ঝালাই শুরু করো (৩ মিনিট)');
        expect(start).toBeDefined();
        await start!.trigger('click');
        await settle();

        expect(api.startReview).toHaveBeenCalledWith(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, {
            request_key: expect.any(String),
            learning_concept_id: makeDueRefresher().concept.learning_concept_id,
        });
        await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe(`${base}/runs/${RUN_ID}`), {
            timeout: 5000,
        });
        await vi.waitFor(() => expect(api.run).toHaveBeenCalled(), { timeout: 5000 });
    });

    it("subject: keeps the page search in the address and shows each lesson's status", async () => {
        const api = fakeLearningApi({
            subject: vi
                .fn()
                .mockResolvedValueOnce(makeLearnerSubject())
                .mockResolvedValueOnce(makeLearnerSubject({ textbook_page: 28 })),
        });
        setLearningApi(api);
        const { wrapper, router } = await open(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`);

        expect(api.subject).toHaveBeenCalledWith(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, null, expect.any(AbortSignal));
        expect(wrapper.get('h1').text()).toBe('গণিত — তৃতীয় শ্রেণি');
        const lesson = wrapper.get(
            `a[href="${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}"]`,
        );
        expect(lesson.element.nextElementSibling?.textContent).toBe('চলছে');
        expect(wrapper.findAll('.library-status').map((status) => status.text())).toEqual(['চলছে', 'নতুন']);

        await wrapper.get('[data-testid="page-search"] input').setValue('২৮');
        await wrapper.get('[data-testid="page-search"]').trigger('submit');
        await settle();

        expect(router.currentRoute.value.query.textbook_page).toBe('28');
        expect(api.subject).toHaveBeenLastCalledWith(INSTITUTE, LEARNING_CLASS_SUBJECT_ID, 28, expect.any(AbortSignal));
    });

    it('launcher: starts the lesson and replaces its address with the run; a retry keeps the key', async () => {
        const api = fakeLearningApi({
            startLesson: vi
                .fn()
                .mockRejectedValueOnce(apiError(0, 'client.network_error'))
                .mockResolvedValueOnce(makeLearningRun()),
            run: vi.fn().mockResolvedValue(makeLearningRun()),
        });
        setLearningApi(api);
        const { wrapper, router } = await open(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}`,
        );
        const replace = vi.spyOn(router, 'replace');

        expect(api.startLesson).toHaveBeenCalledTimes(1);
        const retry = wrapper.findAll('button').find((button) => button.text() === 'আবার চেষ্টা করুন');
        expect(retry).toBeDefined();
        await retry!.trigger('click');
        await settle();

        expect(api.startLesson).toHaveBeenCalledTimes(2);
        const [first, second] = api.startLesson.mock.calls;
        expect(first!.slice(0, 3)).toEqual([INSTITUTE, LEARNING_CLASS_SUBJECT_ID, LEARNING_CONTENT_ID]);
        expect(second![3]).toEqual(first![3]);
        expect(first![3].request_key).toMatch(/^[0-9a-f-]{36}$/);
        expect(replace).toHaveBeenCalledWith({
            name: 'student-learn-run',
            params: { instituteId: INSTITUTE, runId: RUN_ID },
        });
        await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe(`${base}/runs/${RUN_ID}`), {
            timeout: 5000,
        });
        await vi.waitFor(() => expect(wrapper.find('[data-testid="lesson-player"]').exists()).toBe(true), {
            timeout: 5000,
        });
        expect(api.startLesson).toHaveBeenCalledTimes(2);
    });

    it('launcher: a start that arrives after the child has left never takes them to the run', async () => {
        let resolveStart!: (run: ReturnType<typeof makeLearningRun>) => void;
        const api = fakeLearningApi({
            startLesson: vi.fn().mockReturnValue(
                new Promise((resolve) => {
                    resolveStart = resolve;
                }),
            ),
            subject: vi.fn().mockResolvedValue(makeLearnerSubject()),
            run: vi.fn().mockResolvedValue(makeLearningRun()),
        });
        setLearningApi(api);
        const { router } = await open(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}`);
        expect(api.startLesson).toHaveBeenCalledTimes(1);

        // The child goes back to the subject while the start is still on its way.
        await router.push(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`);
        await settle();
        const replace = vi.spyOn(router, 'replace');

        resolveStart(makeLearningRun());
        await settle();

        expect(replace).not.toHaveBeenCalled();
        expect(router.currentRoute.value.fullPath).toBe(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`);
        expect(api.run).not.toHaveBeenCalled();
    });

    it('progress: lessons finished of placed and each idea with its state and refresher day', async () => {
        const api = fakeLearningApi({
            progress: vi.fn().mockResolvedValue(
                makeLearnerProgress({
                    subjects: [
                        {
                            class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                            subject: makeLearnerSubject().class_subject.subject,
                            lessons: { finished: 3, placed: 3 },
                            concepts: [
                                makeConceptProgress({ state: 'struggling', review_due_on: '2026-10-04' }),
                                makeConceptProgress({ concept: makeFoundationConcept(), state: 'learning' }),
                            ],
                        },
                        {
                            class_subject_id: 'CS-NO-LESSONS',
                            subject: makeLearnerSubject().class_subject.subject,
                            lessons: { finished: 0, placed: 0 },
                            concepts: [],
                        },
                    ],
                }),
            ),
        });
        setLearningApi(api);
        const { wrapper } = await open(`${base}/progress`);

        const subject = wrapper.get('[data-testid="progress-subject"]');
        expect(subject.text()).toContain('৩টি পাঠের ৩টি শেষ');
        const concepts = subject.findAll('.learn-concept');
        expect(concepts[0]!.text()).toContain('আরেকটু সাহায্য লাগবে');
        expect(concepts[0]!.text()).toContain('ঝালাই আগামীকাল');
        expect(concepts[1]!.text()).toContain('২য় শ্রেণির ধাপ');
        expect(subject.find('[data-testid="subject-no-lessons"]').exists()).toBe(false);
        // A subject without placed lessons says so, as on the learn home, never "0 of 0".
        const empty = wrapper.findAll('[data-testid="progress-subject"]')[1]!;
        expect(empty.get('[data-testid="subject-no-lessons"]').text()).toBe('এই বিষয়ের পাঠ এখনো তৈরি হচ্ছে।');
        expect(empty.text()).not.toContain('০টি পাঠের');
        expect(wrapper.text()).not.toMatch(/%|র‍্যাংক/);
    });

    it.each([
        ['with a class', makeLearnerRewards()],
        ['without a class', makeLearnerRewards({ stars: { total: 4, this_week: 0, recent: [] }, badges: [] })],
    ])("rewards page %s shows the child's own stars, days in a row and badges", async (_, rewards) => {
        const api = fakeLearningApi({ rewards: vi.fn().mockResolvedValue(rewards) });
        setLearningApi(api);
        const { wrapper } = await open(`${base}/rewards`);

        expect(api.rewards).toHaveBeenCalledWith(INSTITUTE, expect.any(AbortSignal));
        expect(wrapper.get('h1').text()).toBe('আমার তারা ও ব্যাজ');
        expect(wrapper.get('[data-testid="star-total"] .star-total__number').text()).toBe(
            rewards.stars.total === 13 ? '১৩' : '৪',
        );
        expect(wrapper.find('[data-testid="streak-strip"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="badge-grid"]').exists()).toBe(true);
        expect(wrapper.text()).not.toMatch(/র‍্যাংক|মেধাক্রম|প্রথম হয়েছ/);
    });

    it('walk page: shows the path and starts the next step, which opens its run', async () => {
        const api = fakeLearningApi({
            remediation: vi.fn().mockResolvedValue(makeRemediation()),
            startRemediationStep: vi.fn().mockResolvedValue({
                run: makeLearningRun({ id: RUN_ID, remediation_id: REMEDIATION_ID }),
                remediation: makeRemediation(),
            }),
            run: vi.fn().mockResolvedValue(makeLearningRun({ remediation_id: REMEDIATION_ID })),
        });
        setLearningApi(api);
        const { wrapper, router } = await open(`${base}/remediations/${REMEDIATION_ID}`);

        expect(
            wrapper.findAll('[data-testid="remediation-path"] li').map((step) => step.text().replace(/\s+/g, ' ')),
        ).toEqual(['আগে নামতা', 'তারপর গুণ']);
        expect(wrapper.text()).toContain('নামতা নিয়ে দুটি ছোট প্রশ্ন');

        await wrapper.get('[data-testid="remediation-start"]').trigger('click');
        await settle();

        expect(api.startRemediationStep).toHaveBeenCalledWith(INSTITUTE, REMEDIATION_ID, {
            request_key: expect.any(String),
        });
        await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe(`${base}/runs/${RUN_ID}`), {
            timeout: 5000,
        });
        await vi.waitFor(() => expect(api.run).toHaveBeenCalled(), { timeout: 5000 });
    });

    it('walk page: an earlier idea about to be probed is shown as the first step before the server lists it', async () => {
        // At a probe the walk's path is the root only: the probed idea becomes a frame when the probe fails.
        setLearningApi(
            fakeLearningApi({ remediation: vi.fn().mockResolvedValue(makeRemediation({ path: [makeConceptRef()] })) }),
        );
        const { wrapper } = await open(`${base}/remediations/${REMEDIATION_ID}`);

        const steps = wrapper.findAll('[data-testid="remediation-path"] li');
        expect(steps.map((step) => step.text().replace(/\s+/g, ' '))).toEqual(['আগে নামতা', 'তারপর গুণ']);
        expect(steps[0]!.attributes('aria-current')).toBe('step');
    });

    it('walk page: "stop for now" asks first, and an ended walk says why', async () => {
        const api = fakeLearningApi({
            remediation: vi.fn().mockResolvedValue(makeRemediation()),
            leaveRemediation: vi
                .fn()
                .mockResolvedValue(makeRemediation({ status: 'abandoned', resolution: 'left', next: null })),
        });
        setLearningApi(api);
        const { wrapper } = await open(`${base}/remediations/${REMEDIATION_ID}`);

        await wrapper.get('[data-testid="remediation-leave"]').trigger('click');
        expect(api.leaveRemediation).not.toHaveBeenCalled();
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('এখনকার মতো থামাবে?');
        await dialog.get('form').trigger('submit');
        await settle();

        expect(api.leaveRemediation).toHaveBeenCalledTimes(1);
        expect(wrapper.get('[data-testid="remediation-resolution"]').text()).toBe('এখনকার মতো থামানো হয়েছে।');
        expect(wrapper.find('[data-testid="remediation-start"]').exists()).toBe(false);
    });

    it('workspace: a learning card with the link when permitted', async () => {
        setGuardianApi(fakeGuardianApi({ getStudentWorkspace: vi.fn().mockResolvedValue(workspace) }));
        setAcademicApi(fakeAcademicApi({ myEnrollment: vi.fn().mockResolvedValue(makeStudentAcademic()) }));
        const { wrapper } = await open(`/student/${INSTITUTE}`);

        const link = wrapper.get('[data-testid="workspace-learn"]');
        expect(link.text()).toBe('শিখতে চলো');
        expect(link.attributes('href')).toBe(base);
        expect(wrapper.text()).not.toContain('পাঠ ও অগ্রগতির তথ্য এখনো ভিটিএইচ-এ নেই।');
    });

    it('workspace: a paused note instead of the link while the institute has paused learning', async () => {
        setGuardianApi(fakeGuardianApi({ getStudentWorkspace: vi.fn().mockResolvedValue(workspace) }));
        setAcademicApi(fakeAcademicApi({ myEnrollment: vi.fn().mockResolvedValue(makeStudentAcademic()) }));
        const { wrapper } = await open(
            `/student/${INSTITUTE}`,
            studentMe(['institute.student_workspace.view'], ['institute.learning.use']),
        );

        expect(wrapper.find('[data-testid="workspace-learn"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('তোমার প্রতিষ্ঠান এখন শেখার অংশটি বন্ধ রেখেছে।');
    });

    it('workspace: no learning card without the permission and without a pause', async () => {
        setGuardianApi(fakeGuardianApi({ getStudentWorkspace: vi.fn().mockResolvedValue(workspace) }));
        setAcademicApi(fakeAcademicApi({ myEnrollment: vi.fn().mockResolvedValue(makeStudentAcademic()) }));
        const { wrapper } = await open(`/student/${INSTITUTE}`, studentMe(['institute.student_workspace.view']));

        expect(wrapper.find('#student-learning').exists()).toBe(false);
    });
});
