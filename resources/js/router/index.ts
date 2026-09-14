import { createRouter, createWebHistory, type RouterHistory, type RouteRecordRaw } from 'vue-router';

import type { MetaKey } from '@/composables/useDocumentMeta';
import { prefersReducedMotion } from '@/composables/useReducedMotion';

declare module 'vue-router' {
    interface RouteMeta {
        /** Translation group for the document title, description and Open Graph tags. */
        metaKey?: MetaKey;
    }
}

/** Fixed header height plus breathing room; matches the design's scroll-padding-top. */
const ANCHOR_OFFSET = 92;

export interface AppRouterOptions {
    /** Register the login visual-fixture route (local and testing servers only). */
    visualFixtures?: boolean;
}

export function createRoutes({ visualFixtures = false }: AppRouterOptions = {}): RouteRecordRaw[] {
    const routes: RouteRecordRaw[] = [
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
            meta: { metaKey: 'login' },
        },
    ];

    if (visualFixtures) {
        routes.push({
            path: '/__visual/login/:state',
            name: 'visual-login',
            component: () => import('@/pages/auth/LoginFixturePage.vue'),
            props: true,
            meta: { metaKey: 'login' },
        });
    }

    routes.push({
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/pages/NotFoundPage.vue'),
        meta: { metaKey: 'notFound' },
    });

    return routes;
}

/** The server adds this marker only when APP_ENV is local or testing. */
export function visualFixturesEnabled(target: Document = document): boolean {
    return target.querySelector('meta[name="vth-visual-fixtures"]')?.getAttribute('content') === 'enabled';
}

export function createAppRouter(history: RouterHistory = createWebHistory(), options: AppRouterOptions = {}) {
    return createRouter({
        history,
        routes: createRoutes(options),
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
