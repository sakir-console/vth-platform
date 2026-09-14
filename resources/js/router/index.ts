import { createRouter, createWebHistory, type RouterHistory, type RouteRecordRaw } from 'vue-router';

declare module 'vue-router' {
    interface RouteMeta {
        /** i18n key used for the document title. */
        titleKey?: string;
    }
}

export const routes: RouteRecordRaw[] = [
    {
        // Temporary: replaced by the approved homepage in Phase 1B.
        path: '/',
        name: 'foundation',
        component: () => import('@/pages/FoundationPage.vue'),
        meta: { titleKey: 'foundation.title' },
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/pages/NotFoundPage.vue'),
        meta: { titleKey: 'notFound.title' },
    },
];

export function createAppRouter(history: RouterHistory = createWebHistory()) {
    return createRouter({
        history,
        routes,
        scrollBehavior(to, _from, savedPosition) {
            if (savedPosition) {
                return savedPosition;
            }

            return to.hash ? { el: to.hash } : { top: 0 };
        },
    });
}
