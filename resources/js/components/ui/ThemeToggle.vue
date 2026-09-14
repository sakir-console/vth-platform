<script setup lang="ts">
import { useI18n } from 'vue-i18n';

import { useThemeStore } from '@/stores/theme';

import AppIcon from './AppIcon.vue';

defineProps<{
    /** Login top bar variant with a surface background. */
    surface?: boolean;
}>();

const { t } = useI18n();
const themeStore = useThemeStore();
</script>

<template>
    <button
        type="button"
        class="icon-btn theme-toggle"
        :class="{ 'icon-btn--surface': surface }"
        :aria-label="t('theme.toggle')"
        @click="themeStore.toggle()"
    >
        <AppIcon name="sun" class="sun" />
        <AppIcon name="moon" class="moon" />
    </button>
</template>
