import type { RouteRecordRaw } from 'vue-router';

import type { MetaKey } from '@/composables/useDocumentMeta';

declare module 'vue-router' {
    interface RouteMeta {
        /** Translation group for the document title, description and Open Graph tags. */
        metaKey?: MetaKey;
        /** Signed-in pages; guests are sent to /login. Navigation only: the API authorises every request. */
        requiresAuth?: boolean;
        /** Sign-in pages; signed-in accounts are sent to their account page. */
        guestOnly?: boolean;
        /** Where a signed-in account goes instead of a guest-only page. */
        authenticatedRedirect?: string;
        /** Reachable while the account must change its password. */
        allowWhilePasswordChangeRequired?: boolean;
        /** Context the page belongs to, taken from GET /api/v1/me. Navigation only. */
        context?: 'platform' | 'institute';
        /** Institute permission the page needs, from GET /api/v1/me. Navigation only. */
        permission?: string;
        /** Platform permission the page needs (any of them), from GET /api/v1/me. Navigation only. */
        platformPermission?: string | string[];
        /** Student and guardian pages sign in at /login, staff pages at /staff/login (used when signing out). */
        audience?: 'learner' | 'staff';
    }
}

/** Record identifiers are ULIDs; anything else is not found. */
export const ULID = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';

/** Platform staff pages under /admin, each behind any of its platform permissions. */
export function platformMeta(
    permission: string | string[],
    metaKey: 'adminPanel' | 'contentPanel',
): RouteRecordRaw['meta'] {
    return {
        audience: 'staff',
        metaKey,
        requiresAuth: true,
        context: 'platform',
        platformPermission: permission,
    };
}

/** Staff pages inside one institute, each behind its own institute permission. */
export function instituteMeta(
    permission: string,
    metaKey: 'institutePanel' | 'instructorPanel',
): RouteRecordRaw['meta'] {
    return {
        audience: 'staff',
        metaKey,
        requiresAuth: true,
        context: 'institute',
        permission,
    };
}
