<script setup lang="ts">
/**
 * Layout for institute registration and the signed-in panels. Workspace links
 * come from the contexts in GET /api/v1/me; they are navigation only. On small
 * screens the workspace links sit behind a disclosure button so the page
 * content stays in view.
 */
import '@css/panel/panel.css';
import '@css/help/panel-link.css';

import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink, useRoute, useRouter } from 'vue-router';

import AppIcon from '@/components/ui/AppIcon.vue';
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAuthStore } from '@/stores/auth';
import { offersGuardianPanel } from '@/utils/guardians';
import { localizedName } from '@/utils/institutes';
import { signInRouteFor } from '@/utils/signIn';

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
const { formatNumber } = useLocaleFormat();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const loggingOut = ref(false);
const menuOpen = ref(false);
const menuToggle = ref<HTMLButtonElement | null>(null);
const titleId = useId();
const menuId = useId();

const workspaces = computed<PanelNavItem[]>(() => {
    if (auth.user === null) {
        return [];
    }

    return [
        { to: { name: 'applications' }, label: t('panel.workspaces.applications') },
        // /admin opens the first platform page the account may use; content staff see their own label.
        ...(auth.hasPlatformContext
            ? [
                  {
                      to: { name: 'admin' },
                      label: auth.hasPlatformPermission('platform.institute_applications.view')
                          ? t('panel.workspaces.platform')
                          : t('panel.workspaces.content'),
                  },
              ]
            : []),
        // One link per institute and role, so a person who both administers and teaches sees both panels.
        ...auth.instituteContexts.flatMap((context) => {
            const name = localizedName(locale.value, context.institute_name, context.institute_name_en);
            const params = { instituteId: context.institute_id };
            const roles = context.roles ?? ['institute_admin'];

            return [
                ...(roles.includes('institute_admin')
                    ? [{ to: { name: 'institute-overview', params }, label: t('panel.workspaces.institute', { name }) }]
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

watch(
    () => route.fullPath,
    () => {
        menuOpen.value = false;
    },
);

function closeMenu(): void {
    if (menuOpen.value) {
        menuOpen.value = false;
        void nextTick(() => menuToggle.value?.focus());
    }
}

async function logout(): Promise<void> {
    loggingOut.value = true;
    // Chosen before signing out, while the page and the account are still known.
    const destination = signInRouteFor(route, auth.user);

    try {
        await auth.logout();
        await router.replace({ name: destination });
    } finally {
        loggingOut.value = false;
    }
}
</script>

<template>
    <a class="skip-link" href="#panel-main">{{ t('panel.skipToContent') }}</a>

    <div class="panel">
        <header class="panel-header">
            <div class="panel-header__bar" @keydown.esc="closeMenu">
                <RouterLink class="panel-header__logo" to="/" :aria-label="t('panel.homeLink')">
                    <ResponsiveImage image="vth-logo" :alt="t('app.logoAlt')" sizes="84px" priority />
                </RouterLink>

                <button
                    v-if="workspaces.length"
                    ref="menuToggle"
                    type="button"
                    class="btn btn--ghost btn--sm panel-header__menu"
                    :aria-expanded="menuOpen ? 'true' : 'false'"
                    :aria-controls="menuId"
                    @click="menuOpen = !menuOpen"
                >
                    {{ t('panel.workspaces.toggle', { count: formatNumber(workspaces.length) }) }}
                </button>

                <nav
                    v-if="workspaces.length"
                    :id="menuId"
                    class="panel-header__workspaces"
                    :class="{ 'is-open': menuOpen }"
                    :aria-label="t('panel.contextsLabel')"
                >
                    <RouterLink
                        v-for="item in workspaces"
                        :key="item.label"
                        :to="item.to"
                        class="panel-header__workspace"
                        >{{ item.label }}</RouterLink
                    >
                </nav>

                <!-- The user guide; on small screens an icon, so the header keeps its height. -->
                <RouterLink class="btn btn--ghost btn--sm panel-header__help" :to="{ name: 'help' }"
                    ><AppIcon name="headset" /><span class="panel-header__help-text">{{
                        t('help.link')
                    }}</span></RouterLink
                >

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

            <main id="panel-main" class="panel-main" tabindex="-1" :aria-labelledby="titleId">
                <div class="panel-page-head">
                    <slot name="back" />
                    <h1 :id="titleId" class="panel-title">{{ title }}</h1>
                    <p v-if="lede" class="panel-lede">{{ lede }}</p>
                    <div v-if="$slots.actions" class="panel-page-head__actions"><slot name="actions" /></div>
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>
