<script setup lang="ts">
/** The most recent open lesson, to carry on where the child stopped. */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { RunSummary } from '@/api/learning';
import { localizedName } from '@/utils/institutes';

defineProps<{ run: RunSummary; instituteId: string }>();

const { t, locale } = useI18n();
</script>

<template>
    <section class="panel-card learn-card learn-continue" aria-labelledby="learn-continue">
        <h2 id="learn-continue" class="panel-card__title">{{ t('learning.home.continueHeading') }}</h2>
        <p class="learn-card__lead" :lang="run.lang">{{ run.title }}</p>
        <p class="learn-card__meta">{{ localizedName(locale, run.subject.name, run.subject.name_en) }}</p>
        <div class="p-actions">
            <RouterLink
                class="btn btn--brand learn-action"
                :to="{ name: 'student-learn-run', params: { instituteId, runId: run.id } }"
                >{{ t('learning.home.continue') }}</RouterLink
            >
        </div>
    </section>
</template>
