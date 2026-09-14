<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/ui/AppIcon.vue';
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import ThemeToggle from '@/components/ui/ThemeToggle.vue';
import { prefersReducedMotion } from '@/composables/useReducedMotion';
import { NAV_GROUPS, type NavGroup } from '@/content/home';

import NavigationDropdown from './NavigationDropdown.vue';

defineProps<{ drawerOpen: boolean }>();

const emit = defineEmits<{
    openSearch: [];
    toggleDrawer: [];
}>();

const { t } = useI18n();

const stuck = ref(false);
const openGroup = ref<NavGroup['id'] | null>(null);

let frame = 0;

function updateStuck(): void {
    stuck.value = window.scrollY > 24;
    frame = 0;
}

function onScroll(): void {
    if (frame === 0) {
        frame = window.requestAnimationFrame(updateStuck);
    }
}

function setGroupOpen(id: NavGroup['id'], open: boolean): void {
    if (open) {
        openGroup.value = id;
    } else if (openGroup.value === id) {
        openGroup.value = null;
    }
}

function onDocumentClick(event: MouseEvent): void {
    if (!(event.target instanceof Element) || event.target.closest('[data-dropdown]') === null) {
        openGroup.value = null;
    }
}

function onDocumentKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        openGroup.value = null;
    }
}

function scrollToTop(event: MouseEvent): void {
    event.preventDefault();
    window.scrollTo({ top: 0, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
}

onMounted(() => {
    updateStuck();
    window.addEventListener('scroll', onScroll, { passive: true });
    document.addEventListener('click', onDocumentClick);
    document.addEventListener('keydown', onDocumentKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    document.removeEventListener('click', onDocumentClick);
    document.removeEventListener('keydown', onDocumentKeydown);

    if (frame !== 0) {
        window.cancelAnimationFrame(frame);
    }
});
</script>

<template>
    <header id="header" class="header" :class="{ 'is-stuck': stuck }">
        <div class="container header__inner">
            <a class="logo" href="/" :aria-label="t('app.homeLink')" @click="scrollToTop">
                <ResponsiveImage image="vth-logo" class="logo__img" :alt="t('app.logoAlt')" sizes="96px" priority />
            </a>

            <nav class="nav" :aria-label="t('home.header.navLabel')">
                <NavigationDropdown
                    v-for="group in NAV_GROUPS"
                    :key="group.id"
                    :group="group"
                    :open="openGroup === group.id"
                    @update:open="(open: boolean) => setGroupOpen(group.id, open)"
                />
                <a class="nav__link" href="#features">{{ t('home.header.why') }}</a>
                <a class="nav__link" href="#faq">{{ t('home.header.contact') }}</a>
            </nav>

            <div class="header__tools">
                <button
                    type="button"
                    class="icon-btn"
                    :aria-label="t('home.header.search')"
                    @click="emit('openSearch')"
                >
                    <AppIcon name="search" />
                </button>
                <ThemeToggle />
                <LanguageSwitcher />
                <RouterLink class="header__login" to="/login"
                    ><AppIcon name="user" /> {{ t('home.header.login') }}</RouterLink
                >
                <a class="btn btn--brand btn--sm" href="#packages">{{ t('home.header.freeTrial') }}</a>
                <button
                    type="button"
                    class="burger"
                    :aria-label="t('home.header.menu')"
                    :aria-expanded="drawerOpen"
                    aria-controls="site-drawer"
                    @click="emit('toggleDrawer')"
                >
                    <span></span>
                </button>
            </div>
        </div>
    </header>
</template>
