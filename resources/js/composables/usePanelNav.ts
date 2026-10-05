import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';

import type { PanelNavItem } from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';

/** Platform pages in the order of D-143, each with the platform permissions (any of) it needs. */
const ADMIN_NAV: readonly { name: string; permission: string | string[]; label: string }[] = [
    { name: 'admin-applications', permission: 'platform.institute_applications.view', label: 'admin.nav.applications' },
    { name: 'admin-institutes', permission: 'platform.institutes.view', label: 'admin.nav.institutes' },
    { name: 'admin-content-staff', permission: 'platform.content_staff.view', label: 'admin.nav.contentStaff' },
    { name: 'admin-curricula', permission: 'platform.curriculum.view', label: 'admin.nav.curricula' },
    { name: 'admin-contents', permission: 'platform.content.view', label: 'admin.nav.contents' },
    { name: 'admin-media', permission: 'platform.content.view', label: 'admin.nav.media' },
    {
        name: 'admin-review',
        permission: ['platform.curriculum.review', 'platform.content.review'],
        label: 'admin.nav.review',
    },
];

/**
 * Platform pages, each shown only when this build registers it and /me grants
 * one of its permissions, so content staff see only their own pages.
 * Navigation only; the API authorises every request.
 */
export function useAdminNav() {
    const { t } = useI18n();
    const auth = useAuthStore();
    const router = useRouter();

    return computed<PanelNavItem[]>(() =>
        ADMIN_NAV.filter((item) => router.hasRoute(item.name) && auth.hasPlatformPermission(item.permission)).map(
            (item) => ({ to: { name: item.name }, label: t(item.label) }),
        ),
    );
}

/**
 * Institute pages, each shown only with its effective permission from /me, so
 * an Instructor with delegated access sees only the pages delegated to them.
 * Navigation only; the API authorises every request.
 */
export function useInstituteNav(instituteId: MaybeRefOrGetter<string>) {
    const { t } = useI18n();
    const auth = useAuthStore();
    const router = useRouter();

    return computed<PanelNavItem[]>(() => {
        const id = toValue(instituteId);
        const params = { instituteId: id };

        return [
            ...(auth.hasInstitutePermission(id, 'institute.profile.view')
                ? [{ to: { name: 'institute-overview', params }, label: t('institute.nav.overview') }]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.memberships.view')
                ? [{ to: { name: 'institute-members', params }, label: t('institute.nav.members') }]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.application_history.view')
                ? [{ to: { name: 'institute-application', params }, label: t('institute.nav.application') }]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.academic_structure.view')
                ? [{ to: { name: 'institute-academics', params }, label: t('academics.nav.sessions') }]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.instructor_applications.view')
                ? [
                      {
                          to: { name: 'institute-instructor-applications', params },
                          label: t('instructors.review.navApplications'),
                      },
                  ]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.instructor_accounts.create')
                ? [{ to: { name: 'institute-instructor-new', params }, label: t('instructors.review.navAdd') }]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.student_applications.view')
                ? [
                      {
                          to: { name: 'institute-student-applications', params },
                          label: t('guardians.review.navApplications'),
                      },
                  ]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.guardian_links.view')
                ? [{ to: { name: 'institute-guardian-links', params }, label: t('guardians.review.navLinks') }]
                : []),
            ...(auth.hasInstitutePermission(id, 'institute.student_accounts.create')
                ? [{ to: { name: 'institute-student-new', params }, label: t('guardians.review.navAddStudent') }]
                : []),
            // The library reads the institute's classes, so it needs both features (§4.2).
            ...(router.hasRoute('institute-library') &&
            auth.hasInstitutePermission(id, 'institute.content_library.view') &&
            auth.hasInstitutePermission(id, 'institute.academic_structure.view')
                ? [{ to: { name: 'institute-library', params }, label: t('institute.nav.library') }]
                : []),
            // Phase 5 aggregates read the institute's classes too, so each needs academics as well (§9.2).
            ...(router.hasRoute('institute-learning-overview') &&
            auth.hasInstitutePermission(id, 'institute.learning_overview.view') &&
            auth.hasInstitutePermission(id, 'institute.academic_structure.view')
                ? [{ to: { name: 'institute-learning-overview', params }, label: t('insights.nav.learningOverview') }]
                : []),
            ...(router.hasRoute('institute-assessments') &&
            auth.hasInstitutePermission(id, 'institute.assessments.oversee') &&
            auth.hasInstitutePermission(id, 'institute.academic_structure.view')
                ? [{ to: { name: 'institute-assessments', params }, label: t('insights.oversight.title') }]
                : []),
        ];
    });
}

/** Guardian pages. Children are listed on the dashboard only through verified links reported by the API. */
export function useGuardianNav() {
    const { t } = useI18n();

    return computed<PanelNavItem[]>(() => [
        { to: { name: 'guardian' }, label: t('guardians.nav.overview') },
        { to: { name: 'guardian-enrolment-new' }, label: t('guardians.nav.enrol') },
        { to: { name: 'guardian-link-new' }, label: t('guardians.nav.link') },
    ]);
}
