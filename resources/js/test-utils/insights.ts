import { type Mock, vi } from 'vitest';

import type {
    AssessmentOversightRow,
    ClassInsights,
    ConceptInsight,
    CountBand,
    GuardianWeeklySummary,
    InsightsApi,
    InsightStudentRow,
    InstituteLearningOverview,
    MisconceptionInsight,
    StudentInsight,
    StuckSpot,
} from '@/api/insights';

import {
    ASSESSMENT_ID,
    makeAssignmentRef,
    makeResultCount,
    makeStaffMisconceptionRef,
    makeStudentRef,
    makeTopicRef,
    rosterEnrollmentId,
} from './assessments';
import {
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_SUBJECT,
    LEARNING_TODAY,
    LEARNING_WEEK,
    makeConceptRef,
    makeFoundationConcept,
    MISCONCEPTION_ID,
} from './learning';
import { fixtureId, LESSON_CONTENT_ID, makeLibrarySubject } from './library';

/*
 * Insight API fixtures (Phase 5, §8.2), one factory per interface. The
 * Institute Admin shapes never carry a child's name or id (D-214).
 */

export const INSIGHTS_DATA_SINCE = '2026-09-23';
export const SESSION_CLASS_ID = fixtureId('SCGR');
export const GUARDIAN_STUDENT_ID = '01JABCDEFGHJKMNPQRSTVWXYZ9';

/** The 14 Asia/Dhaka dates ending on LEARNING_TODAY, oldest first. */
export const INSIGHT_DAYS = [
    '2026-09-20',
    '2026-09-21',
    '2026-09-22',
    '2026-09-23',
    '2026-09-24',
    '2026-09-25',
    '2026-09-26',
    ...LEARNING_WEEK,
];

export function makeCountBand(value: number | null = 21): CountBand {
    return { value, suppressed: value === null };
}

/** The n-th roster child (roll n); the first needs help. */
export function makeInsightStudentRow(n = 1, overrides: Partial<InsightStudentRow> = {}): InsightStudentRow {
    const help = n === 1;

    return {
        student: makeStudentRef(n),
        active_days: help ? 4 : 2,
        struggling: help ? [{ name: makeConceptRef().name, lang: 'bn' }] : [],
        struggling_count: help ? 1 : 0,
        recurring: help
            ? [{ learning_misconception_id: MISCONCEPTION_ID, title: makeStaffMisconceptionRef().title, lang: 'bn' }]
            : [],
        recurring_count: help ? 1 : 0,
        needs_help: help,
        ...overrides,
    };
}

export function makeConceptInsight(overrides: Partial<ConceptInsight> = {}): ConceptInsight {
    return {
        concept: makeConceptRef(),
        topic: makeTopicRef(),
        counts: { not_started: 0, learning: 1, provisional: 0, mastered: 0, struggling: 1 },
        struggling_ids: [rosterEnrollmentId(1)],
        foundation_hint: { concept: makeFoundationConcept(), students: 1 },
        ...overrides,
    };
}

export function makeMisconceptionInsight(overrides: Partial<MisconceptionInsight> = {}): MisconceptionInsight {
    return {
        misconception: makeStaffMisconceptionRef(),
        concept: makeConceptRef(),
        recurring_ids: [rosterEnrollmentId(1)],
        seen_count: 1,
        fading_count: 0,
        in_tests_ids: [rosterEnrollmentId(2)],
        last_seen_on: '2026-10-02',
        practice_available: true,
        ...overrides,
    };
}

export function makeStuckSpot(overrides: Partial<StuckSpot> = {}): StuckSpot {
    return {
        content_id: LESSON_CONTENT_ID,
        kind: 'lesson',
        title: 'যুক্তবর্ণ চিনি',
        lang: 'bn',
        students: 5,
        taps: 9,
        ...overrides,
    };
}

/** T1 for a section of two children (§7.6 example). */
export function makeClassInsights(overrides: Partial<ClassInsights> = {}): ClassInsights {
    return {
        assignment: makeAssignmentRef(),
        today: LEARNING_TODAY,
        data_since: INSIGHTS_DATA_SINCE,
        learning_paused: false,
        curriculum_available: true,
        windows: { activity_days: 14, misconception_days: 28, stuck_spot_days: 28 },
        stuck_spot_min_students: 3,
        students: [makeInsightStudentRow(1), makeInsightStudentRow(2)],
        concepts: [makeConceptInsight()],
        misconceptions: [makeMisconceptionInsight()],
        stuck_spots: [makeStuckSpot()],
        ...overrides,
    };
}

export function makeStudentInsight(overrides: Partial<StudentInsight> = {}): StudentInsight {
    return {
        assignment: makeAssignmentRef(),
        student: makeStudentRef(1),
        today: LEARNING_TODAY,
        data_since: INSIGHTS_DATA_SINCE,
        concepts: [
            { concept: makeConceptRef(), state: 'struggling', last_evidence_on: '2026-10-02' },
            { concept: makeFoundationConcept(), state: 'mastered', last_evidence_on: '2026-09-30' },
        ],
        misconceptions: [
            {
                misconception: makeStaffMisconceptionRef(),
                state: 'recurring',
                last_seen_on: '2026-10-02',
                hit_dates: 2,
                practice_available: true,
            },
        ],
        in_tests: [{ misconception: makeStaffMisconceptionRef(), assessments: 1 }],
        activity: {
            days: INSIGHT_DAYS.map((date, index) => ({ date, active: index % 3 === 0 })),
            lessons_finished: 2,
            practice_done: 1,
        },
        assessments: [
            {
                id: ASSESSMENT_ID,
                title: 'যুক্তবর্ণের ছোট যাচাই',
                delivery: 'in_app',
                phase: 'ended',
                status: 'submitted',
                result: makeResultCount(),
            },
        ],
        ...overrides,
    };
}

/** O1: one class of 32 children, one of 4 (suppressed) — no child names or ids anywhere. */
export function makeInstituteLearningOverview(
    overrides: Partial<InstituteLearningOverview> = {},
): InstituteLearningOverview {
    const ref = makeLibrarySubject().class_subject;

    return {
        session: { id: ref.session.id, name: ref.session.name },
        today: LEARNING_TODAY,
        data_since: INSIGHTS_DATA_SINCE,
        min_group_size: 5,
        learning_paused: false,
        classes: [
            {
                session_class_id: SESSION_CLASS_ID,
                level: ref.level,
                enrolled: 32,
                suppressed: false,
                subjects: [
                    {
                        class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                        subject: LEARNING_SUBJECT,
                        active_7d: makeCountBand(21),
                        finished_lesson_7d: makeCountBand(null),
                        struggling_concepts: [{ concept: { name: makeConceptRef().name, lang: 'bn' }, children: 6 }],
                        recurring_misconceptions: [],
                        assessments: { published: 1, closed: 2 },
                    },
                ],
            },
            {
                session_class_id: fixtureId('SCGR', 2),
                level: { ...ref.level, id: fixtureId('GRD', 4), level_number: 4, key: 'nctb_class_4' },
                enrolled: 4,
                suppressed: true,
                subjects: [],
            },
        ],
        ...overrides,
    };
}

export function makeAssessmentOversightRow(overrides: Partial<AssessmentOversightRow> = {}): AssessmentOversightRow {
    const ref = makeLibrarySubject().class_subject;

    return {
        id: ASSESSMENT_ID,
        title: 'যুক্তবর্ণের ছোট যাচাই',
        level: ref.level,
        section: { id: makeAssignmentRef().section.id, name: 'ক' },
        subject: ref.subject,
        delivery: 'in_app',
        status: 'published',
        phase: 'open',
        opens_on: LEARNING_TODAY,
        closes_on: '2026-10-05',
        item_count: 4,
        created_by: { display_name: 'মো. জাহাঙ্গীর আলম' },
        participation: makeCountBand(5),
        ...overrides,
    };
}

/** G1 for the current week (Saturday first), with the staff notice. */
export function makeGuardianWeeklySummary(overrides: Partial<GuardianWeeklySummary> = {}): GuardianWeeklySummary {
    const start = '2026-10-03';
    const days = ['2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06', '2026-10-07', '2026-10-08', '2026-10-09'];

    return {
        available: true,
        paused: { learning: false, assessments: false },
        learning_started: true,
        staff_insights: true,
        week: { start, end: LEARNING_TODAY, is_current: true },
        weeks: [
            { start, end: '2026-10-09' },
            { start: '2026-09-26', end: '2026-10-02' },
            { start: '2026-09-19', end: '2026-09-25' },
            { start: '2026-09-12', end: '2026-09-18' },
        ],
        days: days.map((date) => ({
            date,
            studied: date === LEARNING_TODAY,
            rest: date === '2026-10-09',
            future: date > LEARNING_TODAY,
        })),
        days_studied: 1,
        quiet: false,
        lessons_finished: 1,
        practice_done: 1,
        assessments_done: 1,
        subjects: [
            {
                subject: LEARNING_SUBJECT,
                doing_well: [{ name: 'স্বরবর্ণ চেনা', lang: 'bn' }],
                needs_help: [{ name: makeConceptRef().name, lang: 'bn' }],
                returning_mistakes: [
                    {
                        learner_title: makeStaffMisconceptionRef().learner_title,
                        guardian_tip: 'খবরের কাগজে একসাথে ‘ক্ষ’ খুঁজে দেখুন।',
                        lang: 'bn',
                    },
                ],
                improving: [],
            },
        ],
        ...overrides,
    };
}

export type FakeInsightsApi = { [Method in keyof InsightsApi]: Mock };

/** An insight API whose calls are spies; unmocked calls reject. */
export function fakeInsightsApi(
    overrides: Partial<Record<keyof InsightsApi, Mock>> = {},
): FakeInsightsApi & InsightsApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        classInsights: reject(),
        studentInsight: reject(),
        learningOverview: reject(),
        assessmentOversight: reject(),
        weeklySummary: reject(),
        ...overrides,
    } as unknown as FakeInsightsApi & InsightsApi;
}
