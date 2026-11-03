import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';

import type { PanelIcon, PanelNav, PanelNavItem } from '@/layouts/panelNav';
import { useAuthStore } from '@/stores/auth';

/** Platform pages in the order of D-143, each with the platform permissions (any of) it needs. */
const ADMIN_NAV: readonly {
    name: string;
    permission: string | string[];
    label: string;
    icon: PanelIcon;
    match?: readonly string[];
}[] = [
    {
        name: 'admin-applications',
        permission: 'platform.institute_applications.view',
        label: 'admin.nav.applications',
        icon: 'inbox',
        match: ['admin-application'],
    },
    {
        name: 'admin-institutes',
        permission: 'platform.institutes.view',
        label: 'admin.nav.institutes',
        icon: 'building',
        match: ['admin-institute'],
    },
    {
        name: 'admin-content-staff',
        permission: 'platform.content_staff.view',
        label: 'admin.nav.contentStaff',
        icon: 'users',
    },
    {
        name: 'admin-curricula',
        permission: 'platform.curriculum.view',
        label: 'admin.nav.curricula',
        icon: 'layers',
        match: ['admin-curriculum', 'admin-curriculum-version', 'admin-curriculum-misconceptions'],
    },
    {
        name: 'admin-contents',
        permission: 'platform.content.view',
        label: 'admin.nav.contents',
        icon: 'book',
        match: ['admin-content-new', 'admin-content-version', 'admin-content-preview'],
    },
    { name: 'admin-media', permission: 'platform.content.view', label: 'admin.nav.media', icon: 'image' },
    {
        name: 'admin-review',
        permission: ['platform.curriculum.review', 'platform.content.review'],
        label: 'admin.nav.review',
        icon: 'clipboard',
    },
];

/** The instructor's class pages, all reached from "My classes". */
const CLASS_PAGES: readonly string[] = [
    'instructor-class-roster',
    'instructor-class-insights',
    'instructor-student-insight',
    'instructor-practice-sheet',
    'instructor-assessments',
    'instructor-assessment',
    'instructor-assessment-results',
    'instructor-assessment-marks',
    'instructor-assessment-print',
    'instructor-class-curriculum',
    'instructor-class-lesson',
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

    return computed<PanelNav>(() => ({
        // The header's split: the account that reviews institute applications is the Global Admin.
        role: auth.hasPlatformPermission('platform.institute_applications.view') ? 'platform' : 'content',
        items: ADMIN_NAV.filter(
            (item) => router.hasRoute(item.name) && auth.hasPlatformPermission(item.permission),
        ).map((item) => ({
            to: { name: item.name },
            label: t(item.label),
            icon: item.icon,
            ...(item.match ? { match: item.match } : {}),
        })),
    }));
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

    return computed<PanelNav>(() => {
        const id = toValue(instituteId);
        const params = { instituteId: id };
        const can = (permission: string) => auth.hasInstitutePermission(id, permission);
        const items: PanelNavItem[] = [];

        if (can('institute.profile.view')) {
            items.push({
                to: { name: 'institute-overview', params },
                label: t('institute.nav.overview'),
                icon: 'home',
            });
        }
        if (can('institute.memberships.view')) {
            items.push({
                to: { name: 'institute-members', params },
                label: t('institute.nav.members'),
                icon: 'users',
                match: ['institute-member-permissions'],
            });
        }
        if (can('institute.application_history.view')) {
            items.push({
                to: { name: 'institute-application', params },
                label: t('institute.nav.application'),
                icon: 'file',
            });
        }
        if (can('institute.academic_structure.view')) {
            items.push({
                to: { name: 'institute-academics', params },
                label: t('academics.nav.sessions'),
                icon: 'calendar',
                match: [
                    'institute-academic-session',
                    'institute-academic-class',
                    'institute-academic-section',
                    'institute-academic-enrollment',
                    'institute-academic-unenrolled',
                    'institute-academic-assignments',
                ],
            });
        }
        if (can('institute.instructor_applications.view')) {
            items.push({
                to: { name: 'institute-instructor-applications', params },
                label: t('instructors.review.navApplications'),
                icon: 'inbox',
                match: ['institute-instructor-application'],
            });
        }
        if (can('institute.instructor_accounts.create')) {
            items.push({
                to: { name: 'institute-instructor-new', params },
                label: t('instructors.review.navAdd'),
                icon: 'user-plus',
            });
        }
        if (can('institute.student_applications.view')) {
            items.push({
                to: { name: 'institute-student-applications', params },
                label: t('guardians.review.navApplications'),
                icon: 'cap',
                match: ['institute-student-application'],
            });
        }
        if (can('institute.guardian_links.view')) {
            items.push({
                to: { name: 'institute-guardian-links', params },
                label: t('guardians.review.navLinks'),
                icon: 'link',
            });
        }
        if (can('institute.student_accounts.create')) {
            items.push({
                to: { name: 'institute-student-new', params },
                label: t('guardians.review.navAddStudent'),
                icon: 'plus',
                match: ['institute-student-guardian-new'],
            });
        }
        // The library reads the institute's classes, so it needs both features (§4.2).
        if (
            router.hasRoute('institute-library') &&
            can('institute.content_library.view') &&
            can('institute.academic_structure.view')
        ) {
            items.push({
                to: { name: 'institute-library', params },
                label: t('institute.nav.library'),
                icon: 'book',
                match: ['institute-library-subject', 'institute-library-lesson'],
            });
        }
        // Phase 5 aggregates read the institute's classes too, so each needs academics as well (§9.2).
        if (
            router.hasRoute('institute-learning-overview') &&
            can('institute.learning_overview.view') &&
            can('institute.academic_structure.view')
        ) {
            items.push({
                to: { name: 'institute-learning-overview', params },
                label: t('insights.nav.learningOverview'),
                icon: 'chart',
            });
        }
        if (
            router.hasRoute('institute-assessments') &&
            can('institute.assessments.oversee') &&
            can('institute.academic_structure.view')
        ) {
            items.push({
                to: { name: 'institute-assessments', params },
                label: t('insights.oversight.title'),
                icon: 'clipboard',
            });
        }

        return { role: 'institute', instituteId: id, items };
    });
}

/**
 * The instructor's pages: the instructor panel, their classes, and the
 * institute pages an Institute Admin delegated to them, each from the
 * effective permissions in /me. Navigation only; the API authorises every request.
 */
export function useInstructorNav(instituteId: MaybeRefOrGetter<string>) {
    const { t } = useI18n();
    const auth = useAuthStore();

    return computed<PanelNav>(() => {
        const id = toValue(instituteId);
        const params = { instituteId: id };
        const can = (permission: string) => auth.hasInstitutePermission(id, permission);
        const items: PanelNavItem[] = [
            { to: { name: 'instructor-workspace', params }, label: t('instructors.workspace.title'), icon: 'home' },
        ];

        if (can('institute.assigned_classes.view')) {
            items.push({
                to: { name: 'instructor-classes', params },
                label: t('academics.nav.myClasses'),
                icon: 'users',
                match: CLASS_PAGES,
            });
        }
        if (can('institute.profile.view')) {
            items.push({
                to: { name: 'institute-overview', params },
                label: t('features.delegated.profile'),
                icon: 'building',
            });
        }
        if (can('institute.instructor_applications.view')) {
            items.push({
                to: { name: 'institute-instructor-applications', params },
                label: t('features.delegated.instructorApplications'),
                icon: 'inbox',
                match: ['institute-instructor-application'],
            });
        }

        return { role: 'instructor', instituteId: id, items };
    });
}

/** Guardian pages. Children are listed on the dashboard only through verified links reported by the API. */
export function useGuardianNav() {
    const { t } = useI18n();

    return computed<PanelNav>(() => ({
        role: 'guardian',
        items: [
            {
                to: { name: 'guardian' },
                label: t('guardians.nav.overview'),
                short: t('guardians.nav.short.overview'),
                icon: 'home',
                match: ['guardian-child'],
            },
            {
                to: { name: 'guardian-enrolment-new' },
                label: t('guardians.nav.enrol'),
                short: t('guardians.nav.short.enrol'),
                icon: 'user-plus',
                match: ['guardian-enrolment'],
            },
            {
                to: { name: 'guardian-link-new' },
                label: t('guardians.nav.link'),
                short: t('guardians.nav.short.link'),
                icon: 'link',
            },
        ],
    }));
}
