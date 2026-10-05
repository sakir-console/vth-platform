/**
 * The learner API (Phase 4, spec §8.2 and §9.1): lessons, check rounds, the
 * foundation walk, progress and rewards of the signed-in student, and the
 * guardian's learning card. Every response comes from server-side
 * authorisation and scoping; the client never names another student. Every
 * write carries a `request_key` (one per user action, reused on a retry of the
 * same action), and learner data never goes into Pinia or browser storage.
 */
import type { AcademicLevel, Subject } from './academics';
import type { ApiClient, DataResponse } from './client';
import { withCsrfRetry } from './csrf';
import type { ConceptRole, Locale, Variant } from './contentTypes';
import type { LessonDelivery, LibraryClassSubjectRef, LibraryClassSubjectRow, LibrarySubject } from './library';

export type LearningRunKind = 'lesson' | 'review' | 'probe' | 'practice';
export type LearningRunMode = 'full' | 'check_only';
export type LearningRunStatus = 'explaining' | 'checking' | 'completed' | 'expired';
export type LearningRunOutcome = 'passed' | 'not_yet' | 'read';
export type LearningRunClosedReason =
    | 'idle'
    | 'content_withdrawn'
    | 'content_unplaced'
    | 'enrollment_changed'
    | 'class_subject_unavailable'
    | 'remediation_ended';
export type MasteryState = 'not_started' | 'learning' | 'provisional' | 'mastered' | 'struggling';
export type LessonProgressStatus = 'new' | 'started' | 'read' | 'not_yet' | 'passed';
export type CheckQuestionType = 'choice' | 'number' | 'match' | 'order' | 'blank';
export type StarReason =
    'correct_answer' | 'lesson_finished' | 'review_passed' | 'concept_mastered' | 'foundation_fixed';
export type BadgeKey =
    | 'first_lesson'
    | 'lessons_5'
    | 'lessons_20'
    | 'first_mastered'
    | 'mastered_10'
    | 'topic_mastered'
    | 'foundation_fixed'
    | 'refreshers_5'
    | 'streak_3'
    | 'streak_7'
    | 'streak_30';
export const BADGE_KEYS: readonly BadgeKey[] = [
    // catalogue order (D-194)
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
];
export type RemediationStatus = 'active' | 'resolved' | 'abandoned' | 'superseded';
export type RemediationResolution =
    'foundation_fixed' | 'no_gap_found' | 'root_still_hard' | 'left' | 'curriculum_changed' | 'enrollment_changed';
export type RemediationAction = 'probe' | 'learn' | 'relearn_root';
export type RemediationStepOutcome =
    | 'skipped_mastered'
    | 'skipped_no_material'
    | 'skipped_depth'
    | 'skipped_limit'
    | 'probe_passed'
    | 'probe_failed'
    | 'learn_passed'
    | 'learn_failed'
    | 'moved_on'
    | 'root_passed'
    | 'root_failed'
    | 'root_skipped';

/** Concept names are curriculum text in `lang` (the curriculum's resolved language). */
export interface ConceptRef {
    learning_concept_id: string;
    key: string;
    name: string;
    lang: Locale;
    role: ConceptRole;
    level_number: number | null;
}
export interface ConceptName {
    name: string;
    lang: Locale;
}
/** Child-facing name of a mistake: the reviewed learner_title, worded as a skill to practise. Never the staff title. */
export interface LearnerMisconception {
    learning_misconception_id: string;
    learner_title: string;
    lang: Locale;
}
export interface PracticeOffer {
    class_subject_id: string;
    subject: Subject;
    misconception: LearnerMisconception;
    concept: ConceptRef;
    estimated_minutes: number;
    open_run_id: string | null; // an open practice run to continue
    available: boolean;
    reason: 'practised_today' | 'daily_limit' | null;
}
export interface MistakeProgress {
    misconception: LearnerMisconception;
    state: 'recurring' | 'fading'; // 'seen' is never shown to the child
    offer: PracticeOffer | null;
}
export interface LearnerClass {
    enrollment_id: string;
    session: { id: string; name: string };
    level: AcademicLevel;
    section: { id: string; name: string };
}
export interface RunSummary {
    id: string;
    kind: LearningRunKind;
    class_subject_id: string;
    subject: Subject;
    content_id: string;
    title: string; // lesson title in `lang`
    lang: Locale;
    focus_concept: ConceptRef | null;
    focus_misconception: LearnerMisconception | null;
    last_activity_at: string;
}
export interface DueRefresher {
    class_subject_id: string;
    subject: Subject;
    concept: ConceptRef;
    due_on: string; // YYYY-MM-DD, Asia/Dhaka
    estimated_minutes: number;
}
export interface FoundationOffer {
    class_subject_id: string;
    subject: Subject;
    concept: ConceptRef;
}
export interface RemediationSummary {
    id: string;
    class_subject_id: string;
    subject: Subject;
    root: ConceptRef;
    next_concept: ConceptRef | null;
    started_at: string;
}
export interface MasteryCounts {
    not_started: number;
    learning: number;
    provisional: number;
    mastered: number;
    struggling: number;
}
export interface LearnerSubjectRow {
    class_subject_id: string;
    subject: Subject;
    curriculum: LibraryClassSubjectRow['curriculum']; // LibraryPresenter::rowCurriculum, unchanged
    lessons_placed: number; // placed contents of kind `lesson` (never a refresher), as LearnerProgress `lessons.placed`
    lessons_finished: number;
    concepts: MasteryCounts; // over the current version's concepts
}
/** A badge the child has earned. `topic` names a topic_mastered badge (reviewed curriculum text in `lang`). */
export interface BadgeView {
    key: BadgeKey;
    topic: { title: string; lang: Locale } | null;
    earned_on: string; // YYYY-MM-DD, Asia/Dhaka
}
/** What one run, or one answer transaction, earned (D-193, D-194). `awards`: its star rows in the §6.14 star order
 *  in which they were written; `stars` = the sum of their amounts. */
export interface RewardDelta {
    stars: number;
    awards: { reason: StarReason; amount: number }[];
    badges: BadgeView[];
}
export interface StreakDay {
    date: string;
    studied: boolean;
    rest: boolean;
}
export interface LearnerRewards {
    today: string;
    stars: {
        total: number; // the child's own, across institutes
        this_week: number; // the 7 Asia/Dhaka dates ending today
        recent: { reason: StarReason; amount: number; date: string }[]; // ≤ 20, newest first
    };
    streak: { current: number; best: number; studied_today: boolean; days: StreakDay[] }; // days: 7, oldest first
    badges: BadgeView[]; // earned, newest first
    next_badges: BadgeKey[]; // not yet earned, in catalogue order, without topic_mastered
}
export interface LearningHome {
    today: string;
    current_class: LearnerClass | null; // null → no current enrolment here; every list is empty
    continue_run: RunSummary | null; // the most recent open usable run
    subjects: LearnerSubjectRow[]; // subject sort order
    refreshers_due: DueRefresher[]; // ≤ 3
    refreshers_due_total: number;
    remediations: RemediationSummary[]; // active walks of the current class that are not stale
    foundation_offers: FoundationOffer[]; // ≤ 3
    practice_offers: PracticeOffer[]; // ≤ 3, available first
    rewards: { stars_total: number; streak: number; studied_today: boolean }; // the child's own, also without a class
}
export interface ConceptProgress {
    concept: ConceptRef;
    state: MasteryState;
    review_due_on: string | null;
    has_prerequisites: boolean;
}
export interface LearnerSubject {
    class_subject: LibraryClassSubjectRef;
    textbook_page: number | null;
    curriculum: LibrarySubject['curriculum']; // LibraryPresenter::subject()['curriculum'], unchanged
    lesson_progress: Record<string, LessonProgressStatus>; // by content_id; every placed content (unfiltered)
    concepts: ConceptProgress[]; // current version order
    refreshers_due: DueRefresher[];
    remediation: RemediationSummary | null; // the subject's active walk in this class, when not stale
    foundation_offers: FoundationOffer[];
    mistakes: MistakeProgress[]; // catalogue order of the current version
}
export interface LearnerProgress {
    today: string;
    current_class: LearnerClass | null;
    subjects: {
        class_subject_id: string;
        subject: Subject;
        lessons: { finished: number; placed: number };
        concepts: ConceptProgress[];
    }[];
}
/** An option or item is identified only by its shown position; row ids and stored positions never reach a learner (D-154). */
export interface CheckOptionView {
    key: 1 | 2 | 3 | 4;
    text: string;
}
export interface CheckItemView {
    key: 1 | 2 | 3 | 4 | 5;
    text: string;
}
export interface GivenAnswer {
    option_key: 1 | 2 | 3 | 4 | null; // choice, blank
    number: number | null; // number
    arrangement: number[] | null; // match (right keys for left 1..n), order (keys in the child's order), as the child gave them
    correct: boolean;
    /** Wrong: the chosen option's feedback (choice, blank) or the question's hint (number, match, order).
     *  Right: the chosen option's feedback when it has one. null when the pinned version is withdrawn (§8.1). */
    feedback: string | null;
}
export interface CheckQuestionView {
    id: string; // learning_run_questions.id
    position: number;
    type: CheckQuestionType;
    lang: Locale;
    prompt: string; // '' when the content was withdrawn; for blank the raw sentence with "___"
    options: CheckOptionView[]; // choice, blank: in OptionOrder, keys 1..n; others: []
    items: CheckItemView[]; // order: in ItemOrder (never already correct), keys 1..n; others: []
    pairs: { left: CheckItemView[]; right: CheckItemView[] } | null; // match: left in authored order, right in ItemOrder
    sentence: { before: string; after: string } | null; // blank: the prompt split at "___"
    answer: GivenAnswer | null; // null until answered
}
export interface CheckRound {
    number: 1 | 2;
    status: 'open' | 'passed' | 'not_yet';
    questions: CheckQuestionView[];
}
export interface ReviewedQuestion {
    run_question_id: string;
    round: 1 | 2;
    type: CheckQuestionType;
    lang: Locale;
    prompt: string;
    options: { key: 1 | 2 | 3 | 4; text: string; is_correct: boolean }[]; // choice, blank: shown order
    /** match: left text + its right text + the pair's optional feedback, by left position; order: the correct order
     *  (match_text and feedback null); else []. */
    correct_items: { text: string; match_text: string | null; feedback: string | null }[];
    /** item_texts — order: the child's order as texts; match: the right text the child gave each left item. */
    given: { option_key: 1 | 2 | 3 | 4 | null; number: number | null; item_texts: string[] | null; correct: boolean };
    correct_number: number | null;
    explanation: string;
}
export type RunHelp = { kind: 'foundation'; concept: ConceptRef } | { kind: 'ask_adult' };
export type NextStep =
    | { type: 'next_lesson'; class_subject_id: string; content_id: string; title: string; lang: Locale }
    | { type: 'foundation_offer'; class_subject_id: string; concept: ConceptRef }
    | { type: 'continue_remediation'; remediation_id: string }
    | { type: 'refresher_tomorrow'; class_subject_id: string; due_on: string }
    | { type: 'back_to_subject'; class_subject_id: string }
    | { type: 'practice_offer'; class_subject_id: string; misconception: LearnerMisconception };
export interface RunConceptResult {
    concept: ConceptRef;
    /** With evidence: `from_state` of the run's first L7 row for the concept (null → 'not_started').
     *  Without evidence: the L8 state read when the response is presented. */
    state_before: MasteryState;
    /** With evidence: `to_state` of the run's last L7 row for the concept (a run may have two evidence rounds).
     *  Without evidence: the same L8 state as `state_before`. */
    state_after: MasteryState;
    evidence: boolean; // false when no answer of this run counted (same-day or in-run repeats)
}
export interface RunResult {
    outcome: LearningRunOutcome;
    concepts: RunConceptResult[];
    next: NextStep;
    rewards: RewardDelta; // the stars and badges of this run with occurred_at ≤ ended_at (its answers and its completion; never a later L13 `afterWalkResolved` row, §6.14)
}
/** One delivered explanation: its blocks and its deck (D-198). */
export type DeliveredVariant = LessonDelivery['variants'][number];
export interface LearningRunState {
    id: string;
    kind: LearningRunKind;
    mode: LearningRunMode;
    status: LearningRunStatus; // `expired` also for an open run that is no longer usable
    outcome: LearningRunOutcome | null;
    closed_reason: LearningRunClosedReason | null;
    class_subject_id: string;
    subject: Subject;
    content_id: string;
    title: string;
    lang: Locale;
    focus_concept: ConceptRef | null;
    focus_misconception: LearnerMisconception | null; // practice runs only
    remediation_id: string | null;
    content_withdrawn: boolean; // the pinned version was withdrawn: no texts or answers below (§8.1)
    available_variants: Variant[]; // full: non-empty variants, fixed order; check_only or withdrawn: []
    current_variant: Variant | null;
    variants_seen: Variant[];
    next_variant: Variant | null; // what "I didn't understand" shows next (cycles)
    all_variants_seen: boolean; // mask covers available AND explain_again_count ≥ max(1, alternatives) (§6.3)
    help: RunHelp | null; // explaining and all_variants_seen only
    has_questions: boolean;
    /** explaining without questions only: ms until L8 may complete the run as `read` (§6.4), counted down by the
     *  client from the response's arrival; null otherwise. */
    read_wait_ms: number | null;
    rounds_used: number;
    max_rounds: 1 | 2;
    /** The open round while checking; for completed and expired runs the last round, on the Asia/Dhaka date the run
     *  ended only; otherwise (and when withdrawn) null. */
    round: CheckRound | null;
    result: RunResult | null; // completed only
    /** Completed lesson and review runs, on the Asia/Dhaka date they ended only; [] otherwise (probes, open runs,
     *  earlier days, withdrawn content). Omits every question whose lineage waits unanswered in another open run
     *  of the child (§6.5). */
    review: ReviewedQuestion[];
    review_withheld: number; // questions omitted from `review` for that reason; 0 whenever `review` is [] otherwise

    started_at: string;
    last_activity_at: string;
    ended_at: string | null;
}
export interface LearningRun extends LearningRunState {
    /** full mode: `variants` holds only the variants seen, each with its deck; every media URL (blocks, slide visuals,
     *  Lottie data, narration) is an L10 URL; `document_sha256` is always null (D-171); null for check_only runs and
     *  withdrawn content. */
    lesson: LessonDelivery | null;
}
/** `variant`: the confusion's stored `to_variant`, blocks and deck (also on a replay, and also while checking); null when withdrawn. */
export interface ConfusionResult {
    run: LearningRunState;
    variant: DeliveredVariant | null;
}
/** `variant` is non-null exactly when `run.status === 'explaining'`: the run's current variant.
 *  `rewards`: what this answer's transaction earned (the same on a replay). */
export interface AnswerResult {
    question: CheckQuestionView;
    run: LearningRunState;
    variant: DeliveredVariant | null;
    rewards: RewardDelta;
}
export interface RemediationStep {
    seq: number;
    concept: ConceptRef;
    depth: number;
    outcome: RemediationStepOutcome;
    occurred_at: string;
}
export interface Remediation {
    id: string;
    class_subject_id: string;
    subject: Subject;
    status: RemediationStatus;
    resolution: RemediationResolution | null;
    root: ConceptRef;
    stale: boolean;
    path: ConceptRef[]; // root first, then the open frames (deepest last)
    steps: RemediationStep[]; // ≤ 30, seq ascending
    next: {
        action: RemediationAction;
        concept: ConceptRef;
        depth: number;
        attempt: number;
        open_run_id: string | null;
    } | null; // active only
    started_at: string;
    ended_at: string | null;
}
export interface RemediationStepStart {
    run: LearningRun | null;
    remediation: Remediation;
}
/** Every figure is from data recorded at the link's institute; concept states are folded from its evidence only. */
export interface GuardianChildLearning {
    available: boolean; // the child's current enrolment is at this link's institute; false → subjects: []
    paused: boolean; // `learning` is off at that institute; the figures are still returned
    week: {
        from: string;
        to: string;
        days: { date: string; active: boolean }[]; // 7, oldest first
        active_days: number;
        lessons_finished: number;
    };
    subjects: { subject: Subject; doing_well: ConceptName[]; needs_help: ConceptName[]; refreshers_waiting: number }[];
    /** Earned at this link's institute in the `week` window only; never a total, a streak or another institute.
     *  badges_week: ≤ 3, newest first, only badges whose every qualifying fact was recorded there (§6.11). */
    rewards: { stars_week: number; badges_week: BadgeView[] };
}

export interface RequestKeyInput {
    request_key: string;
}
export interface CheckRoundInput extends RequestKeyInput {
    round_number: 1 | 2;
} // the round the client expects to open
export interface StartReviewInput extends RequestKeyInput {
    learning_concept_id: string;
}
export interface ConfusionInput extends RequestKeyInput {
    from_variant: Variant;
    block_lineage_id: string | null;
}
/** Exactly one answer field, the one the question's type needs. */
export interface AnswerInput extends RequestKeyInput {
    run_question_id: string;
    option_key?: 1 | 2 | 3 | 4; // choice, blank
    number?: string; // number
    arrangement?: number[]; // match, order: shown keys
}
export interface StartRemediationInput extends RequestKeyInput {
    learning_concept_id: string;
}
export interface StartPracticeInput extends RequestKeyInput {
    learning_misconception_id: string;
}

/** Learner endpoints L1–L16 (§8.2). POSTs go through withCsrfRetry. */
export interface LearningApiMethods {
    home(institute: string, signal?: AbortSignal): Promise<LearningHome>;
    subject(
        institute: string,
        classSubject: string,
        textbookPage?: number | null,
        signal?: AbortSignal,
    ): Promise<LearnerSubject>;
    progress(institute: string, signal?: AbortSignal): Promise<LearnerProgress>;
    startLesson(institute: string, classSubject: string, content: string, input: RequestKeyInput): Promise<LearningRun>;
    startReview(institute: string, classSubject: string, input: StartReviewInput): Promise<LearningRun>;
    run(institute: string, run: string, signal?: AbortSignal): Promise<LearningRun>;
    explainAgain(institute: string, run: string, input: ConfusionInput): Promise<ConfusionResult>;
    check(institute: string, run: string, input: CheckRoundInput): Promise<LearningRunState>;
    answer(institute: string, run: string, input: AnswerInput): Promise<AnswerResult>;
    startRemediation(institute: string, classSubject: string, input: StartRemediationInput): Promise<Remediation>;
    remediation(institute: string, remediation: string, signal?: AbortSignal): Promise<Remediation>;
    startRemediationStep(institute: string, remediation: string, input: RequestKeyInput): Promise<RemediationStepStart>;
    leaveRemediation(institute: string, remediation: string, input: RequestKeyInput): Promise<Remediation>;
    childLearning(student: string, signal?: AbortSignal): Promise<GuardianChildLearning>;
    rewards(institute: string, signal?: AbortSignal): Promise<LearnerRewards>;
    /** P1 (Phase 5): starts, replays or resumes a targeted practice run. */
    startPractice(institute: string, classSubject: string, input: StartPracticeInput): Promise<LearningRun>;
}

/**
 * Learner endpoints L1–L16 (§8.2); the L10 media URLs arrive inside the delivered lessons. POSTs go through
 * withCsrfRetry, which repeats the same body, so a retried write keeps its `request_key`.
 */
export function createLearningApi(client: ApiClient): LearningApiMethods {
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const post = <T>(path: string, body: object) =>
        data(withCsrfRetry(client, () => client.post<DataResponse<T>>(path, { body })));
    const get = <T>(path: string, signal?: AbortSignal) => data(client.get<DataResponse<T>>(path, { signal }));
    const base = (institute: string) => `institutes/${institute}/learning`;

    return {
        home: (institute, signal) => get<LearningHome>(base(institute), signal),
        subject: (institute, classSubject, textbookPage, signal) =>
            data(
                client.get<DataResponse<LearnerSubject>>(`${base(institute)}/class-subjects/${classSubject}`, {
                    query: { textbook_page: textbookPage ?? undefined },
                    signal,
                }),
            ),
        progress: (institute, signal) => get<LearnerProgress>(`${base(institute)}/progress`, signal),
        startLesson: (institute, classSubject, content, input) =>
            post<LearningRun>(`${base(institute)}/class-subjects/${classSubject}/lessons/${content}/runs`, input),
        startReview: (institute, classSubject, input) =>
            post<LearningRun>(`${base(institute)}/class-subjects/${classSubject}/reviews`, input),
        run: (institute, run, signal) => get<LearningRun>(`${base(institute)}/runs/${run}`, signal),
        explainAgain: (institute, run, input) =>
            post<ConfusionResult>(`${base(institute)}/runs/${run}/confusions`, input),
        check: (institute, run, input) => post<LearningRunState>(`${base(institute)}/runs/${run}/checks`, input),
        answer: (institute, run, input) => post<AnswerResult>(`${base(institute)}/runs/${run}/answers`, input),
        startRemediation: (institute, classSubject, input) =>
            post<Remediation>(`${base(institute)}/class-subjects/${classSubject}/remediations`, input),
        remediation: (institute, remediation, signal) =>
            get<Remediation>(`${base(institute)}/remediations/${remediation}`, signal),
        startRemediationStep: (institute, remediation, input) =>
            post<RemediationStepStart>(`${base(institute)}/remediations/${remediation}/runs`, input),
        leaveRemediation: (institute, remediation, input) =>
            post<Remediation>(`${base(institute)}/remediations/${remediation}/leave`, input),
        childLearning: (student, signal) => get<GuardianChildLearning>(`guardian/children/${student}/learning`, signal),
        rewards: (institute, signal) => get<LearnerRewards>(`${base(institute)}/rewards`, signal),
        startPractice: (institute, classSubject, input) =>
            post<LearningRun>(`${base(institute)}/class-subjects/${classSubject}/practice-runs`, input),
    };
}
export type LearningApi = ReturnType<typeof createLearningApi>;
