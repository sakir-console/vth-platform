<script setup lang="ts">
/**
 * The child's own stars (D-193): the total, this week's, and what the latest
 * ones were for. Reasons only, never answers; never another child.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';

import type { LearnerRewards } from '@/api/learning';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { localDateInstant } from '@/utils/learning';

import StarIcon from './StarIcon.vue';

defineProps<{ stars: LearnerRewards['stars'] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const { formatDate } = useDateFormat();
</script>

<template>
    <section class="panel-card learn-card star-total" data-testid="star-total" aria-labelledby="star-total-title">
        <h2 id="star-total-title" class="panel-card__title">{{ t('learning.rewards.starsHeading') }}</h2>
        <p class="star-total__figure">
            <StarIcon class="learn-icon learn-icon--star learn-icon--big" />
            <span class="star-total__number">{{ formatInteger(stars.total) }}</span>
            <span class="sr-only">{{ t('learning.rewards.total', { count: formatInteger(stars.total) }) }}</span>
        </p>
        <p>{{ t('learning.rewards.thisWeek', { count: formatInteger(stars.this_week) }) }}</p>
        <template v-if="stars.recent.length">
            <h3 class="learn-subheading">{{ t('learning.rewards.recent') }}</h3>
            <ul class="learn-list">
                <li v-for="(entry, index) in stars.recent" :key="index" class="star-total__recent">
                    <StarIcon class="learn-icon learn-icon--star" />
                    <span>{{ t(`learning.rewards.reasons.${entry.reason}`) }}</span>
                    {{ ' '
                    }}<span class="star-total__amount">{{
                        t('learning.rewards.plus', { count: formatInteger(entry.amount) })
                    }}</span>
                    {{ ' ' }}<span class="learn-card__meta">{{ formatDate(localDateInstant(entry.date)) }}</span>
                </li>
            </ul>
        </template>
    </section>
</template>
