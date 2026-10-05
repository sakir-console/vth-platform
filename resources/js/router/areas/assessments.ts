import type { RouteRecordRaw } from 'vue-router';

import { ULID } from '../meta';

/**
 * The student's class checks (Phase 5, §9.1): the list and one check. Each
 * needs `institute.assessments.take` in the institute of the URL, also while
 * `learning` is off; a paused `assessments` feature is explained on /account
 * by the existing guard. Navigation only: the API authorises every request
 * and answers 404 for a check of another section or delivery.
 */
const meta: RouteRecordRaw['meta'] = {
    audience: 'learner',
    metaKey: 'studentPanel',
    requiresAuth: true,
    context: 'institute',
    permission: 'institute.assessments.take',
};

const base = `/student/:instituteId(${ULID})/assessments`;

export const routes: RouteRecordRaw[] = [
    {
        path: base,
        name: 'student-assessments',
        component: () => import('@/pages/student/StudentAssessmentsPage.vue'),
        meta,
    },
    {
        path: `${base}/:assessmentId(${ULID})`,
        name: 'student-assessment',
        component: () => import('@/pages/student/StudentAssessmentPage.vue'),
        meta,
    },
];
