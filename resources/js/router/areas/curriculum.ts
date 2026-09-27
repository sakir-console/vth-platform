import type { RouteRecordRaw } from 'vue-router';

import { platformMeta, ULID } from '../meta';

/** The curriculum studio (Phase 3, F3): offerings, curricula and their versions. */
export const routes: RouteRecordRaw[] = [
    {
        path: '/admin/curricula',
        name: 'admin-curricula',
        component: () => import('@/pages/admin/AdminCurriculaPage.vue'),
        meta: platformMeta('platform.curriculum.view', 'contentPanel'),
    },
    {
        path: `/admin/curricula/:curriculumId(${ULID})`,
        name: 'admin-curriculum',
        component: () => import('@/pages/admin/AdminCurriculumPage.vue'),
        meta: platformMeta('platform.curriculum.view', 'contentPanel'),
    },
    {
        path: `/admin/curriculum-versions/:curriculumVersionId(${ULID})`,
        name: 'admin-curriculum-version',
        component: () => import('@/pages/admin/AdminCurriculumVersionPage.vue'),
        meta: platformMeta('platform.curriculum.view', 'contentPanel'),
    },
];
