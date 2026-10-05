import type { RouteRecordRaw } from 'vue-router';

import { instituteMeta, ULID } from '../meta';

/**
 * The Institute Admin's learning summary and check oversight (Phase 5, §9.1):
 * small-count aggregates of the active session, never a child's name or id
 * (D-214). Navigation only; the API authorises every request.
 */
export const routes: RouteRecordRaw[] = [
    {
        path: `/institute/:instituteId(${ULID})/learning-overview`,
        name: 'institute-learning-overview',
        component: () => import('@/pages/institute/InstituteLearningOverviewPage.vue'),
        meta: instituteMeta('institute.learning_overview.view', 'institutePanel'),
    },
    {
        path: `/institute/:instituteId(${ULID})/assessments`,
        name: 'institute-assessments',
        component: () => import('@/pages/institute/InstituteAssessmentsPage.vue'),
        meta: instituteMeta('institute.assessments.oversee', 'institutePanel'),
    },
];
