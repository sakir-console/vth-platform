<script setup lang="ts">
import { watchEffect } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterView, useRoute } from 'vue-router';

const route = useRoute();
const { t } = useI18n();

watchEffect(() => {
    const appName = t('app.name');

    document.title = route.meta.titleKey ? `${t(route.meta.titleKey)} — ${appName}` : appName;
});
</script>

<template>
    <RouterView />
</template>
