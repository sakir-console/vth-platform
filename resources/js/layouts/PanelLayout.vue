<script setup lang="ts">
/**
 * Layout for institute registration and the signed-in panels. Workspace links
 * come from the contexts in GET /api/v1/me; they are navigation only.
 */
import '@css/panel/panel.css';

import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink, useRouter } from 'vue-router';

import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import { useAuthStore } from '@/stores/auth';
import { offersGuardianPanel } from '@/utils/guardians';
import { localizedName } from '@/utils/institutes';

export interface PanelNavItem {
    to: RouteLocationRaw;
    label: string;
}

withDefaults(
    defineProps<{
        title: string;
        lede?: string;
        navLabel?: string;
        nav?: PanelNavItem[];
    }>(),
    { lede: '', navLabel: '', nav: () => [] },
);

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const loggingOut = ref(false);

const workspaces = computed<PanelNavItem[]>(() => {
    if (auth.user === null) {
        return [];
    }

    return [
        { to: { name: 'applications' }, label: t('panel.workspaces.applications') },
        ...(auth.hasPlatformContext
            ? [{ to: { name: 'admin-applications' }, label: t('panel.workspaces.platform') }]
            : []),
        // One link per institute and role, so a person who both administers and teaches sees both panels.
        ...auth.instituteContexts.flatMap((context) => {
            const name = localizedName(locale.value, context.institute_name, context.institute_name_en);
            const params = { instituteId: context.institute_id };
            const roles = context.roles ?? ['institute_admin'];

            return [
                ...(roles.includes('institute_admin')
                    ? [{ to: { name: 'institute-overview', params }, label: name }]
                    : []),
                ...(roles.includes('instructor')
                    ? [
                          {
                              to: { name: 'instructor-workspace', params },
                              label: t('panel.workspaces.instructor', { name }),
                          },
                      ]
                    : []),
                ...(roles.includes('student')
                    ? [{ to: { name: 'student-workspace', params }, label: t('panel.workspaces.student', { name }) }]
                    : []),
            ];
        }),
        ...(offersGuardianPanel(auth.user)
            ? [{ to: { name: 'guardian' }, label: t('panel.workspaces.guardian') }]
            : []),
        ...((auth.user.instructor_applicant?.applications ?? 0) > 0
            ? [{ to: { name: 'instructor-applications' }, label: t('panel.workspaces.instructorApplications') }]
            : []),
    ];
});

async function logout(): Promise<void> {
    loggingOut.value = true;

    try {
        await auth.logout();
        await router.replace({ name: 'staff-login' });
    } finally {
        loggingOut.value = false;
    }
}
</script>

<template>
    <a class="skip-link" href="#panel-main">{{ t('panel.skipToContent') }}</a>

    <div class="panel">
        <header class="panel-header">
            <div class="panel-header__bar">
                <RouterLink class="panel-header__logo" to="/" :aria-label="t('panel.homeLink')">
                    <ResponsiveImage image="vth-logo" :alt="t('app.logoAlt')" sizes="84px" priority />
                </RouterLink>

                <nav v-if="workspaces.length" class="panel-header__workspaces" :aria-label="t('panel.contextsLabel')">
                    <RouterLink
                        v-for="item in workspaces"
                        :key="item.label"
                        :to="item.to"
                        class="panel-header__workspace"
                        >{{ item.label }}</RouterLink
                    >
                </nav>

                <div class="panel-header__tools">
                    <LanguageSwitcher surface />
                    <ThemeToggle surface />
                    <template v-if="auth.user">
                        <RouterLink class="btn btn--ghost btn--sm" :to="{ name: 'account' }">{{
                            t('panel.account.account')
                        }}</RouterLink>
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :disabled="loggingOut"
                            :aria-busy="loggingOut ? 'true' : undefined"
                            @click="logout"
                        >
                            {{ loggingOut ? t('panel.account.loggingOut') : t('panel.account.logout') }}
                        </button>
                    </template>
                </div>
            </div>
        </header>

        <div class="panel-body" :class="{ 'panel-body--with-nav': nav.length > 0 }">
            <nav v-if="nav.length" class="panel-nav" :aria-label="navLabel || t('panel.sectionNavLabel')">
                <p v-if="navLabel" class="panel-nav__title" aria-hidden="true">{{ navLabel }}</p>
                <ul>
                    <li v-for="item in nav" :key="item.label">
                        <RouterLink :to="item.to" class="panel-nav__link">{{ item.label }}</RouterLink>
                    </li>
                </ul>
            </nav>

            <main id="panel-main" class="panel-main" tabindex="-1">
                <div class="panel-page-head">
                    <slot name="back" />
                    <h1 class="panel-title">{{ title }}</h1>
                    <p v-if="lede" class="panel-lede">{{ lede }}</p>
                    <div v-if="$slots.actions" class="panel-page-head__actions"><slot name="actions" /></div>
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>
