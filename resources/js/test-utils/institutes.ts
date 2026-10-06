import { type Mock, vi } from 'vitest';

import type {
    ApplicantApplication,
    ApplicationFields,
    InstituteAdminView,
    InstituteApi,
    ReviewerApplication,
} from '@/api/institutes';

/** Valid ULIDs (Crockford alphabet) so router parameter patterns accept them. */
export const APPLICATION_ID = '01JABCDEFGHJKMNPQRSTVWXYZ0';
export const INSTITUTE_ID = '01JABCDEFGHJKMNPQRSTVWXYZ1';

export function makeFields(
    overrides: Partial<ApplicationFields> = {},
): ApplicationFields & { eiin_verification: 'not_verified' } {
    return {
        institute_name: 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়',
        institute_name_en: null,
        has_eiin: true,
        eiin: '012345',
        institute_type: 'government_primary',
        address_line: 'রূপনগর, মিরপুর',
        division: 'dhaka',
        district: 'dhaka',
        upazila: null,
        union_name: null,
        contact_phone: '+88029123456',
        contact_email: null,
        head_name: 'রহিমা খাতুন',
        head_designation: 'প্রধান শিক্ষক',
        eiin_verification: 'not_verified',
        ...overrides,
    };
}

const SUMMARY = {
    id: APPLICATION_ID,
    version: 3,
    institute_name: 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়',
    institute_name_en: null,
    eiin: '012345',
    institute_type: 'government_primary' as const,
    division: 'dhaka',
    district: 'dhaka',
    submission_count: 0,
    first_submitted_at: null,
    last_submitted_at: null,
    decided_at: null,
    withdrawn_at: null,
    created_at: '2026-09-16T04:00:00Z',
    updated_at: '2026-09-16T04:00:00Z',
};

export function makeApplication(overrides: Partial<ApplicantApplication> = {}): ApplicantApplication {
    return {
        ...SUMMARY,
        status: 'draft',
        fields: makeFields(),
        allowed_actions: { update: true, submit: true, withdraw: true, upload_documents: true },
        feedback: null,
        history: [],
        documents: [],
        uploads_in_progress: 0,
        limits: { max_documents: 5, max_document_bytes: 5 * 1024 * 1024 },
        institute_id: null,
        ...overrides,
    };
}

export function makeReviewerApplication(overrides: Partial<ReviewerApplication> = {}): ReviewerApplication {
    return {
        ...SUMMARY,
        status: 'pending_global_approval',
        submission_count: 1,
        fields: makeFields(),
        applicant: {
            id: '01JABCDEFGHJKMNPQRSTVWXYZ2',
            display_name: 'রহিমা খাতুন',
            account_status: 'active',
            identities: [{ type: 'phone', value: '+8801711223344', verified: false }],
        },
        allowed_actions: { request_information: true, approve: true, reject: true, download_documents: true },
        own_application: false,
        conflicts: { eiin_registered: false, other_open_applications: 0 },
        history: [],
        documents: [],
        uploads_in_progress: 0,
        institute_id: null,
        ...overrides,
    };
}

export function makeInstituteView(overrides: Partial<InstituteAdminView> = {}): InstituteAdminView {
    return {
        features: [
            { key: 'instructor_onboarding', enabled: true, never_enabled: false },
            { key: 'student_onboarding', enabled: true, never_enabled: false },
            { key: 'guardian_links', enabled: true, never_enabled: false },
        ],
        id: INSTITUTE_ID,
        name: 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়',
        name_en: 'Rupnagar Government Primary School',
        eiin: '012345',
        eiin_verification: 'not_verified',
        type: 'government_primary',
        address: {
            address_line: 'রূপনগর, মিরপুর',
            division: 'dhaka',
            district: 'dhaka',
            upazila: null,
            union_name: null,
        },
        contact: { phone: '+88029123456', email: null },
        head: { name: 'রহিমা খাতুন', designation: 'প্রধান শিক্ষক' },
        status: 'active',
        approved_at: '2026-09-16T05:00:00Z',
        setup_completed_at: null,
        created_at: '2026-09-16T05:00:00Z',
        membership: {
            id: '01JABCDEFGHJKMNPQRSTVWXYZ3',
            status: 'active',
            roles: ['institute_admin'],
            activated_at: '2026-09-16T05:00:00Z',
            user: { id: '01JABCDEFGHJKMNPQRSTVWXYZ2', display_name: 'রহিমা খাতুন' },
            permissions: [
                'institute.application_history.view',
                'institute.memberships.view',
                'institute.profile.view',
                'institute.setup.complete',
            ],
        },
        setup: { approved: true, profile_confirmed: false, complete: false },
        has_source_application: true,
        ...overrides,
    };
}

export type FakeInstituteApi = { [Method in keyof InstituteApi]: Mock };

/** An InstituteApi whose methods are Vitest mocks; unset methods reject. */
export function fakeInstituteApi(
    overrides: Partial<Record<keyof InstituteApi, Mock>> = {},
): FakeInstituteApi & InstituteApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        register: reject(),
        listApplications: reject(),
        createApplication: reject(),
        getApplication: reject(),
        updateApplication: reject(),
        submitApplication: reject(),
        withdrawApplication: reject(),
        uploadDocument: reject(),
        deleteDocument: reject(),
        documentUrl: vi.fn(
            (id: string, documentId: string) => `/api/v1/institute-applications/${id}/documents/${documentId}/download`,
        ),
        reviewQueue: reject(),
        reviewApplication: reject(),
        requestInformation: reject(),
        approve: reject(),
        reject: reject(),
        reviewerDocumentUrl: vi.fn(() => '/api/v1/admin/download'),
        listInstitutes: reject(),
        getPlatformInstitute: reject(),
        getInstitute: reject(),
        getMembers: reject(),
        getInstituteApplication: reject(),
        completeSetup: reject(),
        ...overrides,
    } as unknown as FakeInstituteApi & InstituteApi;
}
