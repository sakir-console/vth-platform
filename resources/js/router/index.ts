import { createRouter, createWebHistory, type RouterHistory, type RouteRecordRaw } from 'vue-router';

import type { MetaKey } from '@/composables/useDocumentMeta';
import { prefersReducedMotion } from '@/composables/useReducedMotion';

declare module 'vue-router' {
    interface RouteMeta {
        /** Translation group for the document title, description and Open Graph tags. */
        metaKey?: MetaKey;
        /** Signed-in pages; guests are sent to /login. Navigation only: the API authorises every request. */
        requiresAuth?: boolean;
        /** Sign-in pages; signed-in accounts are sent to their account page. */
        guestOnly?: boolean;
        /** Reachable while the account must change its password. */
        allowWhilePasswordChangeRequired?: boolean;
    }
}

/** Fixed header height plus breathing room; matches the design's scroll-padding-top. */
const ANCHOR_OFFSET = 92;

export function createRoutes(): RouteRecordRaw[] {
    return [
        {
            path: '/',
            name: 'home',
            component: () => import('@/pages/HomePage.vue'),
            meta: { metaKey: 'home' },
        },
        {
            path: '/login',
            name: 'login',
            component: () => import('@/pages/auth/LoginPage.vue'),
            meta: { metaKey: 'login', guestOnly: true },
        },
        {
            path: '/staff/login',
            name: 'staff-login',
            component: () => import('@/pages/auth/StaffLoginPage.vue'),
            meta: { metaKey: 'staffLogin', guestOnly: true },
        },
        {
            path: '/account',
            name: 'account',
            component: () => import('@/pages/account/AccountPage.vue'),
            meta: { metaKey: 'account', requiresAuth: true },
        },
        {
            path: '/account/password',
            name: 'account-password',
            component: () => import('@/pages/account/ChangePasswordPage.vue'),
            meta: { metaKey: 'accountPassword', requiresAuth: true, allowWhilePasswordChangeRequired: true },
        },
        {
            path: '/:pathMatch(.*)*',
            name: 'not-found',
            component: () => import('@/pages/NotFoundPage.vue'),
            meta: { metaKey: 'notFound' },
        },
    ];
}

export function createAppRouter(history: RouterHistory = createWebHistory()) {
    return createRouter({
        history,
        routes: createRoutes(),
        scrollBehavior(to, from, savedPosition) {
            if (savedPosition) {
                return savedPosition;
            }

            if (to.hash) {
                return { el: to.hash, top: ANCHOR_OFFSET, behavior: prefersReducedMotion() ? 'auto' : 'smooth' };
            }

            return to.path === from.path ? false : { top: 0 };
        },
    });
}
