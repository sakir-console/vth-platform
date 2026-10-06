import type { Pinia } from 'pinia';
import type { RouteLocationNormalized, RouteLocationRaw, Router } from 'vue-router';

import { featureOfPermission } from '@/api/features';
import { type AccessDenial, useAuthStore } from '@/stores/auth';

const SIGN_IN_PATHS = ['/login', '/staff/login'];

/** Only same-site paths are followed after sign-in, never another origin or a sign-in page. */
export function safeRedirect(value: unknown): string | null {
    const candidate = Array.isArray(value) ? value[0] : value;

    if (typeof candidate !== 'string' || !candidate.startsWith('/') || candidate.startsWith('//')) {
        return null;
    }

    if (
        candidate.includes('\\') ||
        SIGN_IN_PATHS.some((path) => candidate === path || candidate.startsWith(`${path}?`))
    ) {
        return null;
    }

    return candidate;
}

type AuthStore = ReturnType<typeof useAuthStore>;

function hasContext(auth: AuthStore, to: RouteLocationNormalized): boolean {
    if (to.meta.context === 'platform') {
        return to.meta.platformPermission !== undefined
            ? auth.hasPlatformPermission(to.meta.platformPermission)
            : auth.hasPlatformContext;
    }

    if (to.meta.context === 'institute') {
        const instituteId = String(to.params.instituteId ?? '');

        return to.meta.permission
            ? auth.hasInstitutePermission(instituteId, to.meta.permission)
            : auth.hasInstituteContext(instituteId);
    }

    return true;
}

/**
 * Why a page was refused, from the account's current /me only. A reason is
 * given only when /me confirms it; otherwise (for example an institute the
 * account has no membership of) the reason is unknown, which reveals nothing.
 */
export function denialFor(auth: AuthStore, to: RouteLocationNormalized): AccessDenial {
    if (to.meta.context === 'platform') {
        return { reason: 'permission_denied' };
    }

    if (to.meta.context !== 'institute') {
        return { reason: 'unknown' };
    }

    const instituteId = String(to.params.instituteId ?? '').toLowerCase();
    const membership = (auth.user?.memberships ?? []).find(
        (candidate) => candidate.institute.id.toLowerCase() === instituteId,
    );

    if (membership !== undefined && !membership.usable) {
        return { reason: 'membership_inactive' };
    }

    const context = auth.instituteContexts.find((candidate) => candidate.institute_id.toLowerCase() === instituteId);

    if (context === undefined || to.meta.permission === undefined) {
        return { reason: 'unknown' };
    }

    if ((context.paused_permissions ?? []).includes(to.meta.permission)) {
        // The page's own permission names the feature that pauses it, whatever other features are off.
        const feature = featureOfPermission(to.meta.permission);

        return {
            reason: 'feature_disabled',
            feature: feature !== null && (context.disabled_features ?? []).includes(feature) ? feature : null,
        };
    }

    return { reason: 'permission_denied' };
}

/** Student and guardian pages send guests to /login; other panels to staff sign-in. */
function guestSignIn(to: RouteLocationNormalized): 'login' | 'staff-login' {
    return to.meta.audience !== 'learner' && to.meta.context ? 'staff-login' : 'login';
}

/**
 * Guest-only and signed-in routes. The session is looked up only when such a
 * route is visited, so public pages never call the API or receive cookies.
 * These guards are for navigation only: every API request is authorised by
 * Laravel, including the institute in a panel URL.
 */
export function installAuthGuards(router: Router, pinia?: Pinia): void {
    router.beforeEach(async (to): Promise<boolean | RouteLocationRaw> => {
        if (!to.meta.requiresAuth && !to.meta.guestOnly) {
            return true;
        }

        const auth = useAuthStore(pinia);

        try {
            await auth.bootstrap();
        } catch {
            return to.meta.requiresAuth ? { name: 'login', query: { redirect: to.fullPath } } : true;
        }

        if (to.meta.requiresAuth && auth.status !== 'authenticated') {
            return { name: guestSignIn(to), query: { redirect: to.fullPath } };
        }

        if (to.meta.guestOnly && auth.status === 'authenticated') {
            if (auth.mustChangePassword) {
                return { name: 'account-password' };
            }

            return to.meta.authenticatedRedirect
                ? { name: to.meta.authenticatedRedirect }
                : (safeRedirect(to.query.redirect) ?? { name: 'account' });
        }

        if (to.meta.requiresAuth && auth.mustChangePassword && !to.meta.allowWhilePasswordChangeRequired) {
            return { name: 'account-password' };
        }

        if (to.meta.requiresAuth && !hasContext(auth, to)) {
            // Access may have changed since /me was read (an approval, a paused feature, a removed permission).
            await auth.bootstrap(true).catch(() => undefined);

            if (!hasContext(auth, to)) {
                // The account page has no context requirement, so this can never redirect in a loop.
                auth.denyAccess(denialFor(auth, to));

                return { name: 'account' };
            }
        }

        return true;
    });
}
