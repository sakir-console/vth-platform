import type { RouteLocationRaw } from 'vue-router';

import type { useAuthStore } from '@/stores/auth';

type AuthStore = Pick<ReturnType<typeof useAuthStore>, 'hasPlatformPermission' | 'denyAccess'>;

/** The platform pages /admin may open, in order, each with the permissions (any of) it needs. */
export const PLATFORM_LANDING: readonly { name: string; permission: string | string[] }[] = [
    { name: 'admin-applications', permission: 'platform.institute_applications.view' },
    { name: 'admin-review', permission: ['platform.curriculum.review', 'platform.content.review'] },
    { name: 'admin-curricula', permission: 'platform.curriculum.view' },
    { name: 'admin-contents', permission: 'platform.content.view' },
    { name: 'admin-content-staff', permission: 'platform.content_staff.view' },
    { name: 'admin-institutes', permission: 'platform.institutes.view' },
];

/**
 * Where /admin goes: the first page this build registers and the account may
 * open (D-143). Without one, the account page explains the refusal. Navigation
 * only; the API authorises every request.
 */
export function firstPlatformRoute(auth: AuthStore, hasRoute: (name: string) => boolean): RouteLocationRaw {
    const target = PLATFORM_LANDING.find(
        (candidate) => hasRoute(candidate.name) && auth.hasPlatformPermission(candidate.permission),
    );

    if (target !== undefined) {
        return { name: target.name };
    }

    auth.denyAccess({ reason: 'permission_denied' });

    return { name: 'account' };
}
