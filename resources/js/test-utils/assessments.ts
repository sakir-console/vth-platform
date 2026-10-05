import { type Mock, vi } from 'vitest';

import type {
    AssessmentCreateInput,
    AssessmentProblem,
    AssessmentResults,
    AssessmentSaveInput,
    AssessmentsApi,
    AssignmentRef,
    AttemptAnswerInput,
    AttemptAnswerResult,
    AttemptQuestionView,
    AttemptState,
    BankPage,
    BankQuery,
    BankQuestion,
    ChildResultStatus,
    PaperMarkInput,
    PaperSheet,
    PaperSheetInput,
    PaperSheetItem,
    PaperSheetRoster,
    PracticeSheet,
    PrintableAssessment,
    PrintItem,
    ResultCount,
    StaffMisconceptionRef,
    StudentAssessmentRow,
    StudentAssessments,
    StudentAssessmentView,
    StudentRef,
    TeacherAssessment,
    TeacherAssessmentItem,
    TeacherAssessmentRow,
    TopicRef,
    VersionInput,
} from '@/api/assessments';
import type { CheckQuestionType } from '@/api/learning';

import {
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_SUBJECT,
    LEARNING_TODAY,
    makeConceptRef,
    makeLearnerClass,
    makePracticeOffer,
    MISCONCEPTION_ID,
} from './learning';
import { fixtureId, LIBRARY_ASSIGNMENT_ID, makeLibrarySubject, TOPIC_ID } from './library';

/*
 * Class-check API fixtures (Phase 5, §8.1), one factory per interface, shaped
 * exactly as the presenters emit them. Student shapes never carry correctness
 * before the end; staff shapes name children by enrolment id only.
 */

export const ASSESSMENT_INSTITUTE_ID = '01JABCDEFGHJKMNPQRSTVWXYZ1';
export const ASSESSMENT_ASSIGNMENT_ID = LIBRARY_ASSIGNMENT_ID;
export const ASSESSMENT_ID = fixtureId('ASMT');
export const ASSESSMENT_SECTION_ID = fixtureId('SCTN');
export const BANK_CONTENT_ID = fixtureId('QSET');
export const BANK_VERSION_ID = fixtureId('QSETV');
export const TOPIC_LINEAGE_ID = TOPIC_ID;
export const CREATE_KEY = '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d';

/** The n-th bank question row (content_check_questions.id) and its lineage. */
export const bankQuestionId = (n = 1) => fixtureId('BQST', n);
export const bankLineageId = (n = 1) => fixtureId('BQGN', n);
/** The n-th item of the fixture assessment (assessment_items.id). */
export const assessmentItemId = (n = 1) => fixtureId('ASMTTM', n);
/** The n-th roster child's current enrolment id (roll n). */
export const rosterEnrollmentId = (n = 1) => fixtureId('RSTR', n);

const classSubject = () => makeLibrarySubject().class_subject;

export function makeStudentRef(n = 1, overrides: Partial<StudentRef> = {}): StudentRef {
    const names = ['রিয়া', 'সামি', 'তানিয়া', 'রাফি', 'নুসরাত', 'আরিফ'];

    return {
        enrollment_id: rosterEnrollmentId(n),
        display_name: names[(n - 1) % names.length]!,
        roll_number: String(n),
        ...overrides,
    };
}

export function makeResultCount(overrides: Partial<ResultCount> = {}): ResultCount {
    return { correct: 3, answered: 4, total: 4, ...overrides };
}

export function makeStaffMisconceptionRef(overrides: Partial<StaffMisconceptionRef> = {}): StaffMisconceptionRef {
    return {
        learning_misconception_id: MISCONCEPTION_ID,
        key: 'test_ksha_kta',
        title: 'ক্ষ আর ক্ত গুলিয়ে ফেলা',
        teacher_tip: 'দুটি বর্ণ পাশাপাশি লিখে পার্থক্য দেখান।',
        learner_title: 'ক্ষ আর ক্ত আলাদা করে চেনা',
        lang: 'bn',
        learning_concept_id: makeConceptRef().learning_concept_id,
        ...overrides,
    };
}

export function makeAssignmentRef(overrides: Partial<AssignmentRef> = {}): AssignmentRef {
    const ref = classSubject();

    return {
        id: ASSESSMENT_ASSIGNMENT_ID,
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        section: { id: ASSESSMENT_SECTION_ID, name: 'ক' },
        level: ref.level,
        subject: ref.subject,
        ...overrides,
    };
}

export function makeTopicRef(overrides: Partial<TopicRef> = {}): TopicRef {
    return { lineage_id: TOPIC_LINEAGE_ID, title: 'যুক্তবর্ণ', lang: 'bn', ...overrides };
}

/** A bank question of the given type with its staff answer key (choice: B wrong and linked, A correct). */
export function makeBankQuestion(
    type: CheckQuestionType = 'choice',
    overrides: Partial<BankQuestion> = {},
    n = 1,
): BankQuestion {
    const base: BankQuestion = {
        question_id: bankQuestionId(n),
        lineage_id: bankLineageId(n),
        content_id: BANK_CONTENT_ID,
        content_version_id: BANK_VERSION_ID,
        content_title: 'যুক্তবর্ণের প্রশ্ন',
        lang: 'bn',
        type,
        prompt: 'কোন শব্দে ‘ক্ষ’ আছে?',
        explanation: '‘পক্ষী’ শব্দে ‘ক্ষ’ আছে।',
        hint: null,
        sentence: null,
        concept: makeConceptRef(),
        topic: makeTopicRef(),
        options: [],
        items: [],
        number_answer: null,
        wrong_numbers: [],
        markable_on_paper: type === 'choice' || type === 'blank' || type === 'number',
        used_in_ended_checks: 0,
    };

    switch (type) {
        case 'choice':
            base.options = [
                { letter: 'A', text: 'পক্ষী', is_correct: true, misconception: null },
                { letter: 'B', text: 'রক্ত', is_correct: false, misconception: makeStaffMisconceptionRef() },
                { letter: 'C', text: 'ভক্ত', is_correct: false, misconception: null },
            ];
            break;
        case 'blank':
            base.prompt = 'প___ী';
            base.sentence = { before: 'প', after: 'ী' };
            base.options = [
                { letter: 'A', text: 'ক্ষ', is_correct: true, misconception: null },
                { letter: 'B', text: 'ক্ত', is_correct: false, misconception: makeStaffMisconceptionRef() },
            ];
            break;
        case 'number':
            base.prompt = '‘রক্ত’, ‘পক্ষী’, ‘ভক্ত’, ‘শিক্ষা’ — কয়টি শব্দে ‘ক্ষ’ আছে?';
            base.number_answer = 2;
            base.wrong_numbers = [{ value: 4, misconception: makeStaffMisconceptionRef() }];
            break;
        case 'order':
            base.prompt = 'ছোট থেকে বড় সাজাও';
            base.items = [
                { position: 1, text: '৩', match_text: null },
                { position: 2, text: '৬', match_text: null },
                { position: 3, text: '১২', match_text: null },
            ];
            break;
        case 'match':
            base.prompt = 'মিল করো';
            base.items = [
                { position: 1, text: 'ক্ষ', match_text: 'পক্ষী' },
                { position: 2, text: 'ক্ত', match_text: 'রক্ত' },
                { position: 3, text: 'ঞ্জ', match_text: 'গঞ্জ' },
            ];
            break;
    }

    return { ...base, ...overrides };
}

export function makeBankPage(overrides: Partial<BankPage> = {}): BankPage {
    return {
        data: [makeBankQuestion('choice', {}, 1), makeBankQuestion('number', {}, 2)],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 2, from: 1, to: 2 },
        curriculum_available: true,
        filters: {
            topics: [makeTopicRef()],
            concepts: [makeConceptRef()],
            misconceptions: [makeStaffMisconceptionRef()],
        },
        ...overrides,
    };
}

/** Bank filters: only the keys given are sent (paper_only travels as 1 or not at all). */
export function makeBankQuery(overrides: Partial<BankQuery> = {}): BankQuery {
    return { page: 1, per_page: 20, ...overrides };
}

/** Participation counts, every status 0 unless given. */
export function makeParticipation(counts: Partial<Record<ChildResultStatus, number>> = {}) {
    return {
        not_started: 0,
        in_progress: 0,
        submitted: 0,
        ended_unsubmitted: 0,
        not_entered: 0,
        entered: 0,
        absent: 0,
        ...counts,
    } satisfies Record<ChildResultStatus, number>;
}

export function makeTeacherAssessmentRow(overrides: Partial<TeacherAssessmentRow> = {}): TeacherAssessmentRow {
    return {
        id: ASSESSMENT_ID,
        title: 'যুক্তবর্ণের ছোট যাচাই',
        delivery: 'in_app',
        status: 'draft',
        phase: 'draft',
        opens_on: null,
        closes_on: null,
        item_count: 2,
        participation: makeParticipation({ not_started: 2 }),
        created_by: { display_name: 'মো. জাহাঙ্গীর আলম' },
        updated_at: '2026-10-03T09:00:00+06:00',
        ...overrides,
    };
}

export function makeAssessmentProblem(overrides: Partial<AssessmentProblem> = {}): AssessmentProblem {
    return { code: 'items_too_few', position: null, current_question_id: null, ...overrides };
}

export function makeTeacherAssessmentItem(
    n = 1,
    overrides: Partial<TeacherAssessmentItem> = {},
): TeacherAssessmentItem {
    return {
        id: assessmentItemId(n),
        position: n,
        voided: false,
        outdated: false,
        current_question_id: null,
        question: makeBankQuestion(n % 2 === 0 ? 'number' : 'choice', {}, n),
        ...overrides,
    };
}

/** A draft in-app check with two items and one problem (fewer than three items). */
export function makeTeacherAssessment(overrides: Partial<TeacherAssessment> = {}): TeacherAssessment {
    return {
        ...makeTeacherAssessmentRow(),
        assignment: makeAssignmentRef(),
        version: 1,
        curriculum_version_id: fixtureId('CVRRV'),
        published_at: null,
        closed_at: null,
        cancelled_at: null,
        items: [makeTeacherAssessmentItem(1), makeTeacherAssessmentItem(2)],
        problems: [makeAssessmentProblem()],
        allowed_actions: {
            save: true,
            publish: true,
            close: false,
            cancel: true,
            enter_marks: false,
            results: false,
            print: true,
        },
        ...overrides,
    };
}

export function makeAssessmentCreateInput(overrides: Partial<AssessmentCreateInput> = {}): AssessmentCreateInput {
    return { create_key: CREATE_KEY, title: 'যুক্তবর্ণের ছোট যাচাই', delivery: 'in_app', ...overrides };
}

export function makeAssessmentSaveInput(overrides: Partial<AssessmentSaveInput> = {}): AssessmentSaveInput {
    return {
        version: 1,
        title: 'যুক্তবর্ণের ছোট যাচাই',
        delivery: 'in_app',
        opens_on: LEARNING_TODAY,
        closes_on: '2026-10-05',
        question_ids: [bankQuestionId(1), bankQuestionId(2)],
        ...overrides,
    };
}

export function makeVersionInput(overrides: Partial<VersionInput> = {}): VersionInput {
    return { version: 1, ...overrides };
}

/** Results of a closed paper check of four children (§7.6 T12 example). */
export function makeAssessmentResults(overrides: Partial<AssessmentResults> = {}): AssessmentResults {
    return {
        assessment: makeTeacherAssessmentRow({
            delivery: 'paper',
            status: 'closed',
            phase: 'closed',
            opens_on: LEARNING_TODAY,
            closes_on: '2026-10-05',
            participation: makeParticipation({ not_entered: 1, entered: 2, absent: 1 }),
        }),
        roster_count: 4,
        participation: makeParticipation({ not_entered: 1, entered: 2, absent: 1 }),
        items: [
            {
                item_id: assessmentItemId(1),
                position: 1,
                voided: false,
                type: 'choice',
                prompt: 'কোন শব্দে ‘ক্ষ’ আছে?',
                lang: 'bn',
                concept: { name: makeConceptRef().name, lang: 'bn' },
                answered: 2,
                correct: 1,
                no_answer: 0,
                letters: [
                    { letter: 'A', is_correct: true, chosen: 1, misconception: null },
                    { letter: 'B', is_correct: false, chosen: 1, misconception: makeStaffMisconceptionRef() },
                    { letter: 'C', is_correct: false, chosen: 0, misconception: null },
                ],
                wrong_numbers: [],
            },
            {
                item_id: assessmentItemId(2),
                position: 2,
                voided: false,
                type: 'number',
                prompt: 'কয়টি শব্দে ‘ক্ষ’ আছে?',
                lang: 'bn',
                concept: { name: makeConceptRef().name, lang: 'bn' },
                answered: 2,
                correct: 1,
                no_answer: 0,
                letters: [],
                wrong_numbers: [{ value: 4, count: 1, misconception: makeStaffMisconceptionRef() }],
            },
        ],
        misconceptions: [{ misconception: makeStaffMisconceptionRef(), enrollment_ids: [rosterEnrollmentId(1)] }],
        children: [
            {
                student: makeStudentRef(1),
                status: 'entered',
                result: makeResultCount({ correct: 0, answered: 2, total: 2 }),
            },
            {
                student: makeStudentRef(2),
                status: 'entered',
                result: makeResultCount({ correct: 2, answered: 2, total: 2 }),
            },
            { student: makeStudentRef(3), status: 'absent', result: null },
            { student: makeStudentRef(4), status: 'not_entered', result: null },
        ],
        ...overrides,
    };
}

export function makePaperSheetRoster(overrides: Partial<PaperSheetRoster> = {}): PaperSheetRoster {
    return {
        assessment: makeTeacherAssessmentRow({
            delivery: 'paper',
            status: 'published',
            phase: 'open',
            opens_on: LEARNING_TODAY,
            closes_on: '2026-10-05',
            participation: makeParticipation({ not_entered: 2, entered: 1 }),
        }),
        children: [
            { student: makeStudentRef(1), status: 'entered', version: 1 },
            { student: makeStudentRef(2), status: 'not_entered', version: null },
            { student: makeStudentRef(3), status: 'not_entered', version: null },
        ],
        ...overrides,
    };
}

export function makePaperSheetItem(n = 1, overrides: Partial<PaperSheetItem> = {}): PaperSheetItem {
    const number = n % 2 === 0;

    return {
        item_id: assessmentItemId(n),
        position: n,
        type: number ? 'number' : 'choice',
        prompt: number ? 'কয়টি শব্দে ‘ক্ষ’ আছে?' : 'কোন শব্দে ‘ক্ষ’ আছে?',
        lang: 'bn',
        options: number
            ? []
            : [
                  { letter: 'A', text: 'পক্ষী' },
                  { letter: 'B', text: 'রক্ত' },
                  { letter: 'C', text: 'ভক্ত' },
              ],
        ...overrides,
    };
}

/** A child's sheet before any mark (version null: the first save creates it). */
export function makePaperSheet(overrides: Partial<PaperSheet> = {}): PaperSheet {
    return {
        assessment: makePaperSheetRoster().assessment,
        student: makeStudentRef(2),
        status: 'not_entered',
        version: null,
        items: [makePaperSheetItem(1), makePaperSheetItem(2)],
        marks: [],
        result: null,
        entered_by: null,
        updated_at: null,
        next_enrollment_id: rosterEnrollmentId(3),
        ...overrides,
    };
}

/** One mark: a letter by default; a number (Bengali digits accepted) or no_answer instead. */
export function makePaperMarkInput(overrides: Partial<PaperMarkInput> = {}): PaperMarkInput {
    return { item_id: assessmentItemId(1), option_letter: 'B', ...overrides };
}

export function makePaperSheetInput(overrides: Partial<PaperSheetInput> = {}): PaperSheetInput {
    return {
        version: null,
        absent: false,
        marks: [
            { item_id: assessmentItemId(1), option_letter: 'B' },
            { item_id: assessmentItemId(2), number: '২' },
        ],
        ...overrides,
    };
}

export function makePrintItem(n = 1, overrides: Partial<PrintItem> = {}): PrintItem {
    return {
        position: n,
        type: 'choice',
        prompt: 'কোন শব্দে ‘ক্ষ’ আছে?',
        lang: 'bn',
        sentence: null,
        options: [
            { letter: 'A', text: 'পক্ষী' },
            { letter: 'B', text: 'রক্ত' },
            { letter: 'C', text: 'ভক্ত' },
        ],
        order_items: [],
        pairs: null,
        answer: null,
        ...overrides,
    };
}

/** The question copy of a paper check: no answers. */
export function makePrintableAssessment(overrides: Partial<PrintableAssessment> = {}): PrintableAssessment {
    const ref = classSubject();

    return {
        copy: 'questions',
        assessment: { id: ASSESSMENT_ID, title: 'কাগজের যাচাই', delivery: 'paper', opens_on: LEARNING_TODAY },
        class: { level: ref.level, section: { name: 'ক' }, subject: ref.subject },
        items: [makePrintItem(1), makePrintItem(2, { type: 'number', prompt: 'কয়টি শব্দে ‘ক্ষ’ আছে?', options: [] })],
        ...overrides,
    };
}

export function makePracticeSheet(overrides: Partial<PracticeSheet> = {}): PracticeSheet {
    return {
        misconception: makeStaffMisconceptionRef(),
        content: { content_id: fixtureId('PRCT'), title: 'ক্ষ আর ক্ত অনুশীলন', lang: 'bn' },
        questions: [
            makePrintItem(1, { answer: { letter: 'A', number: null, order: null, pairs: null } }),
            makePrintItem(2, {
                type: 'number',
                prompt: 'কয়টি শব্দে ‘ক্ষ’ আছে?',
                options: [],
                answer: { letter: null, number: 2, order: null, pairs: null },
            }),
        ],
        ...overrides,
    };
}

/* ——— Student ——— */

/** An open in-app check the child has not started. */
export function makeStudentAssessmentRow(overrides: Partial<StudentAssessmentRow> = {}): StudentAssessmentRow {
    return {
        id: ASSESSMENT_ID,
        title: 'যুক্তবর্ণের ছোট যাচাই',
        subject: LEARNING_SUBJECT,
        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
        phase: 'open',
        opens_on: LEARNING_TODAY,
        closes_on: '2026-10-05',
        item_count: 4,
        attempt: null,
        result: null,
        ...overrides,
    };
}

export function makeStudentAssessments(overrides: Partial<StudentAssessments> = {}): StudentAssessments {
    return {
        today: LEARNING_TODAY,
        current_class: makeLearnerClass(),
        assessments: [makeStudentAssessmentRow()],
        ...overrides,
    };
}

/** A shown attempt question of the given type, unanswered: keys only, never correctness. */
export function makeAttemptQuestion(
    type: CheckQuestionType = 'choice',
    overrides: Partial<AttemptQuestionView> = {},
    n = 1,
): AttemptQuestionView {
    const base: AttemptQuestionView = {
        item_id: assessmentItemId(n),
        position: n,
        type,
        lang: 'bn',
        prompt: 'কোন শব্দে ‘ক্ষ’ আছে?',
        options: [],
        items: [],
        pairs: null,
        sentence: null,
        unavailable: false,
        answered: false,
        given: null,
    };

    switch (type) {
        case 'choice':
            base.options = [
                { key: 1, text: 'রক্ত' },
                { key: 2, text: 'পক্ষী' },
                { key: 3, text: 'ভক্ত' },
            ];
            break;
        case 'blank':
            base.prompt = 'প___ী';
            base.sentence = { before: 'প', after: 'ী' };
            base.options = [
                { key: 1, text: 'ক্ত' },
                { key: 2, text: 'ক্ষ' },
            ];
            break;
        case 'number':
            base.prompt = 'কয়টি শব্দে ‘ক্ষ’ আছে?';
            break;
        case 'order':
            base.prompt = 'ছোট থেকে বড় সাজাও';
            base.items = [
                { key: 1, text: '১২' },
                { key: 2, text: '৩' },
                { key: 3, text: '৬' },
            ];
            break;
        case 'match':
            base.prompt = 'মিল করো';
            base.pairs = {
                left: [
                    { key: 1, text: 'ক্ষ' },
                    { key: 2, text: 'ক্ত' },
                    { key: 3, text: 'ঞ্জ' },
                ],
                right: [
                    { key: 1, text: 'রক্ত' },
                    { key: 2, text: 'গঞ্জ' },
                    { key: 3, text: 'পক্ষী' },
                ],
            };
            break;
    }

    return { ...base, ...overrides };
}

export function makeAttemptState(overrides: Partial<AttemptState> = {}): AttemptState {
    return { status: 'open', ended: false, answered: 0, total: 4, ...overrides };
}

/** S2 while open, after the start: four questions, none answered. */
export function makeStudentAssessmentView(overrides: Partial<StudentAssessmentView> = {}): StudentAssessmentView {
    return {
        assessment: makeStudentAssessmentRow({ attempt: { status: 'open', answered: 0 } }),
        attempt: makeAttemptState(),
        questions: [
            makeAttemptQuestion('choice', {}, 1),
            makeAttemptQuestion('number', {}, 2),
            makeAttemptQuestion('blank', {}, 3),
            makeAttemptQuestion('order', {}, 4),
        ],
        result: null,
        practice: [],
        ...overrides,
    };
}

/** S2 after the end: no questions, the result as a count, the practice the view carries. */
export function makeEndedAssessmentView(overrides: Partial<StudentAssessmentView> = {}): StudentAssessmentView {
    const result = makeResultCount();

    return makeStudentAssessmentView({
        assessment: makeStudentAssessmentRow({ phase: 'ended', attempt: { status: 'submitted', answered: 4 }, result }),
        attempt: makeAttemptState({ status: 'submitted', ended: true, answered: 4 }),
        questions: [],
        result,
        practice: [makePracticeOffer()],
        ...overrides,
    });
}

export function makeAttemptAnswerInput(overrides: Partial<AttemptAnswerInput> = {}): AttemptAnswerInput {
    return { request_key: CREATE_KEY, item_id: assessmentItemId(1), option_key: 2, ...overrides };
}

export function makeAttemptAnswerResult(overrides: Partial<AttemptAnswerResult> = {}): AttemptAnswerResult {
    return {
        question: makeAttemptQuestion('choice', {
            answered: true,
            given: { option_key: 2, number: null, arrangement: null },
        }),
        attempt: makeAttemptState({ answered: 1 }),
        ...overrides,
    };
}

export type FakeAssessmentsApi = { [Method in keyof AssessmentsApi]: Mock };

/** A class-check API whose calls are spies; unmocked calls reject. */
export function fakeAssessmentsApi(
    overrides: Partial<Record<keyof AssessmentsApi, Mock>> = {},
): FakeAssessmentsApi & AssessmentsApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        practiceSheet: reject(),
        bank: reject(),
        list: reject(),
        create: reject(),
        show: reject(),
        save: reject(),
        publish: reject(),
        close: reject(),
        cancel: reject(),
        results: reject(),
        paperSheets: reject(),
        paperSheet: reject(),
        savePaperSheet: reject(),
        print: reject(),
        myAssessments: reject(),
        myAssessment: reject(),
        startAttempt: reject(),
        answer: reject(),
        submit: reject(),
        ...overrides,
    } as unknown as FakeAssessmentsApi & AssessmentsApi;
}
