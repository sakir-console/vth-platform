<script setup lang="ts">
import '@css/site/header.css';
import '@css/site/search.css';
import '@css/site/drawer.css';
import '@css/site/footer.css';
import '@css/site/back-to-top.css';

import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

import BackToTop from '@/components/site/BackToTop.vue';
import MobileDrawer from '@/components/site/MobileDrawer.vue';
import SearchOverlay from '@/components/site/SearchOverlay.vue';
import SiteFooter from '@/components/site/SiteFooter.vue';
import SiteHeader from '@/components/site/SiteHeader.vue';

const { t } = useI18n();

const searchOpen = ref(false);
const drawerOpen = ref(false);
</script>

<template>
    <a class="skip-link" href="#main">{{ t('a11y.skipToContent') }}</a>

    <SiteHeader :drawer-open="drawerOpen" @open-search="searchOpen = true" @toggle-drawer="drawerOpen = !drawerOpen" />
    <SearchOverlay v-model:open="searchOpen" />
    <MobileDrawer v-model:open="drawerOpen" />

    <main id="main">
        <slot />
    </main>

    <SiteFooter />
    <BackToTop />
</template>
