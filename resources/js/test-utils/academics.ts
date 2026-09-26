import { type Mock, vi } from 'vitest';

import type {
    AcademicApi,
    AcademicSessionDetail,
    AcademicSessionSummary,
    AssignmentRow,
    ClassSectionDetail,
    EnrollmentDetail,
    EnrollmentRow,
    MyClass,
    PageOf,
    SessionClassDetail,
    StudentAcademic,
} from '@/api/academics';

export const SESSION_ID = '01JACADEMYSESS000000000001';
export const CLASS_ID = '01JACADEMYGRADE00000000001';
export const SECTION_ID = '01JACADEMYSECTN00000000001';
export const CLASS_SUBJECT_ID = '01JACADEMYSBJT000000000001';
export const ENROLLMENT_ID = '01JACADEMYENRMT00000000001';
export const ASSIGNMENT_ID = '01JACADEMYASGN000000000001';

const LEVEL = {
    id: '01JACADEMYCAT3000000000001',
    key: 'nctb_class_3',
    level_number: 3,
    name: 'তৃতীয় শ্রেণি',
    name_en: 'Class 3',
};
const BANGLA = { id: '01JACADEMYSBJT200000000001', key: 'bangla', name: 'বাংলা', name_en: 'Bangla' };

export function makeSessionSummary(overrides: Partial<AcademicSessionSummary> = {}): AcademicSessionSummary {
    return {
        id: SESSION_ID,
        name: '২০২৭',
        starts_on: '2027-01-01',
        ends_on: '2027-12-31',
        status: 'draft',
        version: 1,
        activated_at: null,
        closed_at: null,
        ...overrides,
    };
}

export function makeSessionDetail(overrides: Partial<AcademicSessionDetail> = {}): AcademicSessionDetail {
    return {
        ...makeSessionSummary(),
        allowed_actions: { update: true, activate: true, close: true, add_class: true },
        enrollments: { planned: 0, active: 0 },
        classes: [
            {
                id: CLASS_ID,
                status: 'active',
                version: 1,
                level: LEVEL,
                allowed_actions: { archive: true, add_section: true, add_subject: true },
                sections: [
                    {
                        id: SECTION_ID,
                        name: 'ক',
                        status: 'active',
                        version: 1,
                        enrollments: { planned: 1, active: 0 },
                        assignments: { planned: 0, active: 0 },
                    },
                ],
                subjects: [
                    {
                        id: CLASS_SUBJECT_ID,
                        status: 'active',
                        version: 1,
                        subject: BANGLA,
                        assignments: { planned: 0, active: 0 },
                        allowed_actions: { archive: true },
                    },
                ],
            },
        ],
        ...overrides,
    };
}

export function makeClassDetail(overrides: Partial<SessionClassDetail> = {}): SessionClassDetail {
    const session = makeSessionDetail();

    return { ...session.classes[0]!, session: makeSessionSummary(), available_subjects: [], ...overrides };
}

export function makeSectionDetail(overrides: Partial<ClassSectionDetail> = {}): ClassSectionDetail {
    return {
        id: SECTION_ID,
        name: 'ক',
        status: 'active',
        version: 1,
        enrollments: { planned: 1, active: 0 },
        assignments: { planned: 0, active: 0 },
        allowed_actions: { rename: true, archive: true },
        session: makeSessionSummary(),
        class: { id: CLASS_ID, status: 'active', level: LEVEL },
        subjects: [{ id: CLASS_SUBJECT_ID, subject: BANGLA }],
        ...overrides,
    };
}

export function makeEnrollmentRow(overrides: Partial<EnrollmentRow> = {}): EnrollmentRow {
    return {
        id: ENROLLMENT_ID,
        status: 'planned',
        roll_number: '007',
        version: 1,
        enrolled_on: '2026-12-01',
        activated_at: null,
        ended_at: null,
        student: { id: '01JACADEMYSTDNT00000000001', display_name: 'রাফি আহমেদ', username: 'stestrafi' },
        allowed_actions: { change_roll: true, move: true, end: false, cancel: true },
        ...overrides,
    };
}

export function makeEnrollmentDetail(overrides: Partial<EnrollmentDetail> = {}): EnrollmentDetail {
    return {
        ...makeEnrollmentRow(),
        end_reason: null,
        previous_enrollment_id: null,
        next_enrollment_id: null,
        section: { id: SECTION_ID, name: 'ক' },
        class: { id: CLASS_ID, level: LEVEL },
        session: makeSessionSummary(),
        events: [],
        events_total: 0,
        ...overrides,
    };
}

export function makeAssignmentRow(overrides: Partial<AssignmentRow> = {}): AssignmentRow {
    return {
        id: ASSIGNMENT_ID,
        status: 'planned',
        version: 1,
        activated_at: null,
        ended_at: null,
        end_reason: null,
        instructor: {
            membership_id: '01JACADEMYMEMBR00000000001',
            id: '01JACADEMYTEACHER000000001',
            display_name: 'নাসরিন আক্তার',
        },
        section: { id: SECTION_ID, name: 'ক' },
        subject: { ...BANGLA, id: CLASS_SUBJECT_ID },
        allowed_actions: { end: false, cancel: true },
        ...overrides,
    };
}

export function makeMyClass(overrides: Partial<MyClass> = {}): MyClass {
    return {
        assignment_id: ASSIGNMENT_ID,
        section: { id: SECTION_ID, name: 'ক' },
        class: { level: LEVEL },
        subject: BANGLA,
        students: 1,
        ...overrides,
    };
}

export function makeStudentAcademic(overrides: Partial<StudentAcademic> = {}): StudentAcademic {
    return {
        current: {
            enrollment_id: ENROLLMENT_ID,
            status: 'active',
            roll_number: '007',
            enrolled_on: '2027-01-05',
            ended_at: null,
            session: makeSessionSummary({ status: 'active' }),
            class: { level: LEVEL },
            section: { id: SECTION_ID, name: 'ক' },
            subjects: [BANGLA],
        },
        upcoming: [],
        history: [],
        history_total: 0,
        ...overrides,
    };
}

/** A page of rows in the API's list shape, with the page context lists carry. */
export function makePage<T, TMeta extends object = Record<string, never>>(rows: T[], meta: TMeta): PageOf<T, TMeta> {
    return {
        data: rows,
        meta: {
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: rows.length,
            from: rows.length === 0 ? null : 1,
            to: rows.length === 0 ? null : rows.length,
            ...meta,
        },
    };
}

export type FakeAcademicApi = { [Method in keyof AcademicApi]: Mock };

/** An AcademicApi whose methods are Vitest mocks; unset methods reject. */
export function fakeAcademicApi(
    overrides: Partial<Record<keyof AcademicApi, Mock>> = {},
): FakeAcademicApi & AcademicApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        catalog: reject(),
        sessions: reject(),
        session: reject(),
        createSession: reject(),
        updateSession: reject(),
        activateSession: reject(),
        closeSession: reject(),
        sessionClass: reject(),
        addClass: reject(),
        archiveClass: reject(),
        addSection: reject(),
        addSubject: reject(),
        archiveSubject: reject(),
        section: reject(),
        renameSection: reject(),
        archiveSection: reject(),
        roster: reject(),
        unenrolledStudents: reject(),
        enrollment: reject(),
        enrollmentEvents: reject(),
        enroll: reject(),
        changeRoll: reject(),
        moveEnrollment: reject(),
        endEnrollment: reject(),
        cancelEnrollment: reject(),
        assignments: reject(),
        assignableInstructors: reject(),
        assign: reject(),
        endAssignment: reject(),
        cancelAssignment: reject(),
        myClasses: reject(),
        myClassStudents: reject(),
        myEnrollment: reject(),
        childAcademic: reject(),
        ...overrides,
    } as unknown as FakeAcademicApi & AcademicApi;
}
