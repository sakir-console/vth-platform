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
        /** Where a signed-in account goes instead of a guest-only page. */
        authenticatedRedirect?: string;
        /** Reachable while the account must change its password. */
        allowWhilePasswordChangeRequired?: boolean;
        /** Context the page belongs to, taken from GET /api/v1/me. Navigation only. */
        context?: 'platform' | 'institute';
        /** Institute permission the page needs, from GET /api/v1/me. Navigation only. */
        permission?: string;
    }
}

/** Fixed header height plus breathing room; matches the design's scroll-padding-top. */
const ANCHOR_OFFSET = 92;

/** Record identifiers are ULIDs; anything else is not found. */
const ULID = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';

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
            path: '/institutes/register',
            name: 'institute-registration',
            component: () => import('@/pages/institutes/InstituteRegistrationPage.vue'),
            meta: { metaKey: 'instituteRegistration', guestOnly: true, authenticatedRedirect: 'application-new' },
        },
        {
            path: '/applications',
            name: 'applications',
            component: () => import('@/pages/applications/ApplicationListPage.vue'),
            meta: { metaKey: 'applications', requiresAuth: true },
        },
        {
            path: '/applications/new',
            name: 'application-new',
            component: () => import('@/pages/applications/ApplicationNewPage.vue'),
            meta: { metaKey: 'applications', requiresAuth: true },
        },
        {
            path: `/applications/:applicationId(${ULID})`,
            name: 'application',
            component: () => import('@/pages/applications/ApplicationDetailPage.vue'),
            meta: { metaKey: 'applications', requiresAuth: true },
        },
        {
            path: `/applications/:applicationId(${ULID})/edit`,
            name: 'application-edit',
            component: () => import('@/pages/applications/ApplicationEditPage.vue'),
            meta: { metaKey: 'applications', requiresAuth: true },
        },
        {
            path: '/admin',
            name: 'admin',
            redirect: { name: 'admin-applications' },
        },
        {
            path: '/admin/applications',
            name: 'admin-applications',
            component: () => import('@/pages/admin/AdminApplicationsPage.vue'),
            meta: { metaKey: 'adminPanel', requiresAuth: true, context: 'platform' },
        },
        {
            path: `/admin/applications/:applicationId(${ULID})`,
            name: 'admin-application',
            component: () => import('@/pages/admin/AdminApplicationPage.vue'),
            meta: { metaKey: 'adminPanel', requiresAuth: true, context: 'platform' },
        },
        {
            path: '/admin/institutes',
            name: 'admin-institutes',
            component: () => import('@/pages/admin/AdminInstitutesPage.vue'),
            meta: { metaKey: 'adminPanel', requiresAuth: true, context: 'platform' },
        },
        {
            path: `/admin/institutes/:instituteId(${ULID})`,
            name: 'admin-institute',
            component: () => import('@/pages/admin/AdminInstitutePage.vue'),
            meta: { metaKey: 'adminPanel', requiresAuth: true, context: 'platform' },
        },
        {
            path: `/institute/:instituteId(${ULID})`,
            name: 'institute-overview',
            component: () => import('@/pages/institute/InstituteOverviewPage.vue'),
            meta: { metaKey: 'institutePanel', requiresAuth: true, context: 'institute' },
        },
        {
            path: `/institute/:instituteId(${ULID})/members`,
            name: 'institute-members',
            component: () => import('@/pages/institute/InstituteMembersPage.vue'),
            meta: {
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.memberships.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/application`,
            name: 'institute-application',
            component: () => import('@/pages/institute/InstituteApplicationPage.vue'),
            meta: {
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.application_history.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/instructor-applications`,
            name: 'institute-instructor-applications',
            component: () => import('@/pages/institute/InstituteInstructorApplicationsPage.vue'),
            meta: {
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.instructor_applications.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/instructor-applications/:applicationId(${ULID})`,
            name: 'institute-instructor-application',
            component: () => import('@/pages/institute/InstituteInstructorApplicationPage.vue'),
            meta: {
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.instructor_applications.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/instructors/new`,
            name: 'institute-instructor-new',
            component: () => import('@/pages/institute/InstituteInstructorNewPage.vue'),
            meta: {
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.instructor_accounts.create',
            },
        },
        {
            path: '/instructors/register',
            name: 'instructor-registration',
            component: () => import('@/pages/instructors/InstructorRegistrationPage.vue'),
            meta: {
                metaKey: 'instructorRegistration',
                guestOnly: true,
                authenticatedRedirect: 'instructor-application-new',
            },
        },
        {
            path: '/instructor/applications',
            name: 'instructor-applications',
            component: () => import('@/pages/instructors/InstructorApplicationListPage.vue'),
            meta: { metaKey: 'instructorApplications', requiresAuth: true },
        },
        {
            path: '/instructor/applications/new',
            name: 'instructor-application-new',
            component: () => import('@/pages/instructors/InstructorApplicationNewPage.vue'),
            meta: { metaKey: 'instructorApplications', requiresAuth: true },
        },
        {
            path: `/instructor/applications/:applicationId(${ULID})`,
            name: 'instructor-application',
            component: () => import('@/pages/instructors/InstructorApplicationDetailPage.vue'),
            meta: { metaKey: 'instructorApplications', requiresAuth: true },
        },
        {
            path: `/instructor/:instituteId(${ULID})`,
            name: 'instructor-workspace',
            component: () => import('@/pages/instructor/InstructorWorkspacePage.vue'),
            meta: {
                metaKey: 'instructorPanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.instructor_workspace.view',
            },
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
