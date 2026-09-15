import type { Pinia } from 'pinia';
import type { RouteLocationRaw, Router } from 'vue-router';

import { useAuthStore } from '@/stores/auth';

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

/**
 * Guest-only and signed-in routes. The session is looked up only when such a
 * route is visited, so public pages never call the API or receive cookies.
 * These guards are for navigation only: every API request is authorised by
 * Laravel.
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
            return { name: 'login', query: { redirect: to.fullPath } };
        }

        if (to.meta.guestOnly && auth.status === 'authenticated') {
            return auth.mustChangePassword
                ? { name: 'account-password' }
                : (safeRedirect(to.query.redirect) ?? { name: 'account' });
        }

        if (to.meta.requiresAuth && auth.mustChangePassword && !to.meta.allowWhilePasswordChangeRequired) {
            return { name: 'account-password' };
        }

        return true;
    });
}
