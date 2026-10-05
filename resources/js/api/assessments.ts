/**
 * Class checks (Phase 5, spec §8.1): the teacher's question bank, check builder,
 * results, paper marks and prints, and the student's own checks. Every response
 * comes from server-side authorisation and scoping; staff name a child only by
 * the current enrolment id (D-213). Student responses never carry correctness
 * before the end, and a result only as a count. Nothing here is kept outside
 * the mounted page (§9.7).
 */
import type { AcademicLevel, Subject } from './academics';
import type { ApiClient, DataResponse } from './client';
import type { Locale } from './contentTypes';
import { withCsrfRetry } from './csrf';
import type { Paginated } from './institutes';
import type {
    CheckItemView,
    CheckOptionView,
    CheckQuestionType,
    ConceptName,
    ConceptRef,
    LearnerClass,
    PracticeOffer,
    RequestKeyInput,
} from './learning';

export type AssessmentDelivery = 'in_app' | 'paper';
export type AssessmentStatus = 'draft' | 'published' | 'closed' | 'cancelled';
export type AssessmentPhase = 'draft' | 'upcoming' | 'open' | 'ended' | 'closed' | 'cancelled';
export type StudentAssessmentPhase = 'upcoming' | 'open' | 'ended';
export type OptionLetter = 'A' | 'B' | 'C' | 'D';
export type ChildResultStatus =
    | 'not_started'
    | 'in_progress'
    | 'submitted'
    | 'ended_unsubmitted' // in-app
    | 'not_entered'
    | 'entered'
    | 'absent'; // paper
export type PaperSheetStatus = 'not_entered' | 'entered' | 'absent';
export type AssessmentProblemCode =
    | 'items_too_few'
    | 'question_outdated'
    | 'question_unavailable'
    | 'window_missing'
    | 'opens_in_past'
    | 'curriculum_changed';

/** A child of the teacher's own section, as on the Phase 2 roster: named by the current enrolment id, never a user id (D-213). */
export interface StudentRef {
    enrollment_id: string;
    display_name: string;
    roll_number: string | null;
}
/**
 * total = non-voided items; answered and correct count non-voided items only. answered = items with a stored
 * answer (in-app) or with a letter or number mark (paper; never a no_answer mark).
 */
export interface ResultCount {
    correct: number;
    answered: number;
    total: number;
}
/** Staff-facing catalogue entry (reviewed curriculum text in `lang`). Never sent to a child or a guardian (D-228). */
export interface StaffMisconceptionRef {
    learning_misconception_id: string;
    key: string;
    title: string;
    teacher_tip: string | null;
    learner_title: string;
    lang: Locale;
    learning_concept_id: string;
}
export interface AssignmentRef {
    id: string;
    class_subject_id: string;
    section: { id: string; name: string };
    level: AcademicLevel;
    subject: Subject;
}
export interface TopicRef {
    lineage_id: string;
    title: string;
    lang: Locale;
}

/* ——— Teacher: bank and assessments (answer keys are staff data) ——— */
export interface BankQuestion {
    question_id: string; // content_check_questions.id — the row an item pins
    lineage_id: string;
    content_id: string;
    content_version_id: string;
    content_title: string;
    lang: Locale;
    type: CheckQuestionType;
    prompt: string;
    explanation: string;
    hint: string | null;
    sentence: { before: string; after: string } | null; // blank: the prompt split at "___"
    concept: ConceptRef;
    topic: TopicRef | null; // the question set's placed topic
    options: { letter: OptionLetter; text: string; is_correct: boolean; misconception: StaffMisconceptionRef | null }[]; // choice, blank: authored order
    items: { position: number; text: string; match_text: string | null }[]; // order: the correct order; match: pairs by left position
    number_answer: number | null;
    wrong_numbers: { value: number; misconception: StaffMisconceptionRef }[]; // only links named in the current catalogue
    markable_on_paper: boolean; // choice, blank, number
    used_in_ended_checks: number; // this institute's ended or closed in-app checks with this lineage; > 0 → the builder warns
}
export interface BankQuery {
    topic_lineage_id?: string;
    learning_concept_id?: string;
    learning_misconception_id?: string;
    type?: CheckQuestionType;
    paper_only?: boolean; // wire: bank() sends paper_only=1 when true and omits it otherwise (the server takes in:0,1)
    page?: number;
    per_page?: number;
}
export interface BankPage extends Paginated<BankQuestion> {
    curriculum_available: boolean; // false → data: []
    filters: { topics: TopicRef[]; concepts: ConceptRef[]; misconceptions: StaffMisconceptionRef[] };
}
export interface TeacherAssessmentRow {
    id: string;
    title: string;
    delivery: AssessmentDelivery;
    status: AssessmentStatus;
    phase: AssessmentPhase;
    opens_on: string | null;
    closes_on: string | null;
    item_count: number;
    /**
     * Roster children now, per ChildResultStatus (as AssessmentResults): in-app checks fill not_started, in_progress
     * (an open attempt while the phase is open), submitted, ended_unsubmitted (an open attempt once ended or closed); paper checks fill
     * not_entered, entered, absent; every status of the other delivery is 0. Drafts: every child not_started / not_entered.
     */
    participation: Record<ChildResultStatus, number>;
    created_by: { display_name: string | null };
    updated_at: string;
}
export interface AssessmentProblem {
    code: AssessmentProblemCode;
    position: number | null; // the item, for question_outdated and question_unavailable
    current_question_id: string | null; // question_outdated: the same lineage in the placed version
}
export interface TeacherAssessmentItem {
    id: string;
    position: number;
    voided: boolean;
    outdated: boolean;
    current_question_id: string | null;
    question: BankQuestion;
}
export interface TeacherAssessment extends TeacherAssessmentRow {
    assignment: AssignmentRef;
    version: number;
    curriculum_version_id: string;
    published_at: string | null;
    closed_at: string | null;
    cancelled_at: string | null;
    items: TeacherAssessmentItem[];
    problems: AssessmentProblem[]; // drafts only; [] otherwise
    allowed_actions: {
        save: boolean;
        publish: boolean;
        close: boolean;
        cancel: boolean;
        enter_marks: boolean;
        results: boolean;
        print: boolean;
    };
}
export interface AssessmentCreateInput {
    create_key: string;
    title: string;
    delivery: AssessmentDelivery;
}
export interface AssessmentSaveInput {
    version: number;
    title: string;
    delivery: AssessmentDelivery;
    opens_on: string | null;
    closes_on: string | null;
    question_ids: string[]; // in item order, ≤ 20
}
export interface VersionInput {
    version: number;
}
export interface AssessmentResults {
    assessment: TeacherAssessmentRow;
    roster_count: number;
    participation: Record<ChildResultStatus, number>;
    items: {
        item_id: string;
        position: number;
        voided: boolean; // true → every count is 0
        type: CheckQuestionType;
        prompt: string;
        lang: Locale;
        concept: ConceptName;
        answered: number;
        correct: number;
        no_answer: number; // paper items left empty; 0 in-app
        letters: {
            letter: OptionLetter;
            is_correct: boolean;
            chosen: number;
            misconception: StaffMisconceptionRef | null;
        }[]; // choice, blank
        wrong_numbers: { value: number; count: number; misconception: StaffMisconceptionRef | null }[]; // number, ≤ 5
    }[];
    misconceptions: { misconception: StaffMisconceptionRef; enrollment_ids: string[] }[]; // most children first; ids in roll order
    children: { student: StudentRef; status: ChildResultStatus; result: ResultCount | null }[]; // roll order, never sortable
}
export interface PaperSheetRoster {
    assessment: TeacherAssessmentRow;
    children: { student: StudentRef; status: PaperSheetStatus; version: number | null }[]; // roll order
}
export interface PaperSheetItem {
    item_id: string;
    position: number;
    type: 'choice' | 'blank' | 'number';
    prompt: string;
    lang: Locale;
    options: { letter: OptionLetter; text: string }[]; // authored order; no correctness
}
export interface PaperSheet {
    assessment: TeacherAssessmentRow;
    student: StudentRef;
    status: PaperSheetStatus;
    version: number | null; // null → send version: null to create
    items: PaperSheetItem[]; // non-voided, position order
    marks: {
        item_id: string;
        option_letter: OptionLetter | null;
        number: number | null;
        no_answer: boolean;
        correct: boolean;
    }[]; // [] unless entered
    result: ResultCount | null;
    entered_by: { display_name: string | null } | null;
    updated_at: string | null;
    next_enrollment_id: string | null; // the next roster child after this one (roll order, wrapping) without a sheet; null when all have one
}
export interface PaperMarkInput {
    item_id: string;
    option_letter?: OptionLetter;
    number?: number | string; // Bengali digits accepted
    no_answer?: true; // "উত্তর নেই"
}
export interface PaperSheetInput {
    version: number | null;
    absent: boolean;
    marks?: PaperMarkInput[]; // required unless absent; every non-voided item once
}
export interface PrintItem {
    position: number;
    type: CheckQuestionType;
    prompt: string;
    lang: Locale;
    sentence: { before: string; after: string } | null;
    options: { letter: OptionLetter; text: string }[];
    order_items: string[]; // order: shuffled, never already solved
    pairs: { left: string[]; right: string[] } | null; // match: the right column shuffled
    answer: {
        letter: OptionLetter | null;
        number: number | null;
        order: string[] | null;
        pairs: { left: string; right: string }[] | null;
    } | null; // PrintableAssessment: only on the 'key' copy; PracticeSheet: always
}
export interface PrintableAssessment {
    copy: 'questions' | 'key';
    assessment: { id: string; title: string; delivery: AssessmentDelivery; opens_on: string | null };
    class: { level: AcademicLevel; section: { name: string }; subject: Subject };
    items: PrintItem[]; // no child data; voided items omitted
}
export interface PracticeSheet {
    misconception: StaffMisconceptionRef;
    content: { content_id: string; title: string; lang: Locale };
    questions: PrintItem[];
}

/* ——— Student ——— */
export interface StudentAssessmentRow {
    id: string;
    title: string;
    subject: Subject;
    class_subject_id: string;
    phase: StudentAssessmentPhase;
    opens_on: string;
    closes_on: string;
    item_count: number;
    attempt: { status: 'open' | 'submitted'; answered: number } | null;
    result: ResultCount | null; // only when phase is 'ended', an attempt exists and result.total ≥ vth.assessment.items_min
}
/**
 * open first, then upcoming, then ended ones kept while today − coalesce(the Asia/Dhaka date of closed_at, closes_on)
 * ≤ vth.assessment.student_ended_days (a check the teacher closed early counts from its close); each by closes_on.
 */
export interface StudentAssessments {
    today: string;
    current_class: LearnerClass | null;
    assessments: StudentAssessmentRow[];
}
export interface AttemptQuestionView {
    item_id: string;
    position: number;
    type: CheckQuestionType;
    lang: Locale;
    prompt: string; // '' when unavailable
    options: CheckOptionView[]; // shuffled per attempt, keys 1..n
    items: CheckItemView[]; // order: shuffled per attempt
    pairs: { left: CheckItemView[]; right: CheckItemView[] } | null;
    sentence: { before: string; after: string } | null;
    unavailable: boolean; // a voided item: "this question was removed"
    answered: boolean;
    given: { option_key: 1 | 2 | 3 | 4 | null; number: number | null; arrangement: number[] | null } | null; // never correctness
}
export interface AttemptState {
    status: 'open' | 'submitted';
    ended: boolean;
    answered: number;
    total: number;
}
export interface StudentAssessmentView {
    assessment: StudentAssessmentRow;
    attempt: AttemptState | null;
    questions: AttemptQuestionView[]; // only while the attempt is open and the phase is 'open'; else []
    result: ResultCount | null; // only once the phase is 'ended' and total ≥ items_min; else null ("জমা হয়েছে")
    practice: PracticeOffer[]; // only once ended: ≤ 3 available offers of this class subject; [] while `learning` is paused
}
export interface AttemptAnswerInput extends RequestKeyInput {
    item_id: string;
    option_key?: 1 | 2 | 3 | 4;
    number?: string;
    arrangement?: number[];
}
export interface AttemptAnswerResult {
    question: AttemptQuestionView;
    attempt: AttemptState;
}

export interface AssessmentsApiMethods {
    practiceSheet(
        institute: string,
        assignment: string,
        misconception: string,
        signal?: AbortSignal,
    ): Promise<PracticeSheet>;
    bank(institute: string, assignment: string, query: BankQuery, signal?: AbortSignal): Promise<BankPage>;
    list(
        institute: string,
        assignment: string,
        query: { status?: AssessmentStatus; page?: number; per_page?: number },
        signal?: AbortSignal,
    ): Promise<Paginated<TeacherAssessmentRow>>;
    create(institute: string, assignment: string, input: AssessmentCreateInput): Promise<TeacherAssessment>;
    show(institute: string, assignment: string, assessment: string, signal?: AbortSignal): Promise<TeacherAssessment>;
    save(
        institute: string,
        assignment: string,
        assessment: string,
        input: AssessmentSaveInput,
    ): Promise<TeacherAssessment>;
    publish(institute: string, assignment: string, assessment: string, input: VersionInput): Promise<TeacherAssessment>;
    close(institute: string, assignment: string, assessment: string, input: VersionInput): Promise<TeacherAssessment>;
    cancel(institute: string, assignment: string, assessment: string, input: VersionInput): Promise<TeacherAssessment>;
    results(
        institute: string,
        assignment: string,
        assessment: string,
        signal?: AbortSignal,
    ): Promise<AssessmentResults>;
    paperSheets(
        institute: string,
        assignment: string,
        assessment: string,
        signal?: AbortSignal,
    ): Promise<PaperSheetRoster>;
    paperSheet(
        institute: string,
        assignment: string,
        assessment: string,
        enrollment: string,
        signal?: AbortSignal,
    ): Promise<PaperSheet>;
    savePaperSheet(
        institute: string,
        assignment: string,
        assessment: string,
        enrollment: string,
        input: PaperSheetInput,
    ): Promise<PaperSheet>;
    print(
        institute: string,
        assignment: string,
        assessment: string,
        copy: 'questions' | 'key',
        signal?: AbortSignal,
    ): Promise<PrintableAssessment>;
    myAssessments(institute: string, signal?: AbortSignal): Promise<StudentAssessments>;
    myAssessment(institute: string, assessment: string, signal?: AbortSignal): Promise<StudentAssessmentView>;
    startAttempt(institute: string, assessment: string, input: RequestKeyInput): Promise<StudentAssessmentView>;
    answer(institute: string, assessment: string, input: AttemptAnswerInput): Promise<AttemptAnswerResult>;
    submit(institute: string, assessment: string, input: RequestKeyInput): Promise<StudentAssessmentView>;
}

/** POST and PUT go through withCsrfRetry, which repeats the same body, so a retried write keeps its key. */
export function createAssessmentsApi(client: ApiClient): AssessmentsApiMethods {
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const get = <T>(path: string, signal?: AbortSignal) => data(client.get<DataResponse<T>>(path, { signal }));
    const post = <T>(path: string, body: object) =>
        data(withCsrfRetry(client, () => client.post<DataResponse<T>>(path, { body })));
    const put = <T>(path: string, body: object) =>
        data(withCsrfRetry(client, () => client.put<DataResponse<T>>(path, { body })));
    const teaching = (institute: string, assignment: string) => `institutes/${institute}/my-classes/${assignment}`;
    const checks = (institute: string, assignment: string) => `${teaching(institute, assignment)}/assessments`;
    const check = (institute: string, assignment: string, assessment: string) =>
        `${checks(institute, assignment)}/${assessment}`;
    const mine = (institute: string) => `institutes/${institute}/my-assessments`;

    return {
        practiceSheet: (institute, assignment, misconception, signal) =>
            get<PracticeSheet>(
                `${teaching(institute, assignment)}/misconceptions/${misconception}/practice-sheet`,
                signal,
            ),
        // T4 answers a page with `curriculum_available` and `filters` beside data and meta: returned whole.
        bank: (institute, assignment, query, signal) =>
            client.get<BankPage>(`${teaching(institute, assignment)}/question-bank`, {
                query: { ...query, paper_only: query.paper_only ? 1 : undefined },
                signal,
            }),
        list: (institute, assignment, query, signal) =>
            client.get<Paginated<TeacherAssessmentRow>>(checks(institute, assignment), { query, signal }),
        create: (institute, assignment, input) => post<TeacherAssessment>(checks(institute, assignment), input),
        show: (institute, assignment, assessment, signal) =>
            get<TeacherAssessment>(check(institute, assignment, assessment), signal),
        save: (institute, assignment, assessment, input) =>
            put<TeacherAssessment>(check(institute, assignment, assessment), input),
        publish: (institute, assignment, assessment, input) =>
            post<TeacherAssessment>(`${check(institute, assignment, assessment)}/publish`, input),
        close: (institute, assignment, assessment, input) =>
            post<TeacherAssessment>(`${check(institute, assignment, assessment)}/close`, input),
        cancel: (institute, assignment, assessment, input) =>
            post<TeacherAssessment>(`${check(institute, assignment, assessment)}/cancel`, input),
        results: (institute, assignment, assessment, signal) =>
            get<AssessmentResults>(`${check(institute, assignment, assessment)}/results`, signal),
        paperSheets: (institute, assignment, assessment, signal) =>
            get<PaperSheetRoster>(`${check(institute, assignment, assessment)}/paper-sheets`, signal),
        paperSheet: (institute, assignment, assessment, enrollment, signal) =>
            get<PaperSheet>(`${check(institute, assignment, assessment)}/paper-sheets/${enrollment}`, signal),
        savePaperSheet: (institute, assignment, assessment, enrollment, input) =>
            put<PaperSheet>(`${check(institute, assignment, assessment)}/paper-sheets/${enrollment}`, input),
        print: (institute, assignment, assessment, copy, signal) =>
            data(
                client.get<DataResponse<PrintableAssessment>>(`${check(institute, assignment, assessment)}/print`, {
                    query: { copy },
                    signal,
                }),
            ),
        myAssessments: (institute, signal) => get<StudentAssessments>(mine(institute), signal),
        myAssessment: (institute, assessment, signal) =>
            get<StudentAssessmentView>(`${mine(institute)}/${assessment}`, signal),
        startAttempt: (institute, assessment, input) =>
            post<StudentAssessmentView>(`${mine(institute)}/${assessment}/attempt`, input),
        answer: (institute, assessment, input) =>
            post<AttemptAnswerResult>(`${mine(institute)}/${assessment}/attempt/answers`, input),
        submit: (institute, assessment, input) =>
            post<StudentAssessmentView>(`${mine(institute)}/${assessment}/attempt/submit`, input),
    };
}
export type AssessmentsApi = ReturnType<typeof createAssessmentsApi>;
