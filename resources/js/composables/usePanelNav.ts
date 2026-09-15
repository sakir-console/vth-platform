import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { useI18n } from 'vue-i18n';

import type { PanelNavItem } from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';

export function useAdminNav() {
    const { t } = useI18n();

    return computed<PanelNavItem[]>(() => [
        { to: { name: 'admin-applications' }, label: t('admin.nav.applications') },
        { to: { name: 'admin-institutes' }, label: t('admin.nav.institutes') },
    ]);
}

/** Institute Admin pages. Instructor pages appear only with their permission; the API authorises every request. */
export function useInstituteNav(instituteId: MaybeRefOrGetter<string>) {
    const { t } = useI18n();
    const auth = useAuthStore();

    return computed<PanelNavItem[]>(() => {
        const id = toValue(instituteId);
        const params = { instituteId: id };

        return [
            { to: { name: 'institute-overview', params }, label: t('institute.nav.overview') },
            { to: { name: 'institute-members', params }, label: t('institute.nav.members') },
            { to: { name: 'institute-application', params }, label: t('institute.nav.application') },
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
