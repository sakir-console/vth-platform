import type { RouteLocationNormalizedLoaded } from 'vue-router';

import type { Me } from '@/api/auth';

export type SignInRoute = 'login' | 'staff-login';

function hasStaffWorkspace(user: Me): boolean {
    return (
        user.contexts.some(
            (context) =>
                context.type === 'platform' ||
                (context.type === 'institute' &&
                    (context.roles ?? ['institute_admin']).some((role) => role !== 'student')),
        ) ||
        (user.applicant?.applications ?? 0) > 0 ||
        (user.instructor_applicant?.applications ?? 0) > 0
    );
}

/**
 * The sign-in page for where a person is: student and guardian pages use
 * /login, staff pages /staff/login, so a multi-role account returns to the
 * sign-in of the workspace it was using. Account pages belong to no
 * workspace: accounts with a staff workspace or application use staff sign-in.
 * Read it before signing out, while the account is still known.
 */
export function signInRouteFor(route: Pick<RouteLocationNormalizedLoaded, 'meta'>, user: Me | null): SignInRoute {
    if (route.meta.audience === 'learner') {
        return 'login';
    }

    if (route.meta.audience === 'staff') {
        return 'staff-login';
    }

    return user !== null && hasStaffWorkspace(user) ? 'staff-login' : 'login';
}
