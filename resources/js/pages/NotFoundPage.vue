<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

const { t } = useI18n();
</script>

<template>
    <main id="main" class="not-found">
        <h1>{{ t('notFound.title') }}</h1>
        <p>{{ t('notFound.description') }}</p>
        <RouterLink to="/">{{ t('notFound.home') }}</RouterLink>
    </main>
</template>
