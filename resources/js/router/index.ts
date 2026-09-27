import { createRouter, createWebHistory, type Router, type RouterHistory, type RouteRecordRaw } from 'vue-router';

import { prefersReducedMotion } from '@/composables/useReducedMotion';
import { useAuthStore } from '@/stores/auth';
import { firstPlatformRoute } from '@/utils/platform';

import { instituteMeta, platformMeta, ULID } from './meta';

/** Fixed header height plus breathing room; matches the design's scroll-padding-top. */
const ANCHOR_OFFSET = 92;

/**
 * Route areas (router/areas/*.ts) each export their routes, so later slices
 * add pages without editing this file (D-144). Sorted by file path, so the
 * order never depends on how the bundler lists them.
 */
const areaModules = import.meta.glob<{ routes: RouteRecordRaw[] }>('./areas/*.ts', { eager: true });

function areaRoutes(): RouteRecordRaw[] {
    return Object.keys(areaModules)
        .sort()
        .flatMap((path) => areaModules[path]?.routes ?? []);
}

/**
 * Every page of the application. `hasRoute` tells /admin which pages this
 * build registers; by default it looks in the routes returned here.
 */
export function createRoutes(hasRoute?: (name: string) => boolean): RouteRecordRaw[] {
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
            meta: { audience: 'staff', metaKey: 'applications', requiresAuth: true },
        },
        {
            path: '/applications/new',
            name: 'application-new',
            component: () => import('@/pages/applications/ApplicationNewPage.vue'),
            meta: { audience: 'staff', metaKey: 'applications', requiresAuth: true },
        },
        {
            path: `/applications/:applicationId(${ULID})`,
            name: 'application',
            component: () => import('@/pages/applications/ApplicationDetailPage.vue'),
            meta: { audience: 'staff', metaKey: 'applications', requiresAuth: true },
        },
        {
            path: `/applications/:applicationId(${ULID})/edit`,
            name: 'application-edit',
            component: () => import('@/pages/applications/ApplicationEditPage.vue'),
            meta: { audience: 'staff', metaKey: 'applications', requiresAuth: true },
        },
        {
            // Sends platform staff to the first page they may open (D-143).
            path: '/admin',
            name: 'admin',
            component: { render: () => null },
            meta: { audience: 'staff', metaKey: 'adminPanel', requiresAuth: true, context: 'platform' },
            beforeEnter: () =>
                firstPlatformRoute(useAuthStore(), hasRoute ?? ((name) => routes.some((route) => route.name === name))),
        },
        {
            path: '/admin/applications',
            name: 'admin-applications',
            component: () => import('@/pages/admin/AdminApplicationsPage.vue'),
            meta: platformMeta('platform.institute_applications.view', 'adminPanel'),
        },
        {
            path: `/admin/applications/:applicationId(${ULID})`,
            name: 'admin-application',
            component: () => import('@/pages/admin/AdminApplicationPage.vue'),
            meta: platformMeta('platform.institute_applications.view', 'adminPanel'),
        },
        {
            path: '/admin/institutes',
            name: 'admin-institutes',
            component: () => import('@/pages/admin/AdminInstitutesPage.vue'),
            meta: platformMeta('platform.institutes.view', 'adminPanel'),
        },
        {
            path: `/admin/institutes/:instituteId(${ULID})`,
            name: 'admin-institute',
            component: () => import('@/pages/admin/AdminInstitutePage.vue'),
            meta: platformMeta('platform.institutes.view', 'adminPanel'),
        },
        {
            path: `/institute/:instituteId(${ULID})`,
            name: 'institute-overview',
            component: () => import('@/pages/institute/InstituteOverviewPage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.profile.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/memberships/:membershipId(${ULID})/permissions`,
            name: 'institute-member-permissions',
            component: () => import('@/pages/institute/InstituteMemberPermissionsPage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.instructor_permissions.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/members`,
            name: 'institute-members',
            component: () => import('@/pages/institute/InstituteMembersPage.vue'),
            meta: {
                audience: 'staff',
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
                audience: 'staff',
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
                audience: 'staff',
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
                audience: 'staff',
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
                audience: 'staff',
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
            meta: { audience: 'staff', metaKey: 'instructorApplications', requiresAuth: true },
        },
        {
            path: '/instructor/applications/new',
            name: 'instructor-application-new',
            component: () => import('@/pages/instructors/InstructorApplicationNewPage.vue'),
            meta: { audience: 'staff', metaKey: 'instructorApplications', requiresAuth: true },
        },
        {
            path: `/instructor/applications/:applicationId(${ULID})`,
            name: 'instructor-application',
            component: () => import('@/pages/instructors/InstructorApplicationDetailPage.vue'),
            meta: { audience: 'staff', metaKey: 'instructorApplications', requiresAuth: true },
        },
        {
            path: `/instructor/:instituteId(${ULID})`,
            name: 'instructor-workspace',
            component: () => import('@/pages/instructor/InstructorWorkspacePage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'instructorPanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.instructor_workspace.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/student-applications`,
            name: 'institute-student-applications',
            component: () => import('@/pages/institute/InstituteStudentApplicationsPage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.student_applications.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/student-applications/:applicationId(${ULID})`,
            name: 'institute-student-application',
            component: () => import('@/pages/institute/InstituteStudentApplicationPage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.student_applications.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/guardian-links`,
            name: 'institute-guardian-links',
            component: () => import('@/pages/institute/InstituteGuardianLinksPage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.guardian_links.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/students/new`,
            name: 'institute-student-new',
            component: () => import('@/pages/institute/InstituteStudentNewPage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.student_accounts.create',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/memberships/:membershipId(${ULID})/guardians/new`,
            name: 'institute-student-guardian-new',
            component: () => import('@/pages/institute/InstituteStudentGuardianNewPage.vue'),
            meta: {
                audience: 'staff',
                metaKey: 'institutePanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.guardian_accounts.create',
            },
        },
        {
            path: '/guardians/register',
            name: 'guardian-registration',
            component: () => import('@/pages/guardians/GuardianRegistrationPage.vue'),
            meta: {
                metaKey: 'guardianRegistration',
                guestOnly: true,
                authenticatedRedirect: 'guardian-enrolment-new',
            },
        },
        {
            // Reachable without the Guardian role or any child: invitations and applications are listed here.
            path: '/guardian',
            name: 'guardian',
            component: () => import('@/pages/guardian/GuardianDashboardPage.vue'),
            meta: { audience: 'learner', metaKey: 'guardianPanel', requiresAuth: true },
        },
        {
            path: '/guardian/enrolments/new',
            name: 'guardian-enrolment-new',
            component: () => import('@/pages/guardian/GuardianEnrolmentNewPage.vue'),
            meta: { audience: 'learner', metaKey: 'guardianPanel', requiresAuth: true },
        },
        {
            path: `/guardian/enrolments/:applicationId(${ULID})`,
            name: 'guardian-enrolment',
            component: () => import('@/pages/guardian/GuardianEnrolmentPage.vue'),
            meta: { audience: 'learner', metaKey: 'guardianPanel', requiresAuth: true },
        },
        {
            path: '/guardian/links/new',
            name: 'guardian-link-new',
            component: () => import('@/pages/guardian/GuardianLinkNewPage.vue'),
            meta: { audience: 'learner', metaKey: 'guardianPanel', requiresAuth: true },
        },
        {
            path: `/guardian/children/:studentId(${ULID})`,
            name: 'guardian-child',
            component: () => import('@/pages/guardian/GuardianChildPage.vue'),
            meta: { audience: 'learner', metaKey: 'guardianPanel', requiresAuth: true },
        },
        {
            path: `/student/:instituteId(${ULID})`,
            name: 'student-workspace',
            component: () => import('@/pages/student/StudentWorkspacePage.vue'),
            meta: {
                audience: 'learner',
                metaKey: 'studentPanel',
                requiresAuth: true,
                context: 'institute',
                permission: 'institute.student_workspace.view',
            },
        },
        {
            path: `/institute/:instituteId(${ULID})/academics`,
            name: 'institute-academics',
            component: () => import('@/pages/institute/AcademicSessionsPage.vue'),
            meta: instituteMeta('institute.academic_structure.view', 'institutePanel'),
        },
        {
            path: `/institute/:instituteId(${ULID})/academics/sessions/:sessionId(${ULID})`,
            name: 'institute-academic-session',
            component: () => import('@/pages/institute/AcademicSessionPage.vue'),
            meta: instituteMeta('institute.academic_structure.view', 'institutePanel'),
        },
        {
            path: `/institute/:instituteId(${ULID})/academics/classes/:sessionClassId(${ULID})`,
            name: 'institute-academic-class',
            component: () => import('@/pages/institute/AcademicClassPage.vue'),
            meta: instituteMeta('institute.academic_structure.view', 'institutePanel'),
        },
        {
            path: `/institute/:instituteId(${ULID})/academics/sections/:sectionId(${ULID})`,
            name: 'institute-academic-section',
            component: () => import('@/pages/institute/AcademicSectionPage.vue'),
            meta: instituteMeta('institute.enrollments.view', 'institutePanel'),
        },
        {
            path: `/institute/:instituteId(${ULID})/academics/enrollments/:enrollmentId(${ULID})`,
            name: 'institute-academic-enrollment',
            component: () => import('@/pages/institute/AcademicEnrollmentPage.vue'),
            meta: instituteMeta('institute.enrollments.view', 'institutePanel'),
        },
        {
            path: `/institute/:instituteId(${ULID})/academics/sessions/:sessionId(${ULID})/unenrolled`,
            name: 'institute-academic-unenrolled',
            component: () => import('@/pages/institute/AcademicUnenrolledPage.vue'),
            meta: instituteMeta('institute.enrollments.view', 'institutePanel'),
        },
        {
            path: `/institute/:instituteId(${ULID})/academics/sessions/:sessionId(${ULID})/assignments`,
            name: 'institute-academic-assignments',
            component: () => import('@/pages/institute/AcademicAssignmentsPage.vue'),
            meta: instituteMeta('institute.instructor_assignments.view', 'institutePanel'),
        },
        {
            path: `/instructor/:instituteId(${ULID})/classes`,
            name: 'instructor-classes',
            component: () => import('@/pages/instructor/InstructorClassesPage.vue'),
            meta: instituteMeta('institute.assigned_classes.view', 'instructorPanel'),
        },
        {
            path: `/instructor/:instituteId(${ULID})/classes/:assignmentId(${ULID})`,
            name: 'instructor-class-roster',
            component: () => import('@/pages/instructor/InstructorClassRosterPage.vue'),
            meta: instituteMeta('institute.assigned_classes.view', 'instructorPanel'),
        },
        ...areaRoutes(),
        {
            path: '/:pathMatch(.*)*',
            name: 'not-found',
            component: () => import('@/pages/NotFoundPage.vue'),
            meta: { metaKey: 'notFound' },
        },
    ];

    return routes;
}

export function createAppRouter(history: RouterHistory = createWebHistory()) {
    const router: Router = createRouter({
        history,
        routes: createRoutes((name) => router.hasRoute(name)),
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

    return router;
}
