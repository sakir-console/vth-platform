import type { ApiClient, DataResponse, QueryValue } from './client';
import { withCsrfRetry } from './csrf';
import type { InstituteMember, Paginated } from './institutes';
import type { ContactIdentity, InstructorInstitute, TemporaryCredentials } from './instructors';

export type StudentApplicationStatus =
    'pending_institute_approval' | 'more_information_required' | 'approved' | 'rejected' | 'withdrawn';

export const STUDENT_APPLICATION_STATUSES: readonly StudentApplicationStatus[] = [
    'pending_institute_approval',
    'more_information_required',
    'approved',
    'rejected',
    'withdrawn',
];

export type GuardianRelationship = 'mother' | 'father' | 'other_guardian';

export const GUARDIAN_RELATIONSHIPS: readonly GuardianRelationship[] = ['mother', 'father', 'other_guardian'];

export type GuardianLinkStatus =
    | 'pending_verification'
    | 'pending_guardian_acceptance'
    | 'verified'
    | 'rejected'
    | 'declined'
    | 'withdrawn'
    | 'revoked';

export const GUARDIAN_LINK_STATUSES: readonly GuardianLinkStatus[] = [
    'pending_verification',
    'pending_guardian_acceptance',
    'verified',
    'rejected',
    'declined',
    'withdrawn',
    'revoked',
];

export type GuardianLinkOrigin = 'guardian_request' | 'student_application' | 'institute_admin';

/** Whether a student account has no password, an unused temporary one, or one that was chosen. */
export type CredentialsState = 'not_set' | 'temporary' | 'set';

export interface LinkInstitute {
    id: string;
    name: string;
    name_en: string | null;
}

export interface StudentHistoryEntry {
    id: string;
    from_status: StudentApplicationStatus | null;
    to_status: StudentApplicationStatus;
    actor_role: 'applicant' | 'institute_admin';
    note: string | null;
    created_at: string;
    internal_note?: string | null;
    actor?: { id: string; display_name: string | null };
}

export interface StudentApplicationSummary {
    id: string;
    status: StudentApplicationStatus;
    version: number;
    student_display_name: string;
    relationship: GuardianRelationship;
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

export interface StudentAccountSummary {
    id: string;
    display_name: string | null;
    username: string | null;
    credentials_state: CredentialsState;
}

export interface GuardianStudentApplication extends StudentApplicationSummary {
    applicant_message: string | null;
    declaration_accepted_at: string | null;
    paused: boolean;
    allowed_actions: { resubmit: boolean; withdraw: boolean; set_student_password: boolean };
    /** Present only while the applying guardian's link to the child is verified. */
    student: StudentAccountSummary | null;
    guardian_link: { id: string; status: GuardianLinkStatus } | null;
    feedback: { status: StudentApplicationStatus; note: string; created_at: string } | null;
    history: StudentHistoryEntry[];
}

export interface ReviewerStudentApplication extends Omit<StudentApplicationSummary, 'applicant'> {
    applicant_message: string | null;
    declaration_accepted_at: string | null;
    applicant: { id: string; display_name: string | null; account_status: string; identities: ContactIdentity[] };
    student: StudentAccountSummary | null;
    /** Warnings for the reviewer; a shared name is never a reason to refuse. */
    possible_duplicates: {
        same_name_applications: {
            id: string;
            status: StudentApplicationStatus;
            same_guardian: boolean;
            created_at: string;
        }[];
        same_name_students: number;
    };
    allowed_actions: { request_information: boolean; approve: boolean; reject: boolean };
    own_application: boolean;
    history: StudentHistoryEntry[];
}

/**
 * The signed-in guardian's own link. An invitation carries only the
 * institute and the relationship; child data appears once it is verified.
 */
export interface GuardianLink {
    id: string;
    status: GuardianLinkStatus;
    origin: GuardianLinkOrigin;
    relationship: GuardianRelationship;
    version: number;
    created_at: string;
    institute: LinkInstitute;
    paused: boolean;
    allowed_actions: { withdraw: boolean; accept: boolean; decline: boolean; revoke: boolean };
    requested_student_username?: string | null;
    is_primary?: boolean;
    verified_at?: string | null;
    decided_at?: string | null;
    revoked_at?: string | null;
    visible_reason?: string | null;
    student?: { id: string; display_name: string | null } | null;
    remaining_verified_guardians?: number;
}

export interface InstituteGuardianLink {
    id: string;
    status: GuardianLinkStatus;
    origin: GuardianLinkOrigin;
    relationship: GuardianRelationship;
    is_primary: boolean;
    version: number;
    requested_student_username: string | null;
    guardian: { id: string; display_name: string | null; account_status: string; identities: ContactIdentity[] };
    student: { id: string; display_name: string | null; username: string | null } | null;
    created_at: string;
    verified_at: string | null;
    guardian_accepted_at: string | null;
    decided_at: string | null;
    revoked_at: string | null;
    visible_reason: string | null;
    internal_note: string | null;
    own_link: boolean;
    allowed_actions: { verify: boolean; reject: boolean; revoke: boolean; make_primary: boolean };
}

export interface GuardianOverview {
    is_guardian: boolean;
    children: {
        link_id: string;
        student: { id: string; display_name: string | null };
        institute: LinkInstitute;
        relationship: GuardianRelationship;
        is_primary: boolean;
        usable: boolean;
    }[];
    invitations: GuardianLink[];
    link_requests: GuardianLink[];
    applications: StudentApplicationSummary[];
    limits: { max_open_student_applications: number; max_open_link_requests: number; max_verified_guardians: number };
}

export interface GuardianChild {
    student: {
        id: string;
        display_name: string | null;
        username: string | null;
        account_status: string;
        credentials_state: CredentialsState;
    };
    institute: InstructorInstitute;
    membership: { status: InstituteMember['status']; activated_at: string | null };
    link: {
        id: string;
        relationship: GuardianRelationship;
        is_primary: boolean;
        verified_at: string | null;
        version: number;
    };
    verified_guardians: number;
    is_last_verified_guardian: boolean;
}

/** A student member's verified guardians at the institute, for Institute Admins; mobile numbers are masked. */
export interface StudentGuardians {
    student: { id: string; display_name: string | null };
    guardians: {
        link_id: string;
        display_name: string | null;
        relationship: GuardianRelationship;
        is_primary: boolean;
        verified_at: string | null;
        phone: string | null;
    }[];
}

export interface StudentWorkspace {
    institute: InstructorInstitute;
    profile: { display_name: string | null; username: string | null; account_status: string };
    membership: {
        id: string;
        status: InstituteMember['status'];
        roles: string[];
        activated_at: string | null;
        permissions: string[];
    };
    guardians: { display_name: string | null; relationship: GuardianRelationship; is_primary: boolean }[];
}

export interface GuardianAccountResult {
    /** "created": a new account with a temporary password; "invited": an existing account that must accept. */
    state: 'created' | 'invited';
    link: InstituteGuardianLink;
    credentials: TemporaryCredentials | null;
}

export interface GuardianRegistrationInput {
    display_name: string;
    phone: string;
    email: string | null;
    password: string;
    password_confirmation: string;
    locale: string;
}

export interface StudentApplicationInput {
    requested_institute_id: string;
    student_display_name: string;
    relationship: GuardianRelationship;
    applicant_message: string | null;
    declaration_accepted: boolean;
    /** Generated once per form, so a repeated submission returns the same application. */
    submission_key: string;
}

export interface GuardianLinkInput {
    requested_institute_id: string;
    student_username: string;
    relationship: GuardianRelationship;
    declaration_accepted: boolean;
}

export interface GuardianAccountInput {
    display_name: string;
    phone: string | null;
    email: string | null;
    relationship: GuardianRelationship;
}

export interface StudentAccountInput {
    current_password: string;
    display_name: string;
    locale: string;
    guardian: GuardianAccountInput | null;
}

export type GuardianLinkResponse = 'withdraw' | 'accept' | 'decline' | 'revoke';

export type InstituteLinkDecision = 'verify' | 'reject' | 'revoke' | 'make-primary';

/**
 * Guardian registration, student applications, guardian links and children,
 * Institute Admin student onboarding, and the student workspace. Every
 * response comes from server-side authorisation; a child is returned only
 * through the signed-in guardian's verified link.
 */
export function createGuardianApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const post = <T>(path: string, body: unknown) =>
        data(send(() => client.post<DataResponse<T>>(path, { body: body as Record<string, unknown> })));

    return {
        // Guardian
        async register(input: GuardianRegistrationInput) {
            await client.ensureCsrfCookie();

            return post<{ session_started: boolean }>('guardian-accounts/registrations', input);
        },
        overview: () => data(client.get<DataResponse<GuardianOverview>>('guardian/overview')),
        apply: (input: StudentApplicationInput) => post<GuardianStudentApplication>('student-applications', input),
        getApplication: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<GuardianStudentApplication>>(`student-applications/${id}`, { signal })),
        resubmit: (id: string, version: number, responseNote: string, studentDisplayName: string) =>
            post<GuardianStudentApplication>(`student-applications/${id}/resubmit`, {
                version,
                response_note: responseNote,
                student_display_name: studentDisplayName,
                declaration_accepted: true,
            }),
        withdraw: (id: string, version: number, reason: string | null) =>
            post<GuardianStudentApplication>(`student-applications/${id}/withdraw`, { version, reason }),
        setStudentPassword: (id: string, currentPassword: string, password: string, confirmation: string) =>
            post<GuardianStudentApplication>(`student-applications/${id}/student-password`, {
                current_password: currentPassword,
                password,
                password_confirmation: confirmation,
            }),
        requestLink: (input: GuardianLinkInput) => post<GuardianLink>('guardian-links', input),
        respondToLink: (id: string, response: GuardianLinkResponse, version: number) =>
            post<GuardianLink>(`guardian-links/${id}/${response}`, { version }),
        getChild: (studentId: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<GuardianChild>>(`guardian/children/${studentId}`, { signal })),

        // Institute Admin
        applicationQueue: (instituteId: string, filters: Record<string, QueryValue>, signal?: AbortSignal) =>
            client.get<Paginated<StudentApplicationSummary>>(`institutes/${instituteId}/student-applications`, {
                query: filters,
                signal,
            }),
        reviewApplication: (instituteId: string, id: string, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<ReviewerStudentApplication>>(
                    `institutes/${instituteId}/student-applications/${id}`,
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
            post<ReviewerStudentApplication>(
                `institutes/${instituteId}/student-applications/${id}/request-information`,
                { version, message, internal_note: internalNote },
            ),
        approve: (
            instituteId: string,
            id: string,
            version: number,
            applicantNote: string | null,
            internalNote: string | null,
        ) =>
            post<ReviewerStudentApplication>(`institutes/${instituteId}/student-applications/${id}/approve`, {
                version,
                applicant_note: applicantNote,
                internal_note: internalNote,
            }),
        reject: (instituteId: string, id: string, version: number, reason: string, internalNote: string | null) =>
            post<ReviewerStudentApplication>(`institutes/${instituteId}/student-applications/${id}/reject`, {
                version,
                reason,
                internal_note: internalNote,
            }),
        linkQueue: (instituteId: string, filters: Record<string, QueryValue>, signal?: AbortSignal) =>
            client.get<Paginated<InstituteGuardianLink>>(`institutes/${instituteId}/guardian-links`, {
                query: filters,
                signal,
            }),
        decideLink: (
            instituteId: string,
            id: string,
            decision: InstituteLinkDecision,
            version: number,
            reason: string | null = null,
            internalNote: string | null = null,
        ) =>
            post<InstituteGuardianLink>(
                `institutes/${instituteId}/guardian-links/${id}/${decision}`,
                // A reason is required to reject or revoke and refused otherwise.
                decision === 'reject' || decision === 'revoke'
                    ? { version, reason, internal_note: internalNote }
                    : { version },
            ),
        createStudentAccount: (instituteId: string, input: StudentAccountInput) =>
            post<{
                membership: InstituteMember;
                username: string;
                credentials: TemporaryCredentials;
                guardian: GuardianAccountResult | null;
            }>(
                `institutes/${instituteId}/students`,
                input.guardian === null ? { ...input, guardian: undefined } : input,
            ),
        addGuardian: (
            instituteId: string,
            membershipId: string,
            currentPassword: string,
            locale: string,
            guardian: GuardianAccountInput,
        ) =>
            post<GuardianAccountResult>(`institutes/${instituteId}/memberships/${membershipId}/guardians`, {
                current_password: currentPassword,
                locale,
                guardian,
            }),
        studentGuardians: (instituteId: string, membershipId: string) =>
            data(
                client.get<DataResponse<StudentGuardians>>(
                    `institutes/${instituteId}/memberships/${membershipId}/guardians`,
                ),
            ),

        // Student
        getStudentWorkspace: (instituteId: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<StudentWorkspace>>(`institutes/${instituteId}/student-workspace`, { signal })),
    };
}

export type GuardianApi = ReturnType<typeof createGuardianApi>;
