import type { RouteRecordRaw } from 'vue-router';

import { HELP_ROLES } from '@/help/types';

/**
 * The user guide with screenshots (owner request 2026-10-08). Public pages:
 * guests and signed-in accounts read them alike. Any role outside
 * HELP_ROLES does not match and falls through to the not-found page; the
 * role matches case-sensitively, as the server does (/help/Guardian is not
 * found).
 */
export const routes: RouteRecordRaw[] = [
    {
        path: '/help',
        name: 'help',
        component: () => import('@/pages/help/HelpIndexPage.vue'),
        meta: { metaKey: 'help' },
    },
    {
        path: `/help/:role(${HELP_ROLES.join('|')})`,
        name: 'help-role',
        sensitive: true,
        component: () => import('@/pages/help/HelpRolePage.vue'),
        props: true,
        meta: { metaKey: 'help' },
    },
];
