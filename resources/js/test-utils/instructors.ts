import { type Mock, vi } from 'vitest';

import type {
    ApplicantInstructorApplication,
    DirectoryInstitute,
    InstructorApi,
    InstructorWorkspace,
    ReviewerInstructorApplication,
} from '@/api/instructors';

import { INSTITUTE_ID } from './institutes';

/** Valid ULIDs (Crockford alphabet) so router parameter patterns accept them. */
export const INSTRUCTOR_APPLICATION_ID = '01JABCDEFGHJKMNPQRSTVWXYZ5';

export const directoryInstitute: DirectoryInstitute = {
    id: INSTITUTE_ID,
    name: 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়',
    name_en: 'Rupnagar Government Primary School',
    type: 'government_primary',
    division: 'dhaka',
    district: 'dhaka',
    upazila: 'মিরপুর',
};

const SUMMARY = {
    id: INSTRUCTOR_APPLICATION_ID,
    origin: 'self_service' as const,
    version: 3,
    designation: 'সহকারী শিক্ষক',
    submission_count: 1,
    first_submitted_at: '2026-09-17T04:00:00Z',
    last_submitted_at: '2026-09-17T04:00:00Z',
    decided_at: null,
    withdrawn_at: null,
    created_at: '2026-09-17T04:00:00Z',
    updated_at: '2026-09-17T04:00:00Z',
    institute: { ...directoryInstitute, status: 'active' as const },
};

export function makeInstructorApplication(
    overrides: Partial<ApplicantInstructorApplication> = {},
): ApplicantInstructorApplication {
    return {
        ...SUMMARY,
        status: 'pending_institute_approval',
        applicant_message: null,
        declaration_accepted_at: '2026-09-17T04:00:00Z',
        paused: false,
        allowed_actions: { resubmit: false, withdraw: true },
        feedback: null,
        history: [],
        ...overrides,
    };
}

export function makeReviewerInstructorApplication(
    overrides: Partial<ReviewerInstructorApplication> = {},
): ReviewerInstructorApplication {
    return {
        ...SUMMARY,
        status: 'pending_institute_approval',
        applicant_message: 'আমি গণিত পড়াই।',
        declaration_accepted_at: '2026-09-17T04:00:00Z',
        applicant: {
            id: '01JABCDEFGHJKMNPQRSTVWXYZ2',
            display_name: 'নাসরিন আক্তার',
            account_status: 'active',
            identities: [{ type: 'phone', value: '+8801955555555', verified: false }],
        },
        existing_membership: null,
        allowed_actions: { request_information: true, approve: true, reject: true },
        own_application: false,
        restricted: false,
        history: [],
        ...overrides,
    };
}

export function makeWorkspace(overrides: Partial<InstructorWorkspace> = {}): InstructorWorkspace {
    return {
        institute: { ...directoryInstitute, status: 'active' },
        membership: {
            id: '01JABCDEFGHJKMNPQRSTVWXYZ3',
            status: 'active',
            roles: ['instructor'],
            activated_at: '2026-09-17T05:00:00Z',
            permissions: ['institute.instructor_workspace.view'],
        },
        profile: {
            display_name: 'নাসরিন আক্তার',
            account_status: 'active',
            identities: [{ type: 'phone', value: '+880 19•• •••• 55', verified: false }],
        },
        professional: { designation: 'সহকারী শিক্ষক' },
        approval: {
            application_id: INSTRUCTOR_APPLICATION_ID,
            origin: 'self_service',
            status: 'approved',
            decided_at: '2026-09-17T05:00:00Z',
            history: [],
        },
        ...overrides,
    };
}

export type FakeInstructorApi = { [Method in keyof InstructorApi]: Mock };

/** An InstructorApi whose methods are Vitest mocks; unset methods reject. */
export function fakeInstructorApi(
    overrides: Partial<Record<keyof InstructorApi, Mock>> = {},
): FakeInstructorApi & InstructorApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        searchDirectory: reject(),
        register: reject(),
        listApplications: reject(),
        apply: reject(),
        getApplication: reject(),
        resubmit: reject(),
        withdraw: reject(),
        reviewQueue: reject(),
        reviewApplication: reject(),
        requestInformation: reject(),
        approve: reject(),
        reject: reject(),
        createAccount: reject(),
        reissueTemporaryPassword: reject(),
        getWorkspace: reject(),
        ...overrides,
    } as unknown as FakeInstructorApi & InstructorApi;
}
