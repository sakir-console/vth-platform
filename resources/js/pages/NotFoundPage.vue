<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

const { t } = useI18n();
</script>

<template>
    <main id="main" class="section not-found">
        <div class="container">
            <div class="sec-head">
                <h1>{{ t('notFound.title') }}</h1>
                <p>{{ t('notFound.description') }}</p>
            </div>
            <div class="sec-foot">
                <RouterLink class="btn btn--brand" to="/">{{ t('notFound.home') }}</RouterLink>
            </div>
        </div>
    </main>
</template>
