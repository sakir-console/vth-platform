<script setup lang="ts">
/**
 * The child's own stars and days in a row on the home page, linking to the
 * rewards page. Only the child's own figures: never a comparison. A child
 * with no stars yet is invited to a first day, never to "start again".
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { LearningHome } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import StarIcon from './rewards/StarIcon.vue';
import StreakIcon from './rewards/StreakIcon.vue';

defineProps<{ rewards: LearningHome['rewards']; instituteId: string }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
</script>

<template>
    <section class="panel-card learn-card reward-summary" data-testid="reward-summary" aria-labelledby="reward-summary">
        <h2 id="reward-summary" class="panel-card__title">{{ t('learning.home.rewardsHeading') }}</h2>
        <ul class="reward-summary__figures">
            <li class="reward-summary__figure">
                <StarIcon class="learn-icon learn-icon--star" />
                <span>{{ t('learning.rewards.total', { count: formatInteger(rewards.stars_total) }) }}</span>
            </li>
            <li class="reward-summary__figure">
                <StreakIcon class="learn-icon learn-icon--streak" />
                <span>{{
                    rewards.streak > 0
                        ? t('learning.rewards.streak', { count: formatInteger(rewards.streak) })
                        : rewards.stars_total === 0 && !rewards.studied_today
                          ? t('learning.rewards.firstStart')
                          : t('learning.rewards.newStart')
                }}</span>
            </li>
            <li v-if="rewards.studied_today" class="reward-summary__figure">
                <svg class="learn-icon learn-icon--check" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M5 12.5l4.5 4.5L19 7.5" />
                </svg>
                <span>{{ t('learning.rewards.studiedToday') }}</span>
            </li>
        </ul>
        <RouterLink
            class="btn btn--ghost learn-action"
            :to="{ name: 'student-learn-rewards', params: { instituteId } }"
        >
            {{ t('learning.home.toRewards') }}
        </RouterLink>
    </section>
</template>
