<script setup lang="ts">
/**
 * Layout for institute registration and the signed-in panels. Workspace links
 * come from the contexts in GET /api/v1/me; they are navigation only. On small
 * screens the workspace links sit behind a disclosure button so the page
 * content stays in view.
 *
 * A page with section links gets the sidebar: the account's card (name, role
 * and institute), the links with their icons, and the role's guide. Below
 * 900px the links are one scrollable row; on phones, student and guardian
 * links become a tab bar at the bottom of the screen.
 */
import '@css/panel/panel.css';
import '@css/panel/side.css';
import '@css/help/panel-link.css';

import { computed, nextTick, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink, useRoute, useRouter } from 'vue-router';

import PanelIcons from '@/components/panel/PanelIcons.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import type { HelpRole } from '@/help/types';
import type { PanelNav, PanelNavItem, PanelRole } from '@/layouts/panelNav';
import { useAuthStore } from '@/stores/auth';
import { offersGuardianPanel } from '@/utils/guardians';
import { localizedName } from '@/utils/institutes';
import { signInRouteFor } from '@/utils/signIn';

interface WorkspaceLink {
    to: RouteLocationRaw;
    label: string;
}

const props = withDefaults(
    defineProps<{
        title: string;
        lede?: string;
        navLabel?: string;
        nav?: PanelNav | null;
    }>(),
    { lede: '', navLabel: '', nav: null },
);

/** The guide each panel's help card opens. */
const HELP_FOR: Record<PanelRole, HelpRole> = {
    platform: 'global-admin',
    content: 'content',
    institute: 'institute-admin',
    instructor: 'instructor',
    student: 'student',
    guardian: 'guardian',
};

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

const workspaces = computed<WorkspaceLink[]>(() => {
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

const items = computed<PanelNavItem[]>(() => props.nav?.items ?? []);

/** The account's context for the panel's institute, for its name and roles there. */
const panelContext = computed(() => {
    const id = props.nav?.instituteId?.toLowerCase();

    return id === undefined
        ? undefined
        : auth.instituteContexts.find((context) => context.institute_id.toLowerCase() === id);
});

/** An Instructor may open the institute pages an Institute Admin delegated to them. */
const delegatedInstructor = computed(
    () =>
        props.nav?.role === 'institute' &&
        !(panelContext.value?.roles ?? ['institute_admin']).includes('institute_admin'),
);

const roleLabel = computed(() => {
    switch (props.nav?.role) {
        case 'platform':
            return t('panel.roles.global_admin');
        case 'content':
            return t('panel.side.contentTeam');
        case 'institute':
            return delegatedInstructor.value ? t('panel.roles.instructor') : t('panel.roles.institute_admin');
        case 'instructor':
            return t('panel.roles.instructor');
        case 'student':
            return t('panel.roles.student');
        case 'guardian':
            return t('panel.roles.guardian');
        default:
            return '';
    }
});

const instituteName = computed(() =>
    panelContext.value
        ? localizedName(locale.value, panelContext.value.institute_name, panelContext.value.institute_name_en)
        : '',
);
const displayName = computed(() => auth.user?.display_name?.trim() ?? '');
const initial = computed(() => (Array.from(displayName.value)[0] ?? '').toLocaleUpperCase(locale.value));
const helpRole = computed<HelpRole>(() =>
    delegatedInstructor.value ? 'instructor' : HELP_FOR[props.nav?.role ?? 'institute'],
);

/** Students and guardians get a tab bar on phones; staff panels have too many pages for one. */
const tabs = computed(
    () =>
        (props.nav?.role === 'student' || props.nav?.role === 'guardian') &&
        items.value.length >= 2 &&
        items.value.length <= 5 &&
        items.value.every((item) => item.short),
);

/** "page" on the item's own page, "true" on a deeper page that belongs to it. */
function current(item: PanelNavItem): 'page' | 'true' | undefined {
    const name = typeof route.name === 'string' ? route.name : '';

    if (name === item.to.name) {
        return 'page';
    }

    return item.match?.includes(name) ? 'true' : undefined;
}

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

    <div class="panel" :class="{ 'panel--tabs': tabs }">
        <PanelIcons v-if="items.length" />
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

        <div class="panel-body" :class="{ 'panel-body--with-nav': items.length > 0 }">
            <div v-if="items.length" class="panel-side" :class="{ 'panel-side--long': items.length > 7 }">
                <div class="panel-me">
                    <span class="panel-me__avatar" aria-hidden="true"
                        ><template v-if="initial">{{ initial }}</template
                        ><AppIcon v-else name="user"
                    /></span>
                    <span class="panel-me__text">
                        <span v-if="displayName" class="panel-me__name">{{ displayName }}</span>
                        <span class="panel-me__role">{{ roleLabel }}</span>
                        <span v-if="instituteName" class="panel-me__place" :title="instituteName">{{
                            instituteName
                        }}</span>
                    </span>
                </div>

                <nav class="panel-nav" :aria-label="navLabel || t('panel.sectionNavLabel')">
                    <p class="panel-nav__title" aria-hidden="true">{{ navLabel || t('panel.side.menu') }}</p>
                    <ul>
                        <li v-for="item in items" :key="item.label">
                            <RouterLink
                                :to="item.to"
                                class="panel-nav__link"
                                :class="{ 'is-current': current(item) }"
                                :aria-current="current(item)"
                            >
                                <span class="panel-nav__icon"><AppIcon :name="item.icon" /></span>
                                <span class="panel-nav__label">{{ item.label }}</span>
                                <!-- The tab bar's short label; the full one stays the link's name. -->
                                <span v-if="tabs" class="panel-nav__short" aria-hidden="true">{{ item.short }}</span>
                            </RouterLink>
                        </li>
                    </ul>
                </nav>

                <RouterLink class="panel-side__help" :to="{ name: 'help-role', params: { role: helpRole } }">
                    <span class="panel-side__help-icon"><AppIcon name="headset" /></span>
                    <span class="panel-side__help-text">
                        <strong>{{ t('panel.side.helpTitle') }}</strong>
                        <span>{{ t('panel.side.helpLink') }}</span>
                    </span>
                </RouterLink>
            </div>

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
