import { computed, type MaybeRefOrGetter, toValue } from 'vue';
import { useI18n } from 'vue-i18n';

import type { PanelNavItem } from '@/layouts/PanelLayout.vue';

export function useAdminNav() {
    const { t } = useI18n();

    return computed<PanelNavItem[]>(() => [
        { to: { name: 'admin-applications' }, label: t('admin.nav.applications') },
        { to: { name: 'admin-institutes' }, label: t('admin.nav.institutes') },
    ]);
}

export function useInstituteNav(instituteId: MaybeRefOrGetter<string>) {
    const { t } = useI18n();

    return computed<PanelNavItem[]>(() => {
        const params = { instituteId: toValue(instituteId) };

        return [
            { to: { name: 'institute-overview', params }, label: t('institute.nav.overview') },
            { to: { name: 'institute-members', params }, label: t('institute.nav.members') },
            { to: { name: 'institute-application', params }, label: t('institute.nav.application') },
        ];
    });
}
