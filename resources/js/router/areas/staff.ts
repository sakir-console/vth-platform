import type { RouteRecordRaw } from 'vue-router';

import { platformMeta } from '../meta';

/** Content staff accounts, managed by the Global Admin (Phase 3, F5). */
export const routes: RouteRecordRaw[] = [
    {
        path: '/admin/content-staff',
        name: 'admin-content-staff',
        component: () => import('@/pages/admin/AdminContentStaffPage.vue'),
        meta: platformMeta('platform.content_staff.view', 'adminPanel'),
    },
];
