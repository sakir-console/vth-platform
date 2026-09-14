<script setup lang="ts">
/**
 * Mobile navigation drawer. While closed it is inert (not focusable or
 * announced). While open it locks page scrolling, traps focus starting on the
 * close button, and closes on Escape, a scrim click, a link click, or when the
 * viewport grows past the desktop breakpoint. Focus returns to the burger.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import AppIcon from '@/components/ui/AppIcon.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { useScrollLock } from '@/composables/useScrollLock';
import { DRAWER_GROUPS, type NavGroup } from '@/content/home';

const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();

const drawer = ref<HTMLElement | null>(null);
const closeButton = ref<HTMLButtonElement | null>(null);
const openGroup = ref<NavGroup['id'] | null>(null);

useScrollLock(open);
useFocusTrap(drawer, open, { initialFocus: () => closeButton.value });

watch(open, (isOpen) => document.body.classList.toggle('drawer-open', isOpen), { immediate: true });

function close(): void {
    open.value = false;
}

function toggleGroup(id: NavGroup['id']): void {
    openGroup.value = openGroup.value === id ? null : id;
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && open.value) {
        close();
    }
}

function onResize(): void {
    if (window.innerWidth > 1100 && open.value) {
        close();
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    window.addEventListener('resize', onResize);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('resize', onResize);
    document.body.classList.remove('drawer-open');
});
</script>

<template>
    <div id="drawerScrim" class="drawer-scrim" aria-hidden="true" @click="close"></div>
    <aside
        id="site-drawer"
        ref="drawer"
        class="drawer"
        :aria-label="t('home.drawer.label')"
        :inert="open ? undefined : true"
    >
        <div class="drawer__head">
            <ResponsiveImage image="vth-logo" class="logo__img logo__img--sm" :alt="t('app.logoAlt')" sizes="80px" />
            <button
                ref="closeButton"
                type="button"
                class="icon-btn"
                :aria-label="t('home.drawer.close')"
                @click="close"
            >
                <AppIcon name="close" />
            </button>
        </div>
        <div class="drawer__body">
            <div
                v-for="group in DRAWER_GROUPS"
                :key="group.id"
                class="acc-nav"
                :class="{ 'is-open': openGroup === group.id }"
            >
                <button
                    type="button"
                    class="acc-nav__btn"
                    :aria-expanded="openGroup === group.id"
                    :aria-controls="`drawer-group-${group.id}`"
                    @click="toggleGroup(group.id)"
                >
                    {{ t(`home.header.${group.id}.label`) }} <AppIcon name="chevron" />
                </button>
                <div :id="`drawer-group-${group.id}`" class="acc-nav__panel">
                    <div class="acc-nav__inner" :inert="openGroup === group.id ? undefined : true">
                        <a v-for="link in group.links" :key="link.label" :href="link.href" @click="close">{{
                            t(link.label)
                        }}</a>
                    </div>
                </div>
            </div>
            <div class="acc-nav">
                <a class="acc-nav__btn" href="#features" @click="close">{{ t('home.header.why') }}</a>
            </div>
            <div class="acc-nav">
                <a class="acc-nav__btn" href="#faq" @click="close">{{ t('home.header.contact') }}</a>
            </div>

            <div class="drawer__cta">
                <a class="btn btn--brand btn--block" href="#download" @click="close">{{ t('home.drawer.download') }}</a>
                <RouterLink class="btn btn--ghost btn--block" to="/login"
                    ><AppIcon name="user" /> {{ t('home.header.login') }}</RouterLink
                >
            </div>
            <p class="drawer__meta">{{ t('home.drawer.support') }}</p>
        </div>
    </aside>
</template>
