import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { useI18n } from 'vue-i18n';

import type { PanelNavItem } from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';

/**
 * The student's learning pages (Phase 4, §10.3): learn, progress and rewards
 * only with `institute.learning.use` from /me, then always the student's own
 * page. Navigation only; the API authorises every request.
 */
export function useLearnerNav(instituteId: MaybeRefOrGetter<string>) {
    const { t } = useI18n();
    const auth = useAuthStore();

    return computed<PanelNavItem[]>(() => {
        const id = toValue(instituteId);
        const params = { instituteId: id };

        return [
            ...(auth.hasInstitutePermission(id, 'institute.learning.use')
                ? [
                      { to: { name: 'student-learn', params }, label: t('learning.nav.learn') },
                      { to: { name: 'student-learn-progress', params }, label: t('learning.nav.progress') },
                      { to: { name: 'student-learn-rewards', params }, label: t('learning.nav.rewards') },
                  ]
                : []),
            { to: { name: 'student-workspace', params }, label: t('learning.nav.myPage') },
        ];
    });
}
