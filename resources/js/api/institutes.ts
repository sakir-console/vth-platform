import type { ApiClient, DataResponse, QueryValue } from './client';
import { withCsrfRetry } from './csrf';
import type { InstituteFeatureState } from './features';

export type ApplicationStatus =
    'draft' | 'pending_global_approval' | 'more_information_required' | 'approved' | 'rejected' | 'withdrawn';

export type InstituteType =
    | 'government_primary'
    | 'non_government_primary'
    | 'kindergarten'
    | 'ebtedayee_madrasa'
    | 'secondary_with_primary'
    | 'ngo_school'
    | 'other';

export const INSTITUTE_TYPES: readonly InstituteType[] = [
    'government_primary',
    'non_government_primary',
    'kindergarten',
    'ebtedayee_madrasa',
    'secondary_with_primary',
    'ngo_school',
    'other',
];

export interface ApplicationFields {
    institute_name: string | null;
    institute_name_en: string | null;
    has_eiin: boolean | null;
    eiin: string | null;
    institute_type: InstituteType | null;
    address_line: string | null;
    division: string | null;
    district: string | null;
    upazila: string | null;
    union_name: string | null;
    contact_phone: string | null;
    contact_email: string | null;
    head_name: string | null;
    head_designation: string | null;
}

export type ApplicationFieldName = keyof ApplicationFields;

export const APPLICATION_FIELD_NAMES: readonly ApplicationFieldName[] = [
    'institute_name',
    'institute_name_en',
    'has_eiin',
    'eiin',
    'institute_type',
    'address_line',
    'division',
    'district',
    'upazila',
    'union_name',
    'contact_phone',
    'contact_email',
    'head_name',
    'head_designation',
];

export function emptyApplicationFields(): ApplicationFields {
    return {
        institute_name: null,
        institute_name_en: null,
        has_eiin: null,
        eiin: null,
        institute_type: null,
        address_line: null,
        division: null,
        district: null,
        upazila: null,
        union_name: null,
        contact_phone: null,
        contact_email: null,
        head_name: null,
        head_designation: null,
    };
}

export interface ApplicationSummary {
    id: string;
    status: ApplicationStatus;
    version: number;
    institute_name: string | null;
    institute_name_en: string | null;
    eiin: string | null;
    institute_type: InstituteType | null;
    division: string | null;
    district: string | null;
    submission_count: number;
    first_submitted_at: string | null;
    last_submitted_at: string | null;
    decided_at: string | null;
    withdrawn_at: string | null;
    created_at: string;
    updated_at: string;
    applicant?: { id: string; display_name: string | null };
}

export interface ApplicationHistoryEntry {
    id: string;
    from_status: ApplicationStatus | null;
    to_status: ApplicationStatus;
    actor_role: 'applicant' | 'global_admin' | 'institute_admin';
    note: string | null;
    created_at: string;
    internal_note?: string | null;
    actor?: { id: string; display_name: string | null };
}

export interface ApplicationDocument {
    id: string;
    original_name: string;
    extension: string;
    mime_type: string;
    size_bytes: number;
    scan_status: string;
    submitted_at: string | null;
    created_at: string;
    can_delete?: boolean;
    sha256?: string;
    removed_at?: string | null;
}

export interface DocumentLimits {
    max_documents: number;
    max_document_bytes: number;
}

type WithFields = ApplicationSummary & { fields: ApplicationFields & { eiin_verification: 'not_verified' } };

export interface ApplicantApplication extends WithFields {
    allowed_actions: { update: boolean; submit: boolean; withdraw: boolean; upload_documents: boolean };
    feedback: { status: ApplicationStatus; note: string; created_at: string } | null;
    history: ApplicationHistoryEntry[];
    documents: ApplicationDocument[];
    uploads_in_progress: number;
    limits: DocumentLimits;
    institute_id: string | null;
}

export interface ReviewerApplication extends WithFields {
    applicant: {
        id: string;
        display_name: string | null;
        account_status: string;
        identities: { type: 'phone' | 'email' | 'username'; value: string; verified: boolean }[];
    };
    allowed_actions: { request_information: boolean; approve: boolean; reject: boolean; download_documents: boolean };
    own_application: boolean;
    conflicts: { eiin_registered: boolean; other_open_applications: number };
    history: ApplicationHistoryEntry[];
    documents: ApplicationDocument[];
    uploads_in_progress: number;
    institute_id: string | null;
}

export interface InstituteAdminApplication extends WithFields {
    history: ApplicationHistoryEntry[];
    documents: ApplicationDocument[];
}

export interface Paginated<T> {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
}

export interface InstituteProfile {
    id: string;
    name: string;
    name_en: string | null;
    eiin: string | null;
    eiin_verification: 'not_verified';
    type: InstituteType;
    address: {
        address_line: string;
        division: string;
        district: string;
        upazila: string | null;
        union_name: string | null;
    };
    contact: { phone: string; email: string | null };
    head: { name: string; designation: string };
    status: 'active' | 'suspended' | 'inactive';
    approved_at: string | null;
    setup_completed_at: string | null;
    created_at: string;
}

export interface InstituteMember {
    id: string;
    status: 'active' | 'suspended' | 'revoked';
    roles: string[];
    activated_at: string | null;
    user: { id: string; display_name: string | null };
    /** Display hint for Institute Admins; the server re-checks every condition. */
    temporary_password_reissuable?: boolean;
    /** Student rows only, for viewers of guardian links: verified guardians at this institute. */
    verified_guardians?: number;
}

export interface InstituteAdminView extends InstituteProfile {
    membership: InstituteMember & { permissions: string[] };
    setup: { approved: boolean; profile_confirmed: boolean; complete: boolean };
    has_source_application: boolean;
    /** Whether each feature is on at this institute (set by VTH). */
    features: InstituteFeatureState[];
}

export interface PlatformInstitute extends InstituteProfile {
    source_application: { id: string; status: ApplicationStatus; decided_at: string | null } | null;
    memberships: InstituteMember[];
}

export type InstituteSummary = Pick<
    InstituteProfile,
    'id' | 'name' | 'name_en' | 'eiin' | 'type' | 'status' | 'approved_at' | 'setup_completed_at'
> & { division: string; district: string };

export interface RegistrationInput extends Partial<ApplicationFields> {
    display_name: string;
    phone: string | null;
    email: string | null;
    password: string;
    password_confirmation: string;
    locale: string;
}

export type ReviewQueueFilters = Record<string, QueryValue>;

/**
 * Institute registration, review and Institute Admin endpoints. Every
 * response comes from server-side authorisation; the client never sends an
 * institute or membership it is not already addressing by URL.
 */
export function createInstituteApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;

    return {
        // Applicant
        async register(input: RegistrationInput) {
            await client.ensureCsrfCookie();

            return data(
                send(() =>
                    client.post<DataResponse<{ application: ApplicantApplication; session_started: boolean }>>(
                        'institute-applications/registrations',
                        { body: input },
                    ),
                ),
            );
        },
        listApplications: (page = 1) =>
            client.get<Paginated<ApplicationSummary>>('institute-applications', { query: { page } }),
        createApplication: (input: Partial<ApplicationFields>) =>
            data(
                send(() => client.post<DataResponse<ApplicantApplication>>('institute-applications', { body: input })),
            ),
        getApplication: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<ApplicantApplication>>(`institute-applications/${id}`, { signal })),
        updateApplication: (id: string, version: number, input: Partial<ApplicationFields>) =>
            data(
                send(() =>
                    client.patch<DataResponse<ApplicantApplication>>(`institute-applications/${id}`, {
                        body: { ...input, version },
                    }),
                ),
            ),
        submitApplication: (id: string, version: number, responseNote: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<ApplicantApplication>>(`institute-applications/${id}/submit`, {
                        body: { version, declaration_accepted: true, response_note: responseNote },
                    }),
                ),
            ),
        withdrawApplication: (id: string, version: number, reason: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<ApplicantApplication>>(`institute-applications/${id}/withdraw`, {
                        body: { version, reason },
                    }),
                ),
            ),
        uploadDocument(id: string, file: File) {
            const form = new FormData();
            form.append('file', file);

            return data(
                send(() =>
                    client.post<DataResponse<ApplicationDocument>>(`institute-applications/${id}/documents`, {
                        body: form,
                    }),
                ),
            );
        },
        deleteDocument: (id: string, documentId: string) =>
            send(() => client.delete<null>(`institute-applications/${id}/documents/${documentId}`)),
        documentUrl: (id: string, documentId: string) =>
            `/api/v1/institute-applications/${id}/documents/${documentId}/download`,

        // Global Admin
        reviewQueue: (filters: ReviewQueueFilters, signal?: AbortSignal) =>
            client.get<Paginated<ApplicationSummary>>('admin/institute-applications', { query: filters, signal }),
        reviewApplication: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<ReviewerApplication>>(`admin/institute-applications/${id}`, { signal })),
        requestInformation: (id: string, version: number, message: string, internalNote: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<ReviewerApplication>>(
                        `admin/institute-applications/${id}/request-information`,
                        {
                            body: { version, message, internal_note: internalNote },
                        },
                    ),
                ),
            ),
        approve: (id: string, version: number, applicantNote: string | null, internalNote: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<{ application: ReviewerApplication; institute: InstituteProfile }>>(
                        `admin/institute-applications/${id}/approve`,
                        { body: { version, applicant_note: applicantNote, internal_note: internalNote } },
                    ),
                ),
            ),
        reject: (id: string, version: number, reason: string, internalNote: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<ReviewerApplication>>(`admin/institute-applications/${id}/reject`, {
                        body: { version, reason, internal_note: internalNote },
                    }),
                ),
            ),
        reviewerDocumentUrl: (id: string, documentId: string) =>
            `/api/v1/admin/institute-applications/${id}/documents/${documentId}/download`,
        listInstitutes: (filters: ReviewQueueFilters, signal?: AbortSignal) =>
            client.get<Paginated<InstituteSummary>>('admin/institutes', { query: filters, signal }),
        getPlatformInstitute: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<PlatformInstitute>>(`admin/institutes/${id}`, { signal })),

        // Institute Admin (the institute is part of the path and re-authorised by the server)
        getInstitute: (instituteId: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<InstituteAdminView>>(`institutes/${instituteId}`, { signal })),
        getMembers: (instituteId: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<InstituteMember[]>>(`institutes/${instituteId}/memberships`, { signal })),
        getInstituteApplication: (instituteId: string, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<InstituteAdminApplication>>(`institutes/${instituteId}/application`, {
                    signal,
                }),
            ),
        completeSetup: (instituteId: string) =>
            data(send(() => client.post<DataResponse<InstituteAdminView>>(`institutes/${instituteId}/setup/complete`))),
    };
}

export type InstituteApi = ReturnType<typeof createInstituteApi>;
