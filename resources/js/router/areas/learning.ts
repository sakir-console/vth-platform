import type { RouteRecordRaw } from 'vue-router';

import { ULID } from '../meta';

/**
 * The student's learning pages (Phase 4, §10.1): lessons as slides, check
 * rounds, the foundation walk, progress and rewards. Each needs
 * `institute.learning.use` in the institute of the URL; a paused `learning`
 * feature is explained on /account by the existing guard. Navigation only:
 * the API authorises every request.
 */
const meta: RouteRecordRaw['meta'] = {
    audience: 'learner',
    metaKey: 'studentPanel',
    requiresAuth: true,
    context: 'institute',
    permission: 'institute.learning.use',
};

const base = `/student/:instituteId(${ULID})/learn`;

export const routes: RouteRecordRaw[] = [
    {
        path: base,
        name: 'student-learn',
        component: () => import('@/pages/student/StudentLearnPage.vue'),
        meta,
    },
    {
        path: `${base}/progress`,
        name: 'student-learn-progress',
        component: () => import('@/pages/student/StudentProgressPage.vue'),
        meta,
    },
    {
        // Query `textbook_page` searches the textbook, as in the library.
        path: `${base}/subjects/:classSubjectId(${ULID})`,
        name: 'student-learn-subject',
        component: () => import('@/pages/student/StudentSubjectPage.vue'),
        meta,
    },
    {
        path: `${base}/subjects/:classSubjectId(${ULID})/lessons/:contentId(${ULID})`,
        name: 'student-learn-lesson',
        component: () => import('@/pages/student/StudentLessonLaunchPage.vue'),
        meta,
    },
    {
        // Phase 5: starts or resumes the targeted practice of one returning mistake (P1), then opens its run.
        path: `${base}/subjects/:classSubjectId(${ULID})/practice/:misconceptionId(${ULID})`,
        name: 'student-learn-practice',
        component: () => import('@/pages/student/StudentPracticeLaunchPage.vue'),
        meta,
    },
    {
        path: `${base}/runs/:runId(${ULID})`,
        name: 'student-learn-run',
        component: () => import('@/pages/student/StudentRunPage.vue'),
        meta,
    },
    {
        path: `${base}/remediations/:remediationId(${ULID})`,
        name: 'student-learn-remediation',
        component: () => import('@/pages/student/StudentRemediationPage.vue'),
        meta,
    },
    {
        path: `${base}/rewards`,
        name: 'student-learn-rewards',
        component: () => import('@/pages/student/StudentRewardsPage.vue'),
        meta,
    },
];
