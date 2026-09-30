import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import type { AnswerResult, CheckQuestionView, CheckRound, LearningRun } from '@/api/learning';
import LessonPlayer from '@/components/learning/LessonPlayer.vue';
import { setLearningApi } from '@/composables/useLearningApi';
import { apiError } from '@/test-utils/auth';
import {
    fakeLearningApi,
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_CONTENT_ID,
    LEARNING_INSTITUTE_ID,
    makeAnswerResult,
    makeBadgeView,
    makeCheckQuestion,
    makeCheckRound,
    makeConfusionResult,
    makeConceptRef,
    makeDeliveredVariant,
    makeLearningRun,
    makeReviewedQuestion,
    makeRewardDelta,
    makeRunResult,
    makeRunState,
    REMEDIATION_ID,
    RUN_ID,
} from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

/*
 * The slide player is replaced by a stand-in that shows which deck it plays
 * and in which mode, lets the test pick a mode as the start card would, and
 * renders the end-card slot.
 */
const pauses = vi.hoisted(() => ({ count: 0, decks: 0 }));

vi.mock('@/components/slides/SlidePlayer.vue', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        default: defineComponent({
            name: 'SlidePlayer',
            props: ['variant', 'lang', 'mode', 'labels'],
            emits: ['update:mode', 'ended'],
            setup(props, { emit, expose, slots }) {
                // Each deck the player starts is a new instance: count them.
                pauses.decks++;
                expose({ pause: () => pauses.count++ });

                return () =>
                    h(
                        'div',
                        {
                            'data-testid': 'slide-player',
                            'data-variant': props.variant.variant,
                            'data-mode': props.mode ?? 'none',
                            lang: props.lang,
                        },
                        [
                            h('button', {
                                type: 'button',
                                'data-testid': 'fake-manual',
                                onClick: () => emit('update:mode', 'manual'),
                            }),
                            h('div', { class: 'fake-end' }, slots.end?.()),
                        ],
                    );
            },
        }),
    };
});

const base = `/student/${LEARNING_INSTITUTE_ID}/learn`;

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((yes, no) => {
        resolve = yes;
        reject = no;
    });

    return { promise, resolve, reject };
}

function mountPlayer(run: LearningRun) {
    return mountWithApp(LessonPlayer, {
        props: { run, instituteId: LEARNING_INSTITUTE_ID },
        attachTo: document.body,
    }).wrapper;
}

const byTestId = (wrapper: VueWrapper, id: string) => wrapper.find(`[data-testid="${id}"]`);
const stage = (wrapper: VueWrapper) => byTestId(wrapper, 'lesson-player').attributes('data-stage');

/** An open round 1 whose first `answered` questions have answers. */
function round(answered = 0, overrides: Partial<CheckRound> = {}): CheckRound {
    const fresh = makeCheckRound();

    return {
        ...fresh,
        questions: fresh.questions.map((question, index) =>
            index < answered
                ? {
                      ...question,
                      answer: { option_key: 1, number: null, arrangement: null, correct: false, feedback: null },
                  }
                : question,
        ),
        ...overrides,
    };
}

function checkingRun(overrides: Partial<LearningRun> = {}): LearningRun {
    return makeLearningRun({ status: 'checking', rounds_used: 1, round: round(), ...overrides });
}

function answered(correct: boolean, feedback: string | null = null): CheckQuestionView {
    return makeCheckQuestion('choice', {
        answer: { option_key: correct ? 2 : 1, number: null, arrangement: null, correct, feedback },
    });
}

async function chooseAndSubmit(wrapper: VueWrapper, index = 0): Promise<void> {
    await wrapper.findAll('[data-testid="game-choice"] input[type="radio"]')[index]!.setValue(true);
    await byTestId(wrapper, 'check-submit').trigger('click');
    await flushPromises();
}

describe('LessonPlayer', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        pauses.count = 0;
        pauses.decks = 0;
    });

    afterEach(() => {
        setLearningApi(null);
        vi.useRealTimers();
        document.body.innerHTML = '';
    });

    it('plays the current explanation in the slide player with the play mode the child chose', async () => {
        const api = fakeLearningApi({ explainAgain: vi.fn().mockResolvedValue(makeConfusionResult()) });
        setLearningApi(api);
        const wrapper = mountPlayer(makeLearningRun());

        expect(stage(wrapper)).toBe('explaining');
        expect(byTestId(wrapper, 'slide-player').attributes('data-variant')).toBe('primary');
        expect(byTestId(wrapper, 'slide-player').attributes('data-mode')).toBe('none');
        expect(byTestId(wrapper, 'variant-heading').text()).toBe('পাঠের ব্যাখ্যা');

        await byTestId(wrapper, 'fake-manual').trigger('click');
        expect(byTestId(wrapper, 'slide-player').attributes('data-mode')).toBe('manual');

        // "I didn't understand": the next variant's deck, announced, in the same mode, with focus on the heading.
        await byTestId(wrapper, 'explain-again').trigger('click');
        await flushPromises();

        expect(pauses.count).toBe(1);
        expect(api.explainAgain).toHaveBeenCalledWith(LEARNING_INSTITUTE_ID, RUN_ID, {
            request_key: expect.any(String),
            from_variant: 'primary',
            block_lineage_id: null,
        });
        expect(byTestId(wrapper, 'slide-player').attributes('data-variant')).toBe('drawing');
        expect(byTestId(wrapper, 'slide-player').attributes('data-mode')).toBe('manual');
        expect(wrapper.get('.variant-notice').text()).toBe('এবার অন্যভাবে বলি');
        expect(wrapper.get('.variant-notice').attributes('aria-live')).toBe('polite');
        expect(document.activeElement).toBe(byTestId(wrapper, 'variant-heading').element);
        expect(byTestId(wrapper, 'variant-heading').text()).toBe('ছবি এঁকে');
    });

    it('starts the deck again at slide 1 when "I didn\'t understand" returns the same explanation', async () => {
        // A lesson with only its primary explanation: L7 keeps delivering primary (VariantSequence).
        const api = fakeLearningApi({
            explainAgain: vi
                .fn()
                .mockResolvedValue(
                    makeConfusionResult({ run: makeRunState(), variant: makeDeliveredVariant('primary') }),
                ),
        });
        setLearningApi(api);
        const wrapper = mountPlayer(makeLearningRun());
        await byTestId(wrapper, 'fake-manual').trigger('click');
        expect(pauses.decks).toBe(1);

        await byTestId(wrapper, 'explain-again').trigger('click');
        await flushPromises();

        expect(byTestId(wrapper, 'slide-player').attributes('data-variant')).toBe('primary');
        expect(byTestId(wrapper, 'slide-player').attributes('data-mode')).toBe('manual');
        expect(pauses.decks).toBe(2);
        expect(wrapper.get('.variant-notice').text()).toBe('এবার অন্যভাবে বলি');

        // Again, also from the end card's copy of the button.
        await wrapper.get('.fake-end .learn-explain-bar button').trigger('click');
        await flushPromises();
        expect(api.explainAgain).toHaveBeenCalledTimes(2);
        expect(pauses.decks).toBe(3);
    });

    it('offers no help before the first tap, then help alongside a button that stays', async () => {
        setLearningApi(fakeLearningApi());
        const plain = mountPlayer(makeLearningRun());
        expect(byTestId(plain, 'help-card').exists()).toBe(false);
        plain.unmount();

        const helped = mountPlayer(makeLearningRun({ all_variants_seen: true, help: { kind: 'ask_adult' } }));
        expect(byTestId(helped, 'help-card').text()).toContain('বড় কাউকে বা শিক্ষককে জিজ্ঞেস করো');
        expect(byTestId(helped, 'explain-again').exists()).toBe(true);
    });

    it('sends the next round number with "show me" and opens the round, with no correctness shown', async () => {
        const api = fakeLearningApi({
            check: vi.fn().mockResolvedValue(makeRunState({ status: 'checking', rounds_used: 1, round: round() })),
        });
        setLearningApi(api);
        const wrapper = mountPlayer(makeLearningRun());

        await byTestId(wrapper, 'show-me').trigger('click');
        await flushPromises();

        expect(pauses.count).toBe(1);
        expect(api.check).toHaveBeenCalledWith(LEARNING_INSTITUTE_ID, RUN_ID, {
            request_key: expect.any(String),
            round_number: 1,
        });
        expect(stage(wrapper)).toBe('checking');
        expect(wrapper.get('.learn-round__counter').text()).toBe('প্রশ্ন ১ / ৩');
        expect(byTestId(wrapper, 'check-question').attributes('data-type')).toBe('choice');
        expect(byTestId(wrapper, 'answer-feedback').exists()).toBe(false);
        expect(byTestId(wrapper, 'celebration').exists()).toBe(false);
        expect(wrapper.find('.is-right, .is-correct').exists()).toBe(false);
    });

    it('keeps "I\'ve read it" aria-disabled until the reading time has passed, and sends nothing before', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        const api = fakeLearningApi({
            check: vi.fn().mockResolvedValue(
                makeRunState({
                    status: 'completed',
                    outcome: 'read',
                    has_questions: false,
                    result: makeRunResult(),
                }),
            ),
        });
        setLearningApi(api);
        const wrapper = mountPlayer(makeLearningRun({ has_questions: false, read_wait_ms: 5000 }));

        const finish = byTestId(wrapper, 'finish-reading');
        expect(finish.text()).toBe('পড়া শেষ');
        expect(finish.attributes('aria-disabled')).toBe('true');
        expect(finish.attributes('disabled')).toBeUndefined();
        expect(byTestId(wrapper, 'show-me').exists()).toBe(false);
        expect(document.getElementById(finish.attributes('aria-describedby')!)?.textContent).toBe(
            'আগে স্লাইডগুলো দেখে নাও',
        );

        await finish.trigger('click');
        await flushPromises();
        expect(api.check).not.toHaveBeenCalled();

        vi.advanceTimersByTime(5000);
        await flushPromises();
        expect(byTestId(wrapper, 'finish-reading').attributes('aria-disabled')).toBeUndefined();

        await byTestId(wrapper, 'finish-reading').trigger('click');
        await flushPromises();
        expect(api.check).toHaveBeenCalledWith(LEARNING_INSTITUTE_ID, RUN_ID, {
            request_key: expect.any(String),
            round_number: 1,
        });
        expect(stage(wrapper)).toBe('completed');
    });

    it('celebrates a right answer with the stars of its own correct_answer award only', async () => {
        const api = fakeLearningApi({
            answer: vi.fn().mockResolvedValue(
                makeAnswerResult({
                    question: answered(true),
                    run: makeRunState({ status: 'checking', rounds_used: 1, round: round(1) }),
                }),
            ),
        });
        setLearningApi(api);
        const wrapper = mountPlayer(checkingRun());

        await chooseAndSubmit(wrapper, 1);

        expect(api.answer).toHaveBeenCalledWith(LEARNING_INSTITUTE_ID, RUN_ID, {
            request_key: expect.any(String),
            run_question_id: makeCheckQuestion('choice').id,
            option_key: 2,
        });
        const celebration = byTestId(wrapper, 'celebration');
        expect(celebration.attributes('role')).toBe('status');
        expect(celebration.text()).toContain('ঠিক হয়েছে!');
        expect(celebration.text()).toContain('+১ তারা!');
        expect(document.activeElement).toBe(celebration.element);
        expect(byTestId(wrapper, 'next-question').text()).toBe('পরের প্রশ্ন');

        await byTestId(wrapper, 'next-question').trigger('click');
        expect(wrapper.get('.learn-round__counter').text()).toBe('প্রশ্ন ২ / ৩');
        expect(byTestId(wrapper, 'check-question').attributes('data-type')).toBe('number');
    });

    it("clears the last answer's feedback once the result is shown: completion stars appear only in the result", async () => {
        setLearningApi(
            fakeLearningApi({
                answer: vi.fn().mockResolvedValue(
                    makeAnswerResult({
                        question: answered(true),
                        run: makeRunState({
                            status: 'completed',
                            outcome: 'passed',
                            rounds_used: 1,
                            round: { ...round(3), status: 'passed' },
                            result: makeRunResult(),
                        }),
                        rewards: makeRewardDelta({ stars: 3, awards: [{ reason: 'lesson_finished', amount: 3 }] }),
                    }),
                ),
            }),
        );
        const wrapper = mountPlayer(checkingRun());

        await chooseAndSubmit(wrapper, 1);

        expect(stage(wrapper)).toBe('completed');
        // No per-question line ("no star for this question") above "+3 stars!".
        expect(byTestId(wrapper, 'celebration').exists()).toBe(false);
        expect(byTestId(wrapper, 'answer-feedback').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('এবার এই প্রশ্নে তারা নেই');
        expect(byTestId(wrapper, 'run-rewards').text()).toContain('পাঠ শেষ: +৩');
        expect(document.activeElement).toBe(wrapper.get('#run-result-title').element);
    });

    it('shows completion stars and new badges only in the completed view, also after a mistake closes a passed round', async () => {
        setLearningApi(
            fakeLearningApi({
                answer: vi.fn().mockResolvedValue(
                    makeAnswerResult({
                        question: answered(false, 'সাতটি নয়, আবার গুনে দেখো।'),
                        run: makeRunState({
                            status: 'completed',
                            outcome: 'passed',
                            rounds_used: 1,
                            round: { ...round(3), status: 'passed' },
                            result: makeRunResult(),
                            review: [makeReviewedQuestion()],
                            review_withheld: 1,
                        }),
                        rewards: makeRewardDelta({
                            stars: 3,
                            awards: [{ reason: 'lesson_finished', amount: 3 }],
                            badges: [makeBadgeView()],
                        }),
                    }),
                ),
            }),
        );
        const wrapper = mountPlayer(checkingRun());

        await chooseAndSubmit(wrapper, 0);

        expect(stage(wrapper)).toBe('completed');
        // The mistake's feedback gives way to the result; its reason is in the answer review.
        expect(byTestId(wrapper, 'answer-feedback').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('এখনো হয়নি — চলো কারণটা দেখি');
        expect(byTestId(wrapper, 'celebration').exists()).toBe(false);
        expect(document.activeElement).toBe(wrapper.get('#run-result-title').element);
        // No simpler explanation once the run is complete.
        expect(byTestId(wrapper, 'simpler-after-mistake').exists()).toBe(false);

        const rewards = byTestId(wrapper, 'run-rewards');
        expect(rewards.text()).toContain('+৫ তারা!');
        expect(rewards.text()).toContain('পাঠ শেষ: +৩');
        expect(rewards.text()).toContain('নতুন ব্যাজ: প্রথম পাঠ শেষ');
        expect(byTestId(wrapper, 'run-result').text()).toContain('দারুণ! তুমি পাঠটা বুঝে গেছ');

        const review = byTestId(wrapper, 'run-review');
        expect(review.text()).toContain('উত্তরগুলো আজকের দিন শেষ হওয়া পর্যন্ত এখানে দেখা যাবে।');
        expect(review.text()).toContain('তিনটি করে চার সারি মানে ১২।');
        expect(byTestId(wrapper, 'review-later').text()).toBe(
            'কয়েকটি প্রশ্নের উত্তর পরে দেখাব — প্রশ্নগুলো তোমার আরেকটি খোলা পাঠে অপেক্ষা করছে',
        );
        expect(byTestId(wrapper, 'next-step').exists()).toBe(true);
    });

    it('offers a simpler explanation after a mistake, shows it inside the round, then returns to the next question', async () => {
        const stillChecking = makeRunState({ status: 'checking', rounds_used: 1, round: round(1) });
        const api = fakeLearningApi({
            answer: vi.fn().mockResolvedValue(
                makeAnswerResult({
                    question: answered(false, 'আবার গুনে দেখো।'),
                    run: stillChecking,
                    rewards: makeRewardDelta(),
                }),
            ),
            explainAgain: vi.fn().mockResolvedValue(
                makeConfusionResult({
                    run: { ...stillChecking, current_variant: 'drawing', variants_seen: ['primary', 'drawing'] },
                    variant: makeDeliveredVariant('drawing'),
                }),
            ),
        });
        setLearningApi(api);
        const wrapper = mountPlayer(checkingRun());

        await chooseAndSubmit(wrapper, 0);

        expect(byTestId(wrapper, 'answer-feedback').text()).toContain('আবার গুনে দেখো।');
        expect(byTestId(wrapper, 'lesson-again').exists()).toBe(false);
        const simpler = byTestId(wrapper, 'simpler-after-mistake');
        expect(simpler.text()).toBe('আরও সহজ করে বুঝি');

        await simpler.trigger('click');
        await flushPromises();

        expect(api.explainAgain).toHaveBeenCalledWith(LEARNING_INSTITUTE_ID, RUN_ID, {
            request_key: expect.any(String),
            from_variant: 'primary',
            block_lineage_id: null,
        });
        expect(stage(wrapper)).toBe('checking');
        expect(byTestId(wrapper, 'lesson-player').attributes('data-substage')).toBe('explain');
        expect(byTestId(wrapper, 'slide-player').attributes('data-variant')).toBe('drawing');
        expect(wrapper.get('.variant-notice').text()).toBe('এবার অন্যভাবে বলি');
        expect(document.activeElement).toBe(byTestId(wrapper, 'variant-heading').element);

        await byTestId(wrapper, 'back-to-questions').trigger('click');
        await flushPromises();

        expect(byTestId(wrapper, 'lesson-player').attributes('data-substage')).toBeUndefined();
        expect(wrapper.get('.learn-round__counter').text()).toBe('প্রশ্ন ২ / ৩');
        expect(byTestId(wrapper, 'check-question').attributes('data-type')).toBe('number');
    });

    it('links a check-only review to its lesson after a mistake, never posting L7, and a probe to neither', async () => {
        const wrong = (kind: 'review' | 'probe') =>
            makeAnswerResult({
                question: answered(false, 'আবার ভাবো।'),
                run: makeRunState({
                    kind,
                    mode: 'check_only',
                    status: 'checking',
                    rounds_used: 1,
                    max_rounds: 1,
                    current_variant: null,
                    focus_concept: makeConceptRef(),
                    round: round(1),
                }),
                rewards: makeRewardDelta(),
            });
        const checkOnly = (kind: 'review' | 'probe') =>
            makeLearningRun({
                kind,
                mode: 'check_only',
                status: 'checking',
                rounds_used: 1,
                max_rounds: 1,
                lesson: null,
                current_variant: null,
                available_variants: [],
                variants_seen: [],
                next_variant: null,
                focus_concept: makeConceptRef(),
                round: round(),
            });

        const api = fakeLearningApi({ answer: vi.fn().mockResolvedValue(wrong('review')) });
        setLearningApi(api);
        const review = mountPlayer(checkOnly('review'));
        expect(review.get('h2.lesson-player__heading').text()).toBe('চলো দেখি গুণ কতটা মনে আছে');
        await chooseAndSubmit(review, 0);

        const link = byTestId(review, 'lesson-again');
        expect(link.text()).toBe('পাঠটা আবার দেখি');
        expect(link.attributes('href')).toBe(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}`,
        );
        expect(byTestId(review, 'simpler-after-mistake').exists()).toBe(false);
        expect(api.explainAgain).not.toHaveBeenCalled();
        review.unmount();

        setLearningApi(fakeLearningApi({ answer: vi.fn().mockResolvedValue(wrong('probe')) }));
        const probe = mountPlayer(checkOnly('probe'));
        await chooseAndSubmit(probe, 0);

        expect(byTestId(probe, 'answer-feedback').text()).toContain('আবার ভাবো।');
        expect(byTestId(probe, 'lesson-again').exists()).toBe(false);
        expect(byTestId(probe, 'simpler-after-mistake').exists()).toBe(false);
    });

    it('explains again after a round that was not passed, merging a variant the lesson did not have yet', async () => {
        const result: AnswerResult = makeAnswerResult({
            question: answered(false),
            run: makeRunState({
                status: 'explaining',
                rounds_used: 1,
                current_variant: 'drawing',
                variants_seen: ['primary', 'drawing'],
                round: { ...round(3), status: 'not_yet' },
            }),
            variant: makeDeliveredVariant('drawing'),
            rewards: makeRewardDelta(),
        });
        // The same body again, as a replay would return it: the client never sees the replay header.
        setLearningApi(fakeLearningApi({ answer: vi.fn().mockResolvedValue(structuredClone(result)) }));
        const run = checkingRun();
        expect(run.lesson?.variants.map((entry) => entry.variant)).toEqual(['primary']);
        const wrapper = mountPlayer(run);

        await chooseAndSubmit(wrapper, 0);

        expect(stage(wrapper)).toBe('explaining');
        expect(byTestId(wrapper, 'slide-player').attributes('data-variant')).toBe('drawing');
        expect(wrapper.get('.variant-notice').text()).toBe('চলো, আরেকভাবে বুঝি');
        expect(document.activeElement).toBe(byTestId(wrapper, 'variant-heading').element);
        expect(byTestId(wrapper, 'show-me').exists()).toBe(true);
    });

    it('shows the next step of a completed run', () => {
        setLearningApi(fakeLearningApi());
        const wrapper = mountPlayer(
            makeLearningRun({
                status: 'completed',
                outcome: 'passed',
                result: makeRunResult({
                    next: {
                        type: 'next_lesson',
                        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                        content_id: LEARNING_CONTENT_ID,
                        title: 'ভাগের পাঠ',
                        lang: 'bn',
                    },
                }),
            }),
        );

        const next = byTestId(wrapper, 'next-step');
        expect(next.text()).toContain('পরের পাঠ: ভাগের পাঠ');
        expect(next.get('a').attributes('href')).toBe(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}`,
        );
        // Nothing to review today: no review card.
        expect(byTestId(wrapper, 'run-review').exists()).toBe(false);
    });

    it.each([
        ['idle', 'অনেকক্ষণ বিরতির পর এই পাঠটি বন্ধ হয়ে গেছে। আবার শুরু করো।'],
        ['enrollment_changed', 'তোমার শ্রেণি বদলেছে, তাই এই পাঠটি বন্ধ হয়েছে।'],
        ['content_unplaced', 'এই পাঠটি এখন আর তোমার বইয়ের তালিকায় নেই।'],
    ] as const)('explains an expired run closed for %s and links to start again', (reason, text) => {
        setLearningApi(fakeLearningApi());
        const wrapper = mountPlayer(makeLearningRun({ status: 'expired', closed_reason: reason }));

        expect(stage(wrapper)).toBe('expired');
        expect(wrapper.text()).toContain(text);
        expect(
            wrapper
                .find(`a[href="${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}"]`)
                .exists(),
        ).toBe(true);
        expect(byTestId(wrapper, 'slide-player').exists()).toBe(false);
    });

    it('shows no lesson text for withdrawn content', () => {
        setLearningApi(fakeLearningApi());
        const wrapper = mountPlayer(
            makeLearningRun({
                status: 'expired',
                closed_reason: 'content_withdrawn',
                content_withdrawn: true,
                title: '',
                lesson: null,
                available_variants: [],
                variants_seen: [],
                current_variant: null,
                next_variant: null,
            }),
        );

        expect(stage(wrapper)).toBe('withdrawn');
        expect(wrapper.text()).toContain('এই পাঠটি সরিয়ে নেওয়া হয়েছে। বিষয়ের পাতা থেকে অন্য পাঠ বেছে নাও।');
        expect(wrapper.text()).not.toContain('পরীক্ষামূলক গুণের পাঠ');
        expect(byTestId(wrapper, 'slide-player').exists()).toBe(false);
        expect(wrapper.find(`a[href="${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}"]`).exists()).toBe(true);
    });

    it('names a walk run’s concept as what the walk is on now, never as an earlier step (it may be the root)', () => {
        setLearningApi(fakeLearningApi());
        const wrapper = mountPlayer(
            makeLearningRun({ remediation_id: REMEDIATION_ID, focus_concept: makeConceptRef() }),
        );

        const banner = wrapper.get('.lesson-player__banner');
        expect(banner.text()).toBe('আগের ধাপে ফিরে দেখা · এখন: গুণ');
        expect(banner.text()).not.toContain('আগের ধাপ: গুণ');
        expect(banner.get('a').attributes('href')).toBe(`${base}/remediations/${REMEDIATION_ID}`);
    });

    describe('pending writes', () => {
        it('sends one confusion for a double click and disables the controls until the answer arrives', async () => {
            const pending = deferred<ReturnType<typeof makeConfusionResult>>();
            const api = fakeLearningApi({ explainAgain: vi.fn().mockReturnValue(pending.promise) });
            setLearningApi(api);
            const wrapper = mountPlayer(makeLearningRun());

            await byTestId(wrapper, 'explain-again').trigger('click');
            await byTestId(wrapper, 'explain-again').trigger('click');
            await byTestId(wrapper, 'show-me').trigger('click');

            expect(api.explainAgain).toHaveBeenCalledTimes(1);
            expect(api.check).not.toHaveBeenCalled();
            for (const id of ['explain-again', 'show-me']) {
                expect(byTestId(wrapper, id).attributes('disabled')).toBeDefined();
                expect(byTestId(wrapper, id).attributes('aria-disabled')).toBe('true');
            }

            pending.resolve(makeConfusionResult());
            await flushPromises();
            expect(byTestId(wrapper, 'explain-again').attributes('disabled')).toBeUndefined();
        });

        it('sends one round request for a double click on "show me"', async () => {
            const pending = deferred<ReturnType<typeof makeRunState>>();
            const api = fakeLearningApi({ check: vi.fn().mockReturnValue(pending.promise) });
            setLearningApi(api);
            const wrapper = mountPlayer(makeLearningRun());

            await byTestId(wrapper, 'show-me').trigger('click');
            await byTestId(wrapper, 'show-me').trigger('click');

            expect(api.check).toHaveBeenCalledTimes(1);
            expect(byTestId(wrapper, 'show-me').attributes('aria-disabled')).toBe('true');
            pending.resolve(makeRunState({ status: 'checking', rounds_used: 1, round: round() }));
            await flushPromises();
            expect(stage(wrapper)).toBe('checking');
        });

        it('sends one answer for a double submit', async () => {
            const pending = deferred<AnswerResult>();
            const api = fakeLearningApi({ answer: vi.fn().mockReturnValue(pending.promise) });
            setLearningApi(api);
            const wrapper = mountPlayer(checkingRun());

            await wrapper.findAll('[data-testid="game-choice"] input[type="radio"]')[1]!.setValue(true);
            await byTestId(wrapper, 'check-submit').trigger('click');
            await byTestId(wrapper, 'check-submit').trigger('click');
            await wrapper.get('form[data-testid="check-question"]').trigger('submit');

            expect(api.answer).toHaveBeenCalledTimes(1);
            expect(byTestId(wrapper, 'check-submit').attributes('disabled')).toBeDefined();
            expect(byTestId(wrapper, 'check-submit').attributes('aria-disabled')).toBe('true');
            pending.resolve(
                makeAnswerResult({
                    question: answered(true),
                    run: makeRunState({ status: 'checking', rounds_used: 1, round: round(1) }),
                }),
            );
            await flushPromises();
            expect(byTestId(wrapper, 'celebration').exists()).toBe(true);
        });

        it('sends a changed answer under a new key after a lost reply, and a retry of the same answer under the old one', async () => {
            const api = fakeLearningApi({
                answer: vi
                    .fn()
                    .mockRejectedValueOnce(apiError(0, 'client.network_error'))
                    .mockRejectedValueOnce(apiError(0, 'client.network_error'))
                    .mockResolvedValueOnce(
                        makeAnswerResult({
                            question: answered(true),
                            run: makeRunState({ status: 'checking', rounds_used: 1, round: round(1) }),
                        }),
                    ),
            });
            setLearningApi(api);
            const wrapper = mountPlayer(checkingRun());

            await chooseAndSubmit(wrapper, 1);
            expect(wrapper.find('[role="alert"]').exists()).toBe(true);
            await chooseAndSubmit(wrapper, 1);
            await chooseAndSubmit(wrapper, 0);

            const keys = api.answer.mock.calls.map((call) => call[2].request_key);
            expect(api.answer.mock.calls.map((call) => call[2].option_key)).toEqual([2, 2, 1]);
            expect(keys[1]).toBe(keys[0]);
            expect(keys[2]).not.toBe(keys[0]);
            expect(byTestId(wrapper, 'celebration').exists()).toBe(true);
        });

        it('reloads the run after 422 key_reused instead of refusing every later submit', async () => {
            const recorded = makeLearningRun({ status: 'checking', rounds_used: 1, round: round(1) });
            const api = fakeLearningApi({
                answer: vi.fn().mockRejectedValue(apiError(422, 'learning.key_reused')),
                run: vi.fn().mockResolvedValue(recorded),
            });
            setLearningApi(api);
            const wrapper = mountPlayer(checkingRun());
            expect(byTestId(wrapper, 'check-question').attributes('data-type')).toBe('choice');

            await chooseAndSubmit(wrapper, 1);

            expect(api.run).toHaveBeenCalledTimes(1);
            expect(wrapper.find('[role="alert"]').exists()).toBe(false);
            expect(wrapper.get('.lesson-player__note').text()).toBe(
                'কিছু একটা গোলমাল হয়েছিল, তাই আবার মিলিয়ে দেখেছি। এখান থেকে চালিয়ে যাও।',
            );
            // The recorded answer closed question 1: the child carries on with question 2.
            expect(wrapper.get('.learn-round__counter').text()).toBe('প্রশ্ন ২ / ৩');
        });

        it('reloads the run once after a 409 invalid_step and explains gently in a status region', async () => {
            const current = makeLearningRun({ status: 'checking', rounds_used: 1, round: round() });
            const api = fakeLearningApi({
                check: vi.fn().mockRejectedValue(apiError(409, 'learning_run.invalid_step')),
                run: vi.fn().mockResolvedValue(current),
            });
            setLearningApi(api);
            const wrapper = mountPlayer(makeLearningRun());

            await byTestId(wrapper, 'show-me').trigger('click');
            await flushPromises();

            expect(api.run).toHaveBeenCalledTimes(1);
            expect(api.run).toHaveBeenCalledWith(LEARNING_INSTITUTE_ID, RUN_ID);
            const note = wrapper.get('.lesson-player__note');
            expect(note.attributes('role')).toBe('status');
            expect(note.text()).toBe('পাতাটা একটু পুরোনো হয়ে গিয়েছিল, তাই নতুন করে দেখাচ্ছি।');
            expect(wrapper.find('[role="alert"]').exists()).toBe(false);
            expect(stage(wrapper)).toBe('checking');
        });
    });
});
