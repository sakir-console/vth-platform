import { type Mock, vi } from 'vitest';

import type {
    GuardianApi,
    GuardianChild,
    GuardianLink,
    GuardianOverview,
    GuardianStudentApplication,
} from '@/api/guardians';

import { directoryInstitute } from './instructors';

/** Valid ULIDs (Crockford alphabet) so router parameter patterns accept them. */
export const STUDENT_APPLICATION_ID = '01JABCDEFGHJKMNPQRSTVWXYZ8';
export const STUDENT_ID = '01JABCDEFGHJKMNPQRSTVWXYZ9';
export const LINK_ID = '01JABCDEFGHJKMNPQRSTVWXYZA';

const INSTITUTE = { ...directoryInstitute, status: 'active' as const };

export function makeStudentApplication(
    overrides: Partial<GuardianStudentApplication> = {},
): GuardianStudentApplication {
    return {
        id: STUDENT_APPLICATION_ID,
        status: 'pending_institute_approval',
        version: 1,
        student_display_name: 'রাফি আহমেদ',
        relationship: 'mother',
        submission_count: 1,
        first_submitted_at: '2026-09-18T04:00:00Z',
        last_submitted_at: '2026-09-18T04:00:00Z',
        decided_at: null,
        withdrawn_at: null,
        created_at: '2026-09-18T04:00:00Z',
        updated_at: '2026-09-18T04:00:00Z',
        institute: INSTITUTE,
        applicant_message: null,
        declaration_accepted_at: '2026-09-18T04:00:00Z',
        paused: false,
        allowed_actions: { resubmit: false, withdraw: true, set_student_password: false },
        student: null,
        guardian_link: null,
        feedback: null,
        history: [],
        ...overrides,
    };
}

export function makeInvitation(overrides: Partial<GuardianLink> = {}): GuardianLink {
    return {
        id: LINK_ID,
        status: 'pending_guardian_acceptance',
        origin: 'institute_admin',
        relationship: 'father',
        version: 1,
        created_at: '2026-09-18T04:00:00Z',
        institute: { id: INSTITUTE.id, name: INSTITUTE.name, name_en: INSTITUTE.name_en },
        paused: false,
        allowed_actions: { withdraw: false, accept: true, decline: true, revoke: false },
        ...overrides,
    };
}

export function makeOverview(overrides: Partial<GuardianOverview> = {}): GuardianOverview {
    return {
        is_guardian: true,
        children: [],
        invitations: [],
        link_requests: [],
        applications: [],
        limits: { max_open_student_applications: 5, max_open_link_requests: 5, max_verified_guardians: 4 },
        ...overrides,
    };
}

export function makeChild(overrides: Partial<GuardianChild> = {}): GuardianChild {
    return {
        student: {
            id: STUDENT_ID,
            display_name: 'রাফি আহমেদ',
            username: 'sab2c3d4',
            account_status: 'active',
            credentials_state: 'set',
        },
        institute: INSTITUTE,
        membership: { status: 'active', activated_at: '2026-09-18T05:00:00Z' },
        link: {
            id: LINK_ID,
            relationship: 'mother',
            is_primary: true,
            verified_at: '2026-09-18T05:00:00Z',
            version: 2,
        },
        verified_guardians: 1,
        is_last_verified_guardian: true,
        ...overrides,
    };
}

export type FakeGuardianApi = { [Method in keyof GuardianApi]: Mock };

/** A GuardianApi whose methods are Vitest mocks; unset methods reject. */
export function fakeGuardianApi(
    overrides: Partial<Record<keyof GuardianApi, Mock>> = {},
): FakeGuardianApi & GuardianApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        register: reject(),
        overview: reject(),
        apply: reject(),
        getApplication: reject(),
        resubmit: reject(),
        withdraw: reject(),
        setStudentPassword: reject(),
        requestLink: reject(),
        respondToLink: reject(),
        getChild: reject(),
        applicationQueue: reject(),
        reviewApplication: reject(),
        requestInformation: reject(),
        approve: reject(),
        reject: reject(),
        linkQueue: reject(),
        decideLink: reject(),
        createStudentAccount: reject(),
        addGuardian: reject(),
        studentGuardians: reject(),
        getStudentWorkspace: reject(),
        ...overrides,
    } as unknown as FakeGuardianApi & GuardianApi;
}
