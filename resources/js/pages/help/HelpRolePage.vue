<script setup lang="ts">
/**
 * One role's guide (owner request 2026-10-08): the title and intro, "On this
 * page" links, the sections, then links to all guides and the other roles.
 * The guide text is loaded lazily per role and language, and rendered as
 * text only. When English has no guide yet, the Bangla one is shown and
 * marked lang="bn".
 */
import '@css/help/help.css';

import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import HelpBlock from '@/components/help/HelpBlock.vue';
import HelpRoleList from '@/components/help/HelpRoleList.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { loadHelpGuide } from '@/help/content';
import { HELP_ROLES, type HelpRole, helpRoleKey, type LoadedHelpGuide } from '@/help/types';
import { type AppLocale, DEFAULT_LOCALE, isSupportedLocale } from '@/i18n';
import PublicLayout from '@/layouts/PublicLayout.vue';

const props = defineProps<{ role: HelpRole }>();

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();

const guide = ref<LoadedHelpGuide | null>(null);
const guideRole = ref<HelpRole | null>(null);
const failed = ref(false);
const heading = ref<HTMLElement | null>(null);

let request = 0;
let active = true;

const currentLocale = computed<AppLocale>(() => (isSupportedLocale(locale.value) ? locale.value : DEFAULT_LOCALE));
const roleName = computed(() => t(`help.roles.${helpRoleKey(props.role)}.name`));
const otherRoles = computed(() => HELP_ROLES.filter((role) => role !== props.role));

/** The guide on screen: only ever the current role's (a language change keeps it until the new one arrives). */
const shown = computed(() => (guideRole.value === props.role ? guide.value : null));

/** Set on the guide's text when it is not in the interface language (the Bangla fallback). */
const contentLang = computed(() =>
    shown.value !== null && shown.value.lang !== currentLocale.value ? shown.value.lang : undefined,
);

/** In-app navigation (not the first page of the visit): the page's heading takes focus. */
function cameFromAnotherPage(): boolean {
    return typeof router.options.history.state.back === 'string';
}

/** The section id in the address (#id); a malformed escape such as #100% is taken as it is written. */
function hashId(): string {
    const raw = route.hash.slice(1);

    try {
        return decodeURIComponent(raw);
    } catch {
        return raw;
    }
}

/** After a new guide renders: go to the section in the address, or start keyboard users at the title. */
function afterRender(): void {
    const id = hashId();
    const target = id === '' ? null : document.getElementById(id);

    if (target !== null) {
        if (typeof target.scrollIntoView === 'function') {
            target.scrollIntoView({ block: 'start', behavior: 'instant' });
        }

        return;
    }

    if (cameFromAnotherPage()) {
        heading.value?.focus({ preventScroll: true });
    }
}

async function load(): Promise<void> {
    const id = ++request;
    const role = props.role;
    const roleChanged = guideRole.value !== role;

    failed.value = false;

    if (roleChanged) {
        guide.value = null;
        guideRole.value = null;
    }

    try {
        const loaded = await loadHelpGuide(role, currentLocale.value);

        if (!active || id !== request) {
            return;
        }

        guide.value = loaded;
        guideRole.value = role;

        if (roleChanged) {
            await nextTick();
            afterRender();
        }
    } catch {
        if (!active || id !== request) {
            return;
        }

        guide.value = null;
        guideRole.value = null;
        failed.value = true;
    }
}

watch([() => props.role, currentLocale], load, { immediate: true });

// The document title names the guide. It runs after the route's own metadata (useDocumentMeta), which resets the
// title on every navigation, in-page links included.
watch(
    [shown, () => route.fullPath, currentLocale],
    () => {
        if (active && shown.value !== null && route.name === 'help-role') {
            document.title = t('help.page.documentTitle', { title: shown.value.title });
        }
    },
    { flush: 'post', immediate: true },
);

onBeforeUnmount(() => {
    active = false;
});
</script>

<template>
    <PublicLayout>
        <div class="help">
            <div class="container">
                <nav class="help-crumbs" :aria-label="t('help.page.breadcrumb')">
                    <ol role="list">
                        <li>
                            <RouterLink :to="{ name: 'help' }">{{ t('help.link') }}</RouterLink>
                        </li>
                        <li>
                            <span aria-current="page">{{ roleName }}</span>
                        </li>
                    </ol>
                </nav>

                <header class="help-head">
                    <h1 id="help-title" ref="heading" tabindex="-1" :lang="contentLang">
                        {{ shown ? shown.title : roleName }}
                    </h1>
                    <p v-if="shown" class="help-head__intro" :lang="contentLang">{{ shown.intro }}</p>
                </header>

                <p v-if="failed" class="help-status help-status--error" role="alert">
                    <span>{{ t('help.page.error') }}</span>
                    <button type="button" class="btn btn--ghost btn--sm" @click="load">
                        {{ t('help.page.retry') }}
                    </button>
                </p>
                <p v-else-if="!shown" class="help-status" role="status">{{ t('help.page.loading') }}</p>

                <div v-if="shown" class="help-layout">
                    <nav class="help-toc" aria-labelledby="help-toc-title">
                        <h2 id="help-toc-title" class="help-toc__title">{{ t('help.page.onThisPage') }}</h2>
                        <ol role="list" :lang="contentLang">
                            <li v-for="section in shown.sections" :key="section.id">
                                <a :href="`#${section.id}`">{{ section.title }}</a>
                            </li>
                        </ol>
                    </nav>

                    <div class="help-body">
                        <section
                            v-for="section in shown.sections"
                            :key="section.id"
                            class="help-section"
                            :lang="contentLang"
                        >
                            <h2 :id="section.id">{{ section.title }}</h2>
                            <HelpBlock
                                v-for="(block, index) in section.blocks"
                                :key="index"
                                :block="block"
                                :lang="shown.lang"
                                :label="section.title"
                            />
                        </section>

                        <nav class="help-more" aria-labelledby="help-more-title">
                            <h2 id="help-more-title">{{ t('help.page.otherGuides') }}</h2>
                            <p class="help-more__all">
                                <RouterLink class="link-arrow" :to="{ name: 'help' }"
                                    >{{ t('help.page.backToAll') }} <AppIcon name="arrow-right"
                                /></RouterLink>
                            </p>
                            <HelpRoleList :roles="otherRoles" heading="h3" variant="compact" />
                        </nav>
                    </div>
                </div>
            </div>
        </div>
    </PublicLayout>
</template>
