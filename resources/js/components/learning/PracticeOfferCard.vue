<script setup lang="ts">
/**
 * A short practice for one returning mistake (Phase 5, D-206): its minutes, the
 * reviewed child-facing `learner_title` (never the staff title) and a way in.
 * An open practice run is continued directly; otherwise the practice launcher
 * starts it (P1). A practice done today, or today's limit, is said calmly with
 * no button, never as an error. Never forced.
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink } from 'vue-router';

import type { PracticeOffer } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = withDefaults(defineProps<{ offer: PracticeOffer; instituteId: string; plain?: boolean }>(), {
    plain: false,
});

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();

const link = computed<RouteLocationRaw | null>(() => {
    if (!props.offer.available) {
        return null;
    }

    if (props.offer.open_run_id !== null) {
        return {
            name: 'student-learn-run',
            params: { instituteId: props.instituteId, runId: props.offer.open_run_id },
        };
    }

    return {
        name: 'student-learn-practice',
        params: {
            instituteId: props.instituteId,
            classSubjectId: props.offer.class_subject_id,
            misconceptionId: props.offer.misconception.learning_misconception_id,
        },
    };
});

/** The calm line of an offer that waits until tomorrow. */
const waitText = computed(() => {
    if (props.offer.available) {
        return null;
    }

    return props.offer.reason === 'daily_limit'
        ? t('learning.practice.dailyLimit')
        : t('learning.practice.practisedToday');
});
</script>

<template>
    <div
        class="learn-offer practice-offer"
        :class="{ 'panel-card learn-card': !plain, 'is-waiting': !offer.available }"
        data-testid="practice-offer"
        :data-available="offer.available ? 'true' : 'false'"
    >
        <p class="practice-offer__minutes">
            {{ t('learning.practice.cardTitle', { minutes: formatInteger(offer.estimated_minutes) }) }}
        </p>
        <i18n-t keypath="learning.practice.cardBody" tag="p" class="learn-offer__text" scope="global">
            <template #title>
                <span :lang="offer.misconception.lang">{{ offer.misconception.learner_title }}</span>
            </template>
        </i18n-t>
        <p v-if="waitText" class="p-note practice-offer__wait" data-testid="practice-offer-wait">{{ waitText }}</p>
        <div v-if="link" class="p-actions">
            <RouterLink class="btn btn--brand learn-action" :to="link" data-testid="practice-offer-go">{{
                offer.open_run_id !== null ? t('learning.practice.continue') : t('learning.practice.start')
            }}</RouterLink>
        </div>
    </div>
</template>
