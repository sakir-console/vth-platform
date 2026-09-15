import { type Mock, vi } from 'vitest';

import type { FeatureApi, MemberPermission, MemberPermissions, PlatformFeature } from '@/api/features';

export const MEMBERSHIP_ID = '01JABCDEFGHJKMNPQRSTVWXYZ6';
export const EMPTY_REVISION = '4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945';

export function makePlatformFeature(overrides: Partial<PlatformFeature> = {}): PlatformFeature {
    return {
        key: 'instructor_onboarding',
        enabled: true,
        default_enabled: true,
        version: 0,
        reason: null,
        changed_at: null,
        changed_by: null,
        permissions: ['institute.instructor_applications.view'],
        ...overrides,
    };
}

export function makeMemberPermission(overrides: Partial<MemberPermission> = {}): MemberPermission {
    return {
        key: 'institute.instructor_applications.view',
        feature: 'instructor_onboarding',
        feature_enabled: true,
        granted: false,
        effective: false,
        granted_at: null,
        granted_by: null,
        ...overrides,
    };
}

export function makeMemberPermissions(overrides: Partial<MemberPermissions> = {}): MemberPermissions {
    return {
        membership: {
            id: MEMBERSHIP_ID,
            status: 'active',
            roles: ['instructor'],
            activated_at: '2026-09-18T04:00:00Z',
            user: { id: '01JABCDEFGHJKMNPQRSTVWXYZ7', display_name: 'নাসরিন আক্তার' },
        },
        self: false,
        eligible: true,
        can_manage: true,
        revision: EMPTY_REVISION,
        permissions: [
            makeMemberPermission({ key: 'institute.profile.view', feature: null }),
            makeMemberPermission(),
            makeMemberPermission({ key: 'institute.instructor_applications.request_information' }),
        ],
        ...overrides,
    };
}

export type FakeFeatureApi = { [Method in keyof FeatureApi]: Mock };

/** A FeatureApi whose methods are Vitest mocks; unset methods reject. */
export function fakeFeatureApi(overrides: Partial<Record<keyof FeatureApi, Mock>> = {}): FakeFeatureApi & FeatureApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        platformFeatures: reject(),
        updateFeature: reject(),
        memberPermissions: reject(),
        updateMemberPermissions: reject(),
        ...overrides,
    } as unknown as FakeFeatureApi & FeatureApi;
}
