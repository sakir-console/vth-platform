import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { useI18n } from 'vue-i18n';

import type { PanelNav, PanelNavItem } from '@/layouts/panelNav';
import { useAuthStore } from '@/stores/auth';

/**
 * The student's learning pages (Phase 4, §10.3): learn, progress and rewards
 * only with `institute.learning.use` from /me, then always the student's own
 * page. Navigation only; the API authorises every request.
 */
export function useLearnerNav(instituteId: MaybeRefOrGetter<string>) {
    const { t } = useI18n();
    const auth = useAuthStore();

    return computed<PanelNav>(() => {
        const id = toValue(instituteId);
        const params = { instituteId: id };
        const items: PanelNavItem[] = [];

        if (auth.hasInstitutePermission(id, 'institute.learning.use')) {
            items.push(
                {
                    to: { name: 'student-learn', params },
                    label: t('learning.nav.learn'),
                    short: t('learning.nav.short.learn'),
                    icon: 'book',
                    match: [
                        'student-learn-subject',
                        'student-learn-lesson',
                        'student-learn-practice',
                        'student-learn-run',
                        'student-learn-remediation',
                    ],
                },
                {
                    to: { name: 'student-learn-progress', params },
                    label: t('learning.nav.progress'),
                    short: t('learning.nav.short.progress'),
                    icon: 'chart',
                },
                {
                    to: { name: 'student-learn-rewards', params },
                    label: t('learning.nav.rewards'),
                    short: t('learning.nav.short.rewards'),
                    icon: 'star',
                },
            );
        }

        items.push({
            to: { name: 'student-workspace', params },
            label: t('learning.nav.myPage'),
            short: t('learning.nav.short.myPage'),
            icon: 'user',
            // Class checks are opened from the student's own page.
            match: ['student-assessments', 'student-assessment'],
        });

        return { role: 'student', instituteId: id, items };
    });
}
