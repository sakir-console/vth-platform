<script setup lang="ts">
/**
 * Help alongside "I didn't understand" once every explanation has been seen
 * and asked about (D-160): a foundation walk when one fits, else a gentle
 * suggestion to ask a grown-up. The button itself stays.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';

import type { RunHelp } from '@/api/learning';

import FoundationOfferCard from './FoundationOfferCard.vue';

defineProps<{ help: RunHelp; instituteId: string; classSubjectId: string }>();

const { t } = useI18n();
</script>

<template>
    <div class="learn-help" role="group" :aria-label="t('learning.help.label')" data-testid="help-card">
        <svg class="learn-icon learn-help__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2" />
            <path
                d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.6v.6M12 16.8v.3"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
            />
        </svg>
        <div class="learn-help__body">
            <template v-if="help.kind === 'foundation'">
                <p>{{ t('learning.help.foundation') }}</p>
                <FoundationOfferCard
                    plain
                    :institute-id="instituteId"
                    :class-subject-id="classSubjectId"
                    :concept="help.concept"
                />
            </template>
            <template v-else>
                <p>{{ t('learning.help.askAdult') }}</p>
                <p class="learn-card__meta">{{ t('learning.help.tryQuestions') }}</p>
            </template>
        </div>
    </div>
</template>
