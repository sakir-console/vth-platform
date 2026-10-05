import { type Mock, vi } from 'vitest';

import type {
    AnswerResult,
    BadgeView,
    CheckQuestionType,
    CheckQuestionView,
    CheckRound,
    ConceptProgress,
    ConceptRef,
    ConfusionResult,
    DeliveredVariant,
    DueRefresher,
    FoundationOffer,
    GuardianChildLearning,
    LearnerClass,
    LearnerProgress,
    LearnerRewards,
    LearnerSubject,
    LearnerSubjectRow,
    LearningApi,
    LearningHome,
    LearningRun,
    LearningRunState,
    LearnerMisconception,
    MistakeProgress,
    PracticeOffer,
    Remediation,
    RemediationStepStart,
    RemediationSummary,
    ReviewedQuestion,
    RewardDelta,
    RunResult,
    RunSummary,
} from '@/api/learning';

import {
    CONCEPT_ID,
    fixtureId,
    LESSON_CONTENT_ID,
    LIBRARY_CLASS_SUBJECT_ID,
    makeDelivery,
    makeLibraryRow,
    makeLibrarySubject,
} from './library';

/*
 * Learner API fixtures (Phase 4, §9.1), shaped exactly as the presenters emit
 * them, so pages and components are tested against the pinned contract only.
 */

export const LEARNING_INSTITUTE_ID = '01JABCDEFGHJKMNPQRSTVWXYZ1';
export const LEARNING_CLASS_SUBJECT_ID = LIBRARY_CLASS_SUBJECT_ID;
export const LEARNING_CONTENT_ID = LESSON_CONTENT_ID;
export const RUN_ID = fixtureId('RN');
export const REMEDIATION_ID = fixtureId('RMD');
export const ENROLLMENT_ID = fixtureId('ENR');
export const FOUNDATION_CONCEPT_ID = fixtureId('CNCPT', 2);
export const LEARNING_TODAY = '2026-10-03';
export const MISCONCEPTION_ID = fixtureId('MSCN');

const classSubject = () => makeLibrarySubject().class_subject;
export const LEARNING_SUBJECT = classSubject().subject;

export function makeConceptRef(overrides: Partial<ConceptRef> = {}): ConceptRef {
    return {
        learning_concept_id: CONCEPT_ID,
        key: 'test_multiplication',
        name: 'গুণ',
        lang: 'bn',
        role: 'taught',
        level_number: null,
        ...overrides,
    };
}

export function makeFoundationConcept(overrides: Partial<ConceptRef> = {}): ConceptRef {
    return makeConceptRef({
        learning_concept_id: FOUNDATION_CONCEPT_ID,
        key: 'test_times_tables',
        name: 'নামতা',
        role: 'foundation',
        level_number: 2,
        ...overrides,
    });
}

export function makeLearnerClass(overrides: Partial<LearnerClass> = {}): LearnerClass {
    const ref = classSubject();

    return {
        enrollment_id: ENROLLMENT_ID,
        session: { id: ref.session.id, name: ref.session.name },
        level: ref.level,
        section: { id: fixtureId('SCTN'), name: 'ক' },
        ...overrides,
    };
}

export function makeRunSummary(overrides: Partial<RunSummary> = {}): RunSummary {
    return {
        id: RUN_ID,
        kind: 'lesson',
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        content_id: LEARNING_CONTENT_ID,
        title: 'পরীক্ষামূলক গুণের পাঠ',
        lang: 'bn',
        focus_concept: null,
        focus_misconception: null,
        last_activity_at: '2026-10-03T09:00:00+06:00',
        ...overrides,
    };
}

/** The child-facing name of a mistake (Phase 5): the reviewed learner_title only, never the staff title. */
export function makeLearnerMisconception(overrides: Partial<LearnerMisconception> = {}): LearnerMisconception {
    return {
        learning_misconception_id: MISCONCEPTION_ID,
        learner_title: 'ক্ষ আর ক্ত আলাদা করে চেনা',
        lang: 'bn',
        ...overrides,
    };
}

export function makePracticeOffer(overrides: Partial<PracticeOffer> = {}): PracticeOffer {
    return {
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        misconception: makeLearnerMisconception(),
        concept: makeConceptRef(),
        estimated_minutes: 3,
        open_run_id: null,
        available: true,
        reason: null,
        ...overrides,
    };
}

export function makeMistakeProgress(overrides: Partial<MistakeProgress> = {}): MistakeProgress {
    return {
        misconception: makeLearnerMisconception(),
        state: 'recurring',
        offer: makePracticeOffer(),
        ...overrides,
    };
}

export function makeDueRefresher(overrides: Partial<DueRefresher> = {}): DueRefresher {
    return {
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        concept: makeConceptRef(),
        due_on: LEARNING_TODAY,
        estimated_minutes: 3,
        ...overrides,
    };
}

export function makeFoundationOffer(overrides: Partial<FoundationOffer> = {}): FoundationOffer {
    return {
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        concept: makeConceptRef({ role: 'taught' }),
        ...overrides,
    };
}

export function makeRemediationSummary(overrides: Partial<RemediationSummary> = {}): RemediationSummary {
    return {
        id: REMEDIATION_ID,
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        root: makeConceptRef(),
        next_concept: makeFoundationConcept(),
        started_at: '2026-10-03T09:00:00+06:00',
        ...overrides,
    };
}

export function makeLearnerSubjectRow(overrides: Partial<LearnerSubjectRow> = {}): LearnerSubjectRow {
    const row = makeLibraryRow();

    return {
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        curriculum: row.curriculum,
        lessons_placed: 2,
        lessons_finished: 1,
        concepts: { not_started: 1, learning: 1, provisional: 0, mastered: 0, struggling: 0 },
        ...overrides,
    };
}

export function makeBadgeView(overrides: Partial<BadgeView> = {}): BadgeView {
    return { key: 'first_lesson', topic: null, earned_on: LEARNING_TODAY, ...overrides };
}

/** What one answer or run earned; nothing by default. */
export function makeRewardDelta(overrides: Partial<RewardDelta> = {}): RewardDelta {
    return { stars: 0, awards: [], badges: [], ...overrides };
}

/** The seven Asia/Dhaka dates ending on LEARNING_TODAY, oldest first. */
export const LEARNING_WEEK = [
    '2026-09-27',
    '2026-09-28',
    '2026-09-29',
    '2026-09-30',
    '2026-10-01',
    '2026-10-02',
    LEARNING_TODAY,
];

/** The rewards of §8.2's example: 13 stars, a one-day streak, two badges. */
export function makeLearnerRewards(overrides: Partial<LearnerRewards> = {}): LearnerRewards {
    return {
        today: LEARNING_TODAY,
        stars: {
            total: 13,
            this_week: 13,
            recent: [
                { reason: 'foundation_fixed', amount: 3, date: LEARNING_TODAY },
                { reason: 'lesson_finished', amount: 3, date: LEARNING_TODAY },
                { reason: 'correct_answer', amount: 1, date: LEARNING_TODAY },
            ],
        },
        streak: {
            current: 1,
            best: 1,
            studied_today: true,
            days: LEARNING_WEEK.map((date) => ({ date, studied: date === LEARNING_TODAY, rest: false })),
        },
        badges: [makeBadgeView({ key: 'foundation_fixed' }), makeBadgeView({ key: 'first_lesson' })],
        next_badges: [
            'lessons_5',
            'lessons_20',
            'first_mastered',
            'mastered_10',
            'refreshers_5',
            'streak_3',
            'streak_7',
            'streak_30',
        ],
        ...overrides,
    };
}

export function makeLearningHome(overrides: Partial<LearningHome> = {}): LearningHome {
    return {
        today: LEARNING_TODAY,
        current_class: makeLearnerClass(),
        continue_run: makeRunSummary(),
        subjects: [makeLearnerSubjectRow()],
        refreshers_due: [makeDueRefresher()],
        refreshers_due_total: 1,
        remediations: [],
        foundation_offers: [],
        practice_offers: [],
        rewards: { stars_total: 13, streak: 1, studied_today: true },
        ...overrides,
    };
}

/** L1 for a student without a current enrolment here: every list empty, rewards still the child's own. */
export function makeLearningHomeWithoutClass(overrides: Partial<LearningHome> = {}): LearningHome {
    return makeLearningHome({
        current_class: null,
        continue_run: null,
        subjects: [],
        refreshers_due: [],
        refreshers_due_total: 0,
        remediations: [],
        foundation_offers: [],
        practice_offers: [],
        ...overrides,
    });
}

export function makeConceptProgress(overrides: Partial<ConceptProgress> = {}): ConceptProgress {
    return {
        concept: makeConceptRef(),
        state: 'learning',
        review_due_on: null,
        has_prerequisites: true,
        ...overrides,
    };
}

export function makeLearnerSubject(overrides: Partial<LearnerSubject> = {}): LearnerSubject {
    const subject = makeLibrarySubject();

    return {
        class_subject: subject.class_subject,
        textbook_page: null,
        curriculum: subject.curriculum,
        lesson_progress: { [LEARNING_CONTENT_ID]: 'started', [fixtureId('CNTNT', 2)]: 'new' },
        concepts: [
            makeConceptProgress(),
            makeConceptProgress({ concept: makeFoundationConcept(), state: 'mastered', has_prerequisites: false }),
        ],
        refreshers_due: [],
        remediation: null,
        foundation_offers: [],
        mistakes: [],
        ...overrides,
    };
}

export function makeLearnerProgress(overrides: Partial<LearnerProgress> = {}): LearnerProgress {
    return {
        today: LEARNING_TODAY,
        current_class: makeLearnerClass(),
        subjects: [
            {
                class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                subject: LEARNING_SUBJECT,
                lessons: { finished: 1, placed: 2 },
                concepts: [
                    makeConceptProgress(),
                    makeConceptProgress({ state: 'provisional', review_due_on: '2026-10-04' }),
                ],
            },
        ],
        ...overrides,
    };
}

/** A drawn question of the given type before it is answered (§8.2 example shapes). */
export function makeCheckQuestion(
    type: CheckQuestionType = 'choice',
    overrides: Partial<CheckQuestionView> = {},
    n = 1,
): CheckQuestionView {
    const base: CheckQuestionView = {
        id: fixtureId('QST', n),
        position: n,
        type,
        lang: 'bn',
        prompt: '৩ × ৪ = কত?',
        options: [],
        items: [],
        pairs: null,
        sentence: null,
        answer: null,
    };

    switch (type) {
        case 'choice':
            base.options = [
                { key: 1, text: '৭' },
                { key: 2, text: '১২' },
                { key: 3, text: '৩৪' },
            ];
            break;
        case 'number':
            base.prompt = '৩ × ৪ = ?';
            break;
        case 'match':
            base.prompt = 'মিল করো';
            base.pairs = {
                left: [
                    { key: 1, text: '৩ × ২' },
                    { key: 2, text: '৩ × ৩' },
                    { key: 3, text: '৩ × ৪' },
                ],
                right: [
                    { key: 1, text: '১২' },
                    { key: 2, text: '৬' },
                    { key: 3, text: '৯' },
                ],
            };
            break;
        case 'order':
            base.prompt = 'ছোট থেকে বড় সাজাও';
            base.items = [
                { key: 1, text: '১২' },
                { key: 2, text: '৩' },
                { key: 3, text: '৬' },
            ];
            break;
        case 'blank':
            base.prompt = '৩ × ৪ = ___ হয়';
            base.sentence = { before: '৩ × ৪ = ', after: ' হয়' };
            base.options = [
                { key: 1, text: '১২' },
                { key: 2, text: '১৪' },
            ];
            break;
    }

    return { ...base, ...overrides };
}

export function makeCheckRound(overrides: Partial<CheckRound> = {}): CheckRound {
    return {
        number: 1,
        status: 'open',
        questions: [
            makeCheckQuestion('choice', {}, 1),
            makeCheckQuestion('number', {}, 2),
            makeCheckQuestion('match', {}, 3),
        ],
        ...overrides,
    };
}

export function makeReviewedQuestion(overrides: Partial<ReviewedQuestion> = {}): ReviewedQuestion {
    return {
        run_question_id: fixtureId('QST', 1),
        round: 1,
        type: 'choice',
        lang: 'bn',
        prompt: '৩ × ৪ = কত?',
        options: [
            { key: 1, text: '৭', is_correct: false },
            { key: 2, text: '১২', is_correct: true },
            { key: 3, text: '৩৪', is_correct: false },
        ],
        correct_items: [],
        given: { option_key: 2, number: null, item_texts: null, correct: true },
        correct_number: null,
        explanation: 'তিনটি করে চার সারি মানে ১২।',
        ...overrides,
    };
}

export function makeRunResult(overrides: Partial<RunResult> = {}): RunResult {
    return {
        outcome: 'passed',
        concepts: [{ concept: makeConceptRef(), state_before: 'learning', state_after: 'provisional', evidence: true }],
        next: { type: 'back_to_subject', class_subject_id: LEARNING_CLASS_SUBJECT_ID },
        rewards: makeRewardDelta({
            stars: 5,
            awards: [
                { reason: 'correct_answer', amount: 1 },
                { reason: 'correct_answer', amount: 1 },
                { reason: 'lesson_finished', amount: 3 },
            ],
            badges: [makeBadgeView()],
        }),
        ...overrides,
    };
}

/** An open full lesson run explaining its primary variant (L6 without `lesson`). */
export function makeRunState(overrides: Partial<LearningRunState> = {}): LearningRunState {
    return {
        id: RUN_ID,
        kind: 'lesson',
        mode: 'full',
        status: 'explaining',
        outcome: null,
        closed_reason: null,
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        content_id: LEARNING_CONTENT_ID,
        title: 'পরীক্ষামূলক গুণের পাঠ',
        lang: 'bn',
        focus_concept: null,
        focus_misconception: null,
        remediation_id: null,
        content_withdrawn: false,
        available_variants: ['primary', 'drawing'],
        current_variant: 'primary',
        variants_seen: ['primary'],
        next_variant: 'drawing',
        all_variants_seen: false,
        help: null,
        has_questions: true,
        read_wait_ms: null,
        rounds_used: 0,
        max_rounds: 2,
        round: null,
        result: null,
        review: [],
        review_withheld: 0,
        started_at: '2026-10-03T09:00:00+06:00',
        last_activity_at: '2026-10-03T09:00:00+06:00',
        ended_at: null,
        ...overrides,
    };
}

/** The learner delivery of a run: only the variants seen, every media URL an L10 URL, no document hash (D-171). */
export function makeRunDelivery(seen: string[] = ['primary']) {
    const delivery = makeDelivery();
    const media = (id: string) => `/api/v1/institutes/${LEARNING_INSTITUTE_ID}/learning/runs/${RUN_ID}/media/${id}`;

    return {
        ...delivery,
        document_sha256: null,
        variants: delivery.variants
            .filter((entry) => seen.includes(entry.variant))
            .map((entry) => ({
                ...entry,
                blocks: entry.blocks.map((block) =>
                    block.type === 'image' || block.type === 'audio'
                        ? { ...block, media: { ...block.media, url: media(block.media.id) } }
                        : block,
                ),
            })),
    };
}

export function makeLearningRun(overrides: Partial<LearningRun> = {}): LearningRun {
    return { ...makeRunState(), lesson: makeRunDelivery(), ...overrides };
}

/** The next explanation, as L7 or an answer while explaining returns it. */
export function makeDeliveredVariant(variant: DeliveredVariant['variant'] = 'drawing'): DeliveredVariant {
    const entry = makeDelivery().variants.find((candidate) => candidate.variant === variant);

    return entry ?? { ...makeDelivery().variants[0]!, variant };
}

export function makeConfusionResult(overrides: Partial<ConfusionResult> = {}): ConfusionResult {
    return {
        run: makeRunState({
            current_variant: 'drawing',
            variants_seen: ['primary', 'drawing'],
            next_variant: 'drawing',
        }),
        variant: makeDeliveredVariant('drawing'),
        ...overrides,
    };
}

export function makeAnswerResult(overrides: Partial<AnswerResult> = {}): AnswerResult {
    const question = makeCheckQuestion('choice', {
        answer: { option_key: 2, number: null, arrangement: null, correct: true, feedback: null },
    });

    return {
        question,
        run: makeRunState({ status: 'checking', rounds_used: 1, round: makeCheckRound() }),
        variant: null,
        rewards: makeRewardDelta({ stars: 1, awards: [{ reason: 'correct_answer', amount: 1 }] }),
        ...overrides,
    };
}

export function makeRemediation(overrides: Partial<Remediation> = {}): Remediation {
    return {
        id: REMEDIATION_ID,
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        subject: LEARNING_SUBJECT,
        status: 'active',
        resolution: null,
        root: makeConceptRef(),
        stale: false,
        path: [makeConceptRef(), makeFoundationConcept()],
        steps: [],
        next: { action: 'probe', concept: makeFoundationConcept(), depth: 1, attempt: 1, open_run_id: null },
        started_at: '2026-10-03T09:00:00+06:00',
        ended_at: null,
        ...overrides,
    };
}

export function makeRemediationStepStart(overrides: Partial<RemediationStepStart> = {}): RemediationStepStart {
    return {
        run: makeLearningRun({
            kind: 'probe',
            mode: 'check_only',
            status: 'checking',
            remediation_id: REMEDIATION_ID,
            focus_concept: makeFoundationConcept(),
            available_variants: [],
            current_variant: null,
            variants_seen: [],
            next_variant: null,
            lesson: null,
            rounds_used: 1,
            max_rounds: 1,
            round: makeCheckRound({ questions: [makeCheckQuestion('choice')] }),
        }),
        remediation: makeRemediation(),
        ...overrides,
    };
}

export function makeGuardianChildLearning(overrides: Partial<GuardianChildLearning> = {}): GuardianChildLearning {
    const days = LEARNING_WEEK;

    return {
        available: true,
        paused: false,
        week: {
            from: days[0]!,
            to: LEARNING_TODAY,
            days: days.map((date, index) => ({ date, active: index === 3 || index === 6 })),
            active_days: 2,
            lessons_finished: 1,
        },
        subjects: [
            {
                subject: LEARNING_SUBJECT,
                doing_well: [{ name: 'গুণ', lang: 'bn' }],
                needs_help: [],
                refreshers_waiting: 1,
            },
        ],
        rewards: { stars_week: 5, badges_week: [makeBadgeView()] },
        ...overrides,
    };
}

export type FakeLearningApi = { [Method in keyof LearningApi]: Mock };

/** A learner API whose calls are spies; unmocked calls reject. */
export function fakeLearningApi(
    overrides: Partial<Record<keyof LearningApi, Mock>> = {},
): FakeLearningApi & LearningApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        home: reject(),
        subject: reject(),
        progress: reject(),
        startLesson: reject(),
        startReview: reject(),
        run: reject(),
        explainAgain: reject(),
        check: reject(),
        answer: reject(),
        startRemediation: reject(),
        remediation: reject(),
        startRemediationStep: reject(),
        leaveRemediation: reject(),
        childLearning: reject(),
        rewards: reject(),
        startPractice: reject(),
        ...overrides,
    } as unknown as FakeLearningApi & LearningApi;
}
