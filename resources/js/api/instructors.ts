import type { ApiClient, DataResponse, QueryValue } from './client';
import { withCsrfRetry } from './csrf';
import type { InstituteMember, InstituteType, Paginated } from './institutes';

export type InstructorApplicationStatus =
    'pending_institute_approval' | 'more_information_required' | 'approved' | 'rejected' | 'withdrawn';

export const INSTRUCTOR_APPLICATION_STATUSES: readonly InstructorApplicationStatus[] = [
    'pending_institute_approval',
    'more_information_required',
    'approved',
    'rejected',
    'withdrawn',
];

export type InstructorApplicationOrigin = 'self_service' | 'institute_admin';

/** Public directory entry: no EIIN, contact details or people. */
export interface DirectoryInstitute {
    id: string;
    name: string;
    name_en: string | null;
    type: InstituteType;
    division: string;
    district: string;
    upazila: string | null;
}

export interface InstructorInstitute extends DirectoryInstitute {
    status: 'active' | 'suspended' | 'inactive';
}

export interface ContactIdentity {
    type: 'phone' | 'email' | 'username';
    /** Masked everywhere except the reviewer detail of an application. */
    value: string;
    verified: boolean;
}

export interface InstructorHistoryEntry {
    id: string;
    from_status: InstructorApplicationStatus | null;
    to_status: InstructorApplicationStatus;
    actor_role: 'applicant' | 'institute_admin';
    note: string | null;
    created_at: string;
    internal_note?: string | null;
    actor?: { id: string; display_name: string | null };
}

export interface InstructorApplicationSummary {
    id: string;
    status: InstructorApplicationStatus;
    origin: InstructorApplicationOrigin;
    version: number;
    designation: string | null;
    submission_count: number;
    first_submitted_at: string | null;
    last_submitted_at: string | null;
    decided_at: string | null;
    withdrawn_at: string | null;
    created_at: string;
    updated_at: string;
    institute: InstructorInstitute;
    /** Reviewer lists only, with masked contact details. */
    applicant?: { id: string; display_name: string | null; identities: ContactIdentity[] };
}

/** Which feature the directory search is for: instructor applications, enrolment or guardian link requests. */
export type DirectoryPurpose = 'instructor' | 'student' | 'guardian_link';

export interface ApplicantInstructorApplication extends InstructorApplicationSummary {
    applicant_message: string | null;
    declaration_accepted_at: string | null;
    /** The institute has turned off instructor onboarding: resubmission waits; withdrawal stays available. */
    paused: boolean;
    allowed_actions: { resubmit: boolean; withdraw: boolean };
    feedback: { status: InstructorApplicationStatus; note: string; created_at: string } | null;
    history: InstructorHistoryEntry[];
}

export interface ReviewerInstructorApplication extends Omit<InstructorApplicationSummary, 'applicant'> {
    applicant_message: string | null;
    declaration_accepted_at: string | null;
    /** Delegated reviewers get masked identities and no account status. */
    applicant: { id: string; display_name: string | null; account_status?: string; identities: ContactIdentity[] };
    existing_membership: { status: InstituteMember['status']; roles: string[] } | null;
    allowed_actions: { request_information: boolean; approve: boolean; reject: boolean };
    own_application: boolean;
    /** True for reviewers without decision authority: no internal notes, full contacts or roster data. */
    restricted: boolean;
    history: InstructorHistoryEntry[];
}

export interface InstructorWorkspace {
    institute: InstructorInstitute;
    membership: {
        id: string;
        status: InstituteMember['status'];
        roles: string[];
        activated_at: string | null;
        permissions: string[];
    };
    profile: { display_name: string | null; account_status: string; identities: ContactIdentity[] };
    professional: { designation: string | null };
    approval: {
        application_id: string;
        origin: InstructorApplicationOrigin;
        status: InstructorApplicationStatus;
        decided_at: string | null;
        history: InstructorHistoryEntry[];
    } | null;
}

/** Shown once; never stored by the client. */
export interface TemporaryCredentials {
    temporary_password: string;
    expires_at: string;
}

export interface InstructorApplicationDraft {
    institute: DirectoryInstitute | null;
    designation: string;
    applicant_message: string;
    declaration: boolean;
}

export interface InstructorApplicationInput {
    requested_institute_id: string;
    designation: string | null;
    applicant_message: string | null;
    declaration_accepted: boolean;
}

export interface InstructorRegistrationInput extends InstructorApplicationInput {
    display_name: string;
    phone: string | null;
    email: string | null;
    password: string;
    password_confirmation: string;
    locale: string;
}

export interface InstructorAccountInput {
    current_password: string;
    display_name: string;
    phone: string | null;
    email: string | null;
    designation: string | null;
    locale: string;
}

/**
 * Instructor applications, the institute directory, Institute Admin review
 * and instructor accounts, and the instructor workspace. Institutes are only
 * addressed by URL; every response comes from server-side authorisation.
 */
export function createInstructorApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;

    return {
        // Applicant
        searchDirectory: (q: string, purpose: DirectoryPurpose = 'instructor') =>
            data(client.get<DataResponse<DirectoryInstitute[]>>('institute-directory', { query: { q, purpose } })),
        async register(input: InstructorRegistrationInput) {
            await client.ensureCsrfCookie();

            return data(
                send(() =>
                    client.post<
                        DataResponse<{ application: ApplicantInstructorApplication; session_started: boolean }>
                    >('instructor-applications/registrations', { body: input }),
                ),
            );
        },
        listApplications: (page = 1) =>
            client.get<Paginated<InstructorApplicationSummary>>('instructor-applications', { query: { page } }),
        apply: (input: InstructorApplicationInput) =>
            data(
                send(() =>
                    client.post<DataResponse<ApplicantInstructorApplication>>('instructor-applications', {
                        body: input,
                    }),
                ),
            ),
        getApplication: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<ApplicantInstructorApplication>>(`instructor-applications/${id}`, { signal })),
        resubmit: (id: string, version: number, responseNote: string, designation: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<ApplicantInstructorApplication>>(
                        `instructor-applications/${id}/resubmit`,
                        {
                            body: { version, response_note: responseNote, designation, declaration_accepted: true },
                        },
                    ),
                ),
            ),
        withdraw: (id: string, version: number, reason: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<ApplicantInstructorApplication>>(
                        `instructor-applications/${id}/withdraw`,
                        {
                            body: { version, reason },
                        },
                    ),
                ),
            ),

        // Institute Admin
        reviewQueue: (instituteId: string, filters: Record<string, QueryValue>, signal?: AbortSignal) =>
            client.get<Paginated<InstructorApplicationSummary>>(`institutes/${instituteId}/instructor-applications`, {
                query: filters,
                signal,
            }),
        reviewApplication: (instituteId: string, id: string, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<ReviewerInstructorApplication>>(
                    `institutes/${instituteId}/instructor-applications/${id}`,
                    { signal },
                ),
            ),
        requestInformation: (
            instituteId: string,
            id: string,
            version: number,
            message: string,
            internalNote: string | null,
        ) =>
            data(
                send(() =>
                    client.post<DataResponse<ReviewerInstructorApplication>>(
                        `institutes/${instituteId}/instructor-applications/${id}/request-information`,
                        { body: { version, message, internal_note: internalNote } },
                    ),
                ),
            ),
        approve: (
            instituteId: string,
            id: string,
            version: number,
            applicantNote: string | null,
            internalNote: string | null,
        ) =>
            data(
                send(() =>
                    client.post<DataResponse<ReviewerInstructorApplication>>(
                        `institutes/${instituteId}/instructor-applications/${id}/approve`,
                        { body: { version, applicant_note: applicantNote, internal_note: internalNote } },
                    ),
                ),
            ),
        reject: (instituteId: string, id: string, version: number, reason: string, internalNote: string | null) =>
            data(
                send(() =>
                    client.post<DataResponse<ReviewerInstructorApplication>>(
                        `institutes/${instituteId}/instructor-applications/${id}/reject`,
                        { body: { version, reason, internal_note: internalNote } },
                    ),
                ),
            ),
        createAccount: (instituteId: string, input: InstructorAccountInput) =>
            data(
                send(() =>
                    client.post<
                        DataResponse<{
                            membership: InstituteMember;
                            application: ReviewerInstructorApplication;
                            credentials: TemporaryCredentials;
                        }>
                    >(`institutes/${instituteId}/instructors`, { body: input }),
                ),
            ),
        reissueTemporaryPassword: (instituteId: string, membershipId: string, currentPassword: string) =>
            data(
                send(() =>
                    client.post<DataResponse<{ credentials: TemporaryCredentials }>>(
                        `institutes/${instituteId}/memberships/${membershipId}/temporary-password`,
                        { body: { current_password: currentPassword } },
                    ),
                ),
            ),

        // Instructor
        getWorkspace: (instituteId: string, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<InstructorWorkspace>>(`institutes/${instituteId}/instructor-workspace`, {
                    signal,
                }),
            ),
    };
}

export type InstructorApi = ReturnType<typeof createInstructorApi>;
