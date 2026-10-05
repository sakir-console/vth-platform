import type { ApiClient, DataResponse } from './client';
import { withCsrfRetry } from './csrf';
import type { InstituteMember } from './institutes';

export type FeatureKey =
    | 'instructor_onboarding'
    | 'student_onboarding'
    | 'guardian_links'
    | 'academics'
    | 'content_library'
    | 'learning'
    | 'class_insights'
    | 'assessments';

export const FEATURE_KEYS: readonly FeatureKey[] = [
    'instructor_onboarding',
    'student_onboarding',
    'guardian_links',
    'academics',
    'content_library',
    'learning',
    'class_insights',
    'assessments',
];

/** A feature setting as Global Admins see it; `version` is 0 before the first change. */
export interface PlatformFeature {
    key: FeatureKey;
    enabled: boolean;
    default_enabled: boolean;
    version: number;
    reason: string | null;
    changed_at: string | null;
    changed_by: { id: string; display_name: string | null } | null;
    permissions: string[];
}

export interface InstituteFeatureState {
    key: FeatureKey;
    enabled: boolean;
}

export interface MemberPermission {
    key: string;
    /** null for permissions that are never paused by a feature. */
    feature: FeatureKey | null;
    feature_enabled: boolean;
    granted: boolean;
    effective: boolean;
    granted_at: string | null;
    granted_by: { id: string; display_name: string | null } | null;
}

export interface MemberPermissions {
    membership: InstituteMember;
    self: boolean;
    eligible: boolean;
    can_manage: boolean;
    /** Pins the next save; any grant or revocation changes it. */
    revision: string;
    permissions: MemberPermission[];
}

/** Translation key segment for a permission key (dots separate translation paths). */
export function permissionSlug(key: string): string {
    return key
        .replace(/^institute\./, '')
        .split('.')
        .join('_');
}

/**
 * Global Admin feature settings and Institute Admin Instructor permissions.
 * Every response comes from server-side authorisation.
 */
export function createFeatureApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;

    return {
        platformFeatures: (instituteId: string) =>
            data(client.get<DataResponse<PlatformFeature[]>>(`admin/institutes/${instituteId}/features`)),
        updateFeature: (
            instituteId: string,
            feature: FeatureKey,
            enabled: boolean,
            version: number,
            reason: string | null,
        ) =>
            data(
                send(() =>
                    client.put<DataResponse<PlatformFeature[]>>(`admin/institutes/${instituteId}/features/${feature}`, {
                        body: { enabled, version, reason },
                    }),
                ),
            ),
        memberPermissions: (instituteId: string, membershipId: string, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<MemberPermissions>>(
                    `institutes/${instituteId}/memberships/${membershipId}/permissions`,
                    { signal },
                ),
            ),
        /** Sends only the permissions to change; unlisted grants stay as they are. */
        updateMemberPermissions: (
            instituteId: string,
            membershipId: string,
            revision: string,
            changes: Record<string, boolean>,
        ) =>
            data(
                send(() =>
                    client.patch<DataResponse<MemberPermissions>>(
                        `institutes/${instituteId}/memberships/${membershipId}/permissions`,
                        { body: { revision, changes } },
                    ),
                ),
            ),
    };
}

export type FeatureApi = ReturnType<typeof createFeatureApi>;
