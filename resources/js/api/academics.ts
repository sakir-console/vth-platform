import type { ApiClient, DataResponse, QueryValue } from './client';
import type { Paginated } from './institutes';
import { withCsrfRetry } from './csrf';

export type AcademicSessionStatus = 'draft' | 'active' | 'closed';
export type AcademicRecordStatus = 'active' | 'archived';
export type EnrollmentStatus =
    'planned' | 'active' | 'moved' | 'withdrawn' | 'transferred_out' | 'completed' | 'cancelled';
export type AssignmentStatus = 'planned' | 'active' | 'ended' | 'cancelled';

export interface AcademicLevel {
    id: string;
    key: string;
    level_number: number;
    name: string;
    name_en: string;
}

export interface Subject {
    id: string;
    key: string;
    name: string;
    name_en: string;
}

export interface CatalogLevel extends AcademicLevel {
    subjects: (Subject & { is_compulsory: boolean })[];
}

export interface AcademicSessionSummary {
    id: string;
    name: string;
    starts_on: string;
    ends_on: string;
    status: AcademicSessionStatus;
    version: number;
    activated_at: string | null;
    closed_at: string | null;
}

/** Live (planned and active) records only; ended ones are history. */
export interface LiveCounts {
    planned: number;
    active: number;
}

export interface SectionSummary {
    id: string;
    name: string;
    status: AcademicRecordStatus;
    version: number;
    enrollments: LiveCounts;
    assignments: LiveCounts;
}

export interface ClassSubjectSummary {
    id: string;
    status: AcademicRecordStatus;
    version: number;
    subject: Subject;
    assignments: LiveCounts;
    allowed_actions: { archive: boolean };
}

export interface SessionClassSummary {
    id: string;
    status: AcademicRecordStatus;
    version: number;
    level: AcademicLevel;
    allowed_actions: { archive: boolean; add_section: boolean; add_subject: boolean };
    sections: SectionSummary[];
    subjects: ClassSubjectSummary[];
}

export interface AcademicSessionDetail extends AcademicSessionSummary {
    allowed_actions: { update: boolean; activate: boolean; close: boolean; add_class: boolean };
    enrollments: LiveCounts;
    classes: SessionClassSummary[];
}

export interface SessionClassDetail extends SessionClassSummary {
    session: AcademicSessionSummary;
    available_subjects: Subject[];
}

export interface ClassSectionDetail extends SectionSummary {
    allowed_actions: { rename: boolean; archive: boolean };
    session: AcademicSessionSummary;
    class: { id: string; status: AcademicRecordStatus; level: AcademicLevel };
    subjects: { id: string; subject: Subject }[];
}

export interface EnrollmentStudent {
    id: string;
    display_name: string | null;
    username: string | null;
}

export interface EnrollmentRow {
    id: string;
    status: EnrollmentStatus;
    roll_number: string | null;
    version: number;
    enrolled_on: string;
    activated_at: string | null;
    ended_at: string | null;
    student: EnrollmentStudent;
    allowed_actions: { change_roll: boolean; move: boolean; end: boolean; cancel: boolean };
}

export interface EnrollmentEvent {
    id: string;
    event: 'created' | 'roll_changed' | 'activated' | 'moved' | 'ended' | 'cancelled' | 'completed';
    from_status: EnrollmentStatus | null;
    to_status: EnrollmentStatus | null;
    from_roll_number: string | null;
    to_roll_number: string | null;
    related_enrollment_id: string | null;
    actor: { display_name: string | null };
    occurred_at: string;
}

export interface EnrollmentDetail extends EnrollmentRow {
    end_reason: string | null;
    previous_enrollment_id: string | null;
    next_enrollment_id: string | null;
    section: { id: string; name: string };
    class: { id: string; level: AcademicLevel };
    session: AcademicSessionSummary;
    /** The latest events; `events_total` says how many exist. */
    events: EnrollmentEvent[];
    events_total: number;
}

export interface UnenrolledStudent {
    membership_id: string;
    student: EnrollmentStudent;
    /** Where the student's current enrollment is, without naming another institute. */
    current_enrollment: 'this_institute' | 'elsewhere' | null;
}

export interface AssignmentRow {
    id: string;
    status: AssignmentStatus;
    version: number;
    activated_at: string | null;
    ended_at: string | null;
    end_reason: string | null;
    instructor: { membership_id: string; id: string; display_name: string | null };
    section: { id: string; name: string };
    subject: Subject & { id: string };
    allowed_actions: { end: boolean; cancel: boolean };
}

export interface AssignableInstructor {
    membership_id: string;
    instructor: { id: string; display_name: string | null };
    live_assignments: number;
}

/** One class the signed-in instructor teaches in the active session. */
export interface MyClass {
    assignment_id: string;
    section: { id: string; name: string };
    class: { level: AcademicLevel };
    subject: Subject;
    students: number;
}

export interface RosterRow {
    enrollment_id: string;
    display_name: string | null;
    roll_number: string | null;
    status: EnrollmentStatus;
}

export interface EnrollmentSummary {
    enrollment_id: string;
    status: EnrollmentStatus;
    roll_number: string | null;
    enrolled_on: string;
    ended_at: string | null;
    session: AcademicSessionSummary;
    class: { level: AcademicLevel };
    section: { id: string; name: string };
}

/** A student's own academic details, and what a guardian sees for a verified child. */
export interface StudentAcademic {
    current: (EnrollmentSummary & { subjects: Subject[] }) | null;
    /** Planned enrolments in a session that has not started; never part of the history. */
    upcoming: EnrollmentSummary[];
    history: EnrollmentSummary[];
    history_total: number;
}

export interface PageMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

/** Lists that carry page context (the section, session, class or subject they belong to). */
export interface PageOf<T, TMeta = Record<string, never>> {
    data: T[];
    meta: PageMeta & TMeta;
}

export interface SessionInput {
    name: string;
    starts_on: string;
    ends_on: string;
}

/**
 * Academic structure, enrollments and instructor assignments. Every response
 * comes from server-side authorisation; the institute is always in the path.
 */
export function createAcademicApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const base = (institute: string) => `institutes/${institute}`;

    return {
        catalog: (institute: string) =>
            data(client.get<DataResponse<{ levels: CatalogLevel[] }>>(`${base(institute)}/academic-catalog`)),

        sessions: (institute: string, query: Record<string, QueryValue> = {}) =>
            client.get<Paginated<AcademicSessionSummary>>(`${base(institute)}/academic-sessions`, { query }),
        session: (institute: string, session: string) =>
            data(client.get<DataResponse<AcademicSessionDetail>>(`${base(institute)}/academic-sessions/${session}`)),
        createSession: (institute: string, input: SessionInput) =>
            data(
                send(() =>
                    client.post<DataResponse<AcademicSessionDetail>>(`${base(institute)}/academic-sessions`, {
                        body: input,
                    }),
                ),
            ),
        updateSession: (institute: string, session: string, input: SessionInput, version: number) =>
            data(
                send(() =>
                    client.patch<DataResponse<AcademicSessionDetail>>(
                        `${base(institute)}/academic-sessions/${session}`,
                        { body: { ...input, version } },
                    ),
                ),
            ),
        activateSession: (institute: string, session: string, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<AcademicSessionDetail>>(
                        `${base(institute)}/academic-sessions/${session}/activate`,
                        { body: { version } },
                    ),
                ),
            ),
        closeSession: (institute: string, session: string, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<AcademicSessionDetail>>(
                        `${base(institute)}/academic-sessions/${session}/close`,
                        { body: { version, confirm: true } },
                    ),
                ),
            ),

        sessionClass: (institute: string, sessionClass: string) =>
            data(client.get<DataResponse<SessionClassDetail>>(`${base(institute)}/session-classes/${sessionClass}`)),
        addClass: (institute: string, session: string, academicLevelId: string) =>
            data(
                send(() =>
                    client.post<DataResponse<SessionClassDetail>>(
                        `${base(institute)}/academic-sessions/${session}/classes`,
                        { body: { academic_level_id: academicLevelId } },
                    ),
                ),
            ),
        archiveClass: (institute: string, sessionClass: string, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<SessionClassDetail>>(
                        `${base(institute)}/session-classes/${sessionClass}/archive`,
                        { body: { version } },
                    ),
                ),
            ),
        addSection: (institute: string, sessionClass: string, name: string) =>
            data(
                send(() =>
                    client.post<DataResponse<ClassSectionDetail>>(
                        `${base(institute)}/session-classes/${sessionClass}/sections`,
                        { body: { name } },
                    ),
                ),
            ),
        addSubject: (institute: string, sessionClass: string, subjectId: string) =>
            data(
                send(() =>
                    client.post<DataResponse<SessionClassDetail>>(
                        `${base(institute)}/session-classes/${sessionClass}/subjects`,
                        { body: { subject_id: subjectId } },
                    ),
                ),
            ),
        archiveSubject: (institute: string, classSubject: string, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<SessionClassDetail>>(
                        `${base(institute)}/class-subjects/${classSubject}/archive`,
                        { body: { version } },
                    ),
                ),
            ),

        section: (institute: string, section: string) =>
            data(client.get<DataResponse<ClassSectionDetail>>(`${base(institute)}/class-sections/${section}`)),
        renameSection: (institute: string, section: string, name: string, version: number) =>
            data(
                send(() =>
                    client.patch<DataResponse<ClassSectionDetail>>(`${base(institute)}/class-sections/${section}`, {
                        body: { name, version },
                    }),
                ),
            ),
        archiveSection: (institute: string, section: string, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<ClassSectionDetail>>(
                        `${base(institute)}/class-sections/${section}/archive`,
                        { body: { version } },
                    ),
                ),
            ),

        roster: (institute: string, section: string, query: Record<string, QueryValue> = {}) =>
            client.get<
                PageOf<
                    EnrollmentRow,
                    {
                        section: { id: string; name: string; status: AcademicRecordStatus };
                        session: AcademicSessionSummary;
                    }
                >
            >(`${base(institute)}/class-sections/${section}/enrollments`, { query }),
        unenrolledStudents: (institute: string, session: string, query: Record<string, QueryValue> = {}) =>
            client.get<PageOf<UnenrolledStudent, { session: AcademicSessionSummary }>>(
                `${base(institute)}/academic-sessions/${session}/unenrolled-students`,
                { query },
            ),
        enrollment: (institute: string, enrollment: string) =>
            data(client.get<DataResponse<EnrollmentDetail>>(`${base(institute)}/enrollments/${enrollment}`)),
        enrollmentEvents: (institute: string, enrollment: string, query: Record<string, QueryValue> = {}) =>
            client.get<PageOf<EnrollmentEvent>>(`${base(institute)}/enrollments/${enrollment}/events`, { query }),
        enroll: (institute: string, membershipId: string, sectionId: string, rollNumber: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<EnrollmentDetail>>(`${base(institute)}/enrollments`, {
                        body: { membership_id: membershipId, class_section_id: sectionId, roll_number: rollNumber },
                    }),
                ),
            ),
        changeRoll: (institute: string, enrollment: string, rollNumber: string | null, version: number) =>
            data(
                send(() =>
                    client.patch<DataResponse<EnrollmentDetail>>(`${base(institute)}/enrollments/${enrollment}`, {
                        body: { roll_number: rollNumber, version },
                    }),
                ),
            ),
        moveEnrollment: (
            institute: string,
            enrollment: string,
            sectionId: string,
            rollNumber: string | null,
            version: number,
        ) =>
            data(
                send(() =>
                    client.post<DataResponse<EnrollmentDetail>>(`${base(institute)}/enrollments/${enrollment}/move`, {
                        body: { class_section_id: sectionId, roll_number: rollNumber, version },
                    }),
                ),
            ),
        endEnrollment: (
            institute: string,
            enrollment: string,
            status: 'withdrawn' | 'transferred_out',
            reason: string,
            version: number,
        ) =>
            data(
                send(() =>
                    client.post<DataResponse<EnrollmentDetail>>(`${base(institute)}/enrollments/${enrollment}/end`, {
                        body: { status, reason, version },
                    }),
                ),
            ),
        cancelEnrollment: (institute: string, enrollment: string, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<EnrollmentDetail>>(`${base(institute)}/enrollments/${enrollment}/cancel`, {
                        body: { version },
                    }),
                ),
            ),

        assignments: (institute: string, session: string, query: Record<string, QueryValue> = {}) =>
            client.get<PageOf<AssignmentRow, { session: AcademicSessionSummary }>>(
                `${base(institute)}/academic-sessions/${session}/instructor-assignments`,
                { query },
            ),
        assignableInstructors: (institute: string, session: string, query: Record<string, QueryValue> = {}) =>
            client.get<PageOf<AssignableInstructor, { session: AcademicSessionSummary }>>(
                `${base(institute)}/academic-sessions/${session}/assignable-instructors`,
                { query },
            ),
        assign: (institute: string, membershipId: string, sectionId: string, classSubjectId: string) =>
            data(
                send(() =>
                    client.post<DataResponse<AssignmentRow>>(`${base(institute)}/instructor-assignments`, {
                        body: {
                            membership_id: membershipId,
                            class_section_id: sectionId,
                            class_subject_id: classSubjectId,
                        },
                    }),
                ),
            ),
        endAssignment: (institute: string, assignment: string, reason: string | null, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<AssignmentRow>>(
                        `${base(institute)}/instructor-assignments/${assignment}/end`,
                        {
                            body: reason === null ? { version } : { reason, version },
                        },
                    ),
                ),
            ),
        cancelAssignment: (institute: string, assignment: string, version: number) =>
            data(
                send(() =>
                    client.post<DataResponse<AssignmentRow>>(
                        `${base(institute)}/instructor-assignments/${assignment}/cancel`,
                        { body: { version } },
                    ),
                ),
            ),

        myClasses: (institute: string) =>
            data(
                client.get<DataResponse<{ session: AcademicSessionSummary | null; classes: MyClass[] }>>(
                    `${base(institute)}/my-classes`,
                ),
            ),
        myClassStudents: (institute: string, assignment: string, query: Record<string, QueryValue> = {}) =>
            client.get<
                PageOf<
                    RosterRow,
                    { section: { id: string; name: string }; class: { level: AcademicLevel }; subject: Subject }
                >
            >(`${base(institute)}/my-classes/${assignment}/students`, { query }),

        myEnrollment: (institute: string) =>
            data(client.get<DataResponse<StudentAcademic>>(`${base(institute)}/my-enrollment`)),
        childAcademic: (studentId: string) =>
            data(client.get<DataResponse<StudentAcademic>>(`guardian/children/${studentId}/academic`)),
    };
}

export type AcademicApi = ReturnType<typeof createAcademicApi>;
