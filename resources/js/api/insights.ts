/**
 * Learning insights (Phase 5, spec §8.2): the teacher's class and child views,
 * the Institute Admin's small-count overview and check oversight, and the
 * guardian's weekly summary. Every figure is computed on read by the server
 * within the caller's own scope; the Institute Admin never receives a child's
 * name or id (D-214), and nothing here is kept outside the mounted page (§9.7).
 */
import type { AcademicLevel, Subject } from './academics';
import type { ApiClient, DataResponse } from './client';
import type { Locale } from './contentTypes';
import type { Paginated } from './institutes';
import type {
    AssessmentDelivery,
    AssessmentPhase,
    AssessmentStatus,
    AssignmentRef,
    ChildResultStatus,
    ResultCount,
    StaffMisconceptionRef,
    StudentRef,
    TopicRef,
} from './assessments';
import type { ConceptName, ConceptRef, MasteryCounts, MasteryState } from './learning';

export type MisconceptionState = 'seen' | 'recurring' | 'fading';
/**
 * Institute Admin child counts (D-214): null ⇔ 1 ≤ n < min_group_size or 1 ≤ group − n < min_group_size, where group
 * is the class's (O1) or section's (O2) active enrolment; 0 and group are exact, except that O2 sends null for every
 * count of a section with fewer than min_group_size children.
 */
export interface CountBand {
    value: number | null;
    suppressed: boolean;
}
export interface InsightStudentRow {
    student: StudentRef;
    active_days: number; // 0…windows.activity_days, this class subject only; learning runs started + learning_responses (§5.7 Activity), never assessment answers or marks
    struggling: ConceptName[]; // ≤ 3, version order
    struggling_count: number;
    recurring: { learning_misconception_id: string; title: string; lang: Locale }[]; // ≤ 3, newest hit first
    recurring_count: number;
    needs_help: boolean;
}
export interface ConceptInsight {
    concept: ConceptRef;
    topic: TopicRef | null; // the topic that introduces it in the current version
    counts: MasteryCounts; // sums to students.length
    struggling_ids: string[]; // roll order
    foundation_hint: { concept: ConceptRef; students: number } | null;
}
export interface MisconceptionInsight {
    misconception: StaffMisconceptionRef;
    concept: ConceptRef;
    recurring_ids: string[]; // roll order
    seen_count: number;
    fading_count: number;
    in_tests_ids: string[]; // roll order: showed it in this section's tests within the window
    last_seen_on: string | null;
    practice_available: boolean;
}
export interface StuckSpot {
    content_id: string;
    kind: 'lesson' | 'refresher' | 'practice'; // lesson, refresher → link to instructor-class-lesson; practice → no link
    title: string;
    lang: Locale;
    students: number; // ≥ vth.analytics.stuck_spot_min_students (3); spots with fewer children are not sent
    taps: number;
}
export interface ClassInsights {
    assignment: AssignmentRef;
    today: string;
    data_since: string; // D-235: the day class_insights was switched on; nothing learned before it is folded
    learning_paused: boolean;
    curriculum_available: boolean; // false → concepts: [], misconceptions: []
    windows: { activity_days: number; misconception_days: number; stuck_spot_days: number };
    stuck_spot_min_students: number; // vth.analytics.stuck_spot_min_students: the fewest children a listed stuck spot has
    students: InsightStudentRow[]; // the section's children now, roll order; every *_ids entry is one of their enrollment_id values
    concepts: ConceptInsight[]; // taught concepts in version order, then foundation concepts with evidence
    misconceptions: MisconceptionInsight[]; // most recurring first, then most in tests, then catalogue order
    stuck_spots: StuckSpot[]; // ≤ 5
}
export interface StudentInsight {
    assignment: AssignmentRef;
    student: StudentRef;
    today: string;
    data_since: string; // D-235
    concepts: { concept: ConceptRef; state: MasteryState; last_evidence_on: string | null }[]; // version order
    misconceptions: {
        misconception: StaffMisconceptionRef;
        state: MisconceptionState;
        last_seen_on: string;
        hit_dates: number;
        practice_available: boolean;
    }[];
    in_tests: { misconception: StaffMisconceptionRef; assessments: number }[];
    activity: { days: { date: string; active: boolean }[]; lessons_finished: number; practice_done: number }; // 14 days, oldest first; active = §5.7 Activity (learning only, no assessment answers or marks)
    assessments: {
        id: string;
        title: string;
        delivery: AssessmentDelivery;
        phase: AssessmentPhase;
        status: ChildResultStatus;
        result: ResultCount | null;
    }[]; // ≤ 20, newest first
}
export interface InstituteLearningOverview {
    session: { id: string; name: string } | null; // the active session; null → classes: []
    today: string;
    data_since: string; // D-235
    min_group_size: number;
    learning_paused: boolean;
    classes: {
        session_class_id: string;
        level: AcademicLevel;
        enrolled: number;
        suppressed: boolean; // enrolled < min_group_size → subjects: []
        subjects: {
            class_subject_id: string;
            subject: Subject;
            active_7d: CountBand; // §5.7 Activity: learning runs started + learning_responses; assessment answers and marks never count
            finished_lesson_7d: CountBand;
            struggling_concepts: { concept: ConceptName; children: number }[]; // only n ≥ min and enrolled − n ≥ min, ≤ 5
            recurring_misconceptions: { title: string; lang: Locale; children: number }[]; // same rule, ≤ 5
            assessments: { published: number; closed: number };
        }[];
    }[]; // level order
}
export interface AssessmentOversightRow {
    id: string;
    title: string;
    level: AcademicLevel;
    section: { id: string; name: string };
    subject: Subject;
    delivery: AssessmentDelivery;
    status: AssessmentStatus;
    phase: AssessmentPhase;
    opens_on: string | null;
    closes_on: string | null;
    item_count: number;
    created_by: { display_name: string | null };
    participation: CountBand; // against the section's active enrolment; null for a section of fewer than min_group_size
}
/** O2's page: the rows, their meta and the small-group threshold (vth.analytics.min_group_size) its legend names. */
export type AssessmentOversightPage = Paginated<AssessmentOversightRow> & { min_group_size: number };
export interface GuardianWeeklySummary {
    available: boolean; // the child's current enrolment is at the link's institute; false → subjects: []
    paused: { learning: boolean; assessments: boolean }; // off after being on; a feature never switched on is not paused
    learning_started: boolean; // false: learning was never switched on at the link's institute (O-11) → no day strip
    staff_insights: boolean; // class_insights is on at the link's institute → guardians.weekly.staffNotice (D-235)
    week: { start: string; end: string; is_current: boolean }; // end: today for the current week
    weeks: { start: string; end: string }[]; // 4, newest first
    days: { date: string; studied: boolean; rest: boolean; future: boolean }[]; // 7, Saturday first; studied = §5.7 Activity (learning only; assessments count in assessments_done)
    days_studied: number;
    quiet: boolean;
    lessons_finished: number;
    practice_done: number;
    assessments_done: number;
    subjects: {
        subject: Subject;
        doing_well: ConceptName[]; // ≤ 3
        needs_help: ConceptName[]; // ≤ 3
        returning_mistakes: { learner_title: string; guardian_tip: string; lang: Locale }[]; // ≤ 2
        improving: { learner_title: string; lang: Locale }[]; // ≤ 2
    }[];
}
export interface InsightsApiMethods {
    classInsights(institute: string, assignment: string, signal?: AbortSignal): Promise<ClassInsights>;
    studentInsight(
        institute: string,
        assignment: string,
        enrollment: string,
        signal?: AbortSignal,
    ): Promise<StudentInsight>;
    learningOverview(institute: string, signal?: AbortSignal): Promise<InstituteLearningOverview>;
    assessmentOversight(
        institute: string,
        query: { page?: number; per_page?: number },
        signal?: AbortSignal,
    ): Promise<AssessmentOversightPage>;
    weeklySummary(student: string, week?: string | null, signal?: AbortSignal): Promise<GuardianWeeklySummary>;
}

/** Read-only endpoints T1, T2, O1, O2 and G1; paginated lists are returned whole (data + meta). */
export function createInsightsApi(client: ApiClient): InsightsApiMethods {
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const get = <T>(path: string, signal?: AbortSignal) => data(client.get<DataResponse<T>>(path, { signal }));
    const teaching = (institute: string, assignment: string) => `institutes/${institute}/my-classes/${assignment}`;

    return {
        classInsights: (institute, assignment, signal) =>
            get<ClassInsights>(`${teaching(institute, assignment)}/insights`, signal),
        studentInsight: (institute, assignment, enrollment, signal) =>
            get<StudentInsight>(`${teaching(institute, assignment)}/insights/students/${enrollment}`, signal),
        learningOverview: (institute, signal) =>
            get<InstituteLearningOverview>(`institutes/${institute}/oversight/learning`, signal),
        assessmentOversight: (institute, query, signal) =>
            client.get<AssessmentOversightPage>(`institutes/${institute}/oversight/assessments`, {
                query,
                signal,
            }),
        weeklySummary: (student, week, signal) =>
            data(
                client.get<DataResponse<GuardianWeeklySummary>>(`guardian/children/${student}/weekly-summary`, {
                    query: { week: week ?? undefined },
                    signal,
                }),
            ),
    };
}
export type InsightsApi = ReturnType<typeof createInsightsApi>;
