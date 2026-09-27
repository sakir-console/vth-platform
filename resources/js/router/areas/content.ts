import type { RouteRecordRaw } from 'vue-router';

import { platformMeta, ULID } from '../meta';

/** The lesson studio (Phase 3, F4): lessons, their versions and previews, media and the review queue. */
export const routes: RouteRecordRaw[] = [
    {
        path: '/admin/contents',
        name: 'admin-contents',
        component: () => import('@/pages/admin/AdminContentsPage.vue'),
        meta: platformMeta('platform.content.view', 'contentPanel'),
    },
    {
        path: '/admin/contents/new',
        name: 'admin-content-new',
        component: () => import('@/pages/admin/AdminContentNewPage.vue'),
        meta: platformMeta('platform.content.author', 'contentPanel'),
    },
    {
        path: `/admin/content-versions/:contentVersionId(${ULID})`,
        name: 'admin-content-version',
        component: () => import('@/pages/admin/AdminContentVersionPage.vue'),
        meta: platformMeta('platform.content.view', 'contentPanel'),
    },
    {
        path: `/admin/content-versions/:contentVersionId(${ULID})/preview`,
        name: 'admin-content-preview',
        component: () => import('@/pages/admin/AdminContentPreviewPage.vue'),
        meta: platformMeta('platform.content.view', 'contentPanel'),
    },
    {
        path: '/admin/media',
        name: 'admin-media',
        component: () => import('@/pages/admin/AdminMediaPage.vue'),
        meta: platformMeta('platform.content.view', 'contentPanel'),
    },
    {
        path: '/admin/review',
        name: 'admin-review',
        component: () => import('@/pages/admin/AdminReviewPage.vue'),
        meta: platformMeta(['platform.curriculum.review', 'platform.content.review'], 'contentPanel'),
    },
];
