<script setup lang="ts">
/**
 * The child's badges (D-194): those earned, with the day each was earned,
 * then the ones still to come with how to earn each, in a friendly tone.
 * Never another child, a position or a comparison.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';

import type { LearnerRewards } from '@/api/learning';
import { useDateFormat } from '@/composables/useDateFormat';
import { localDateInstant } from '@/utils/learning';

import BadgeIcon from './BadgeIcon.vue';
import BadgeName from './BadgeName.vue';

defineProps<{ badges: LearnerRewards['badges']; next: LearnerRewards['next_badges'] }>();

const { t } = useI18n();
const { formatDate } = useDateFormat();
</script>

<template>
    <section class="panel-card learn-card badge-grid" data-testid="badge-grid" aria-labelledby="badges-title">
        <h2 id="badges-title" class="panel-card__title">{{ t('learning.rewards.badgesTitle') }}</h2>
        <ul v-if="badges.length" class="badge-grid__list">
            <li
                v-for="(badge, index) in badges"
                :key="`${badge.key}-${index}`"
                class="badge-grid__item"
                data-testid="badge-earned"
                :data-badge="badge.key"
            >
                <BadgeIcon :badge="badge.key" />
                <span class="badge-grid__name"><BadgeName :badge="badge" /></span>
                {{ ' '
                }}<span class="learn-card__meta">{{
                    t('learning.rewards.earnedOn', { date: formatDate(localDateInstant(badge.earned_on)) })
                }}</span>
            </li>
        </ul>
        <p v-else class="p-empty">{{ t('learning.rewards.noBadges') }}</p>

        <h3 class="learn-subheading">{{ t('learning.rewards.nextBadges') }}</h3>
        <ul class="badge-grid__list">
            <li
                v-for="key in next"
                :key="key"
                class="badge-grid__item badge-grid__item--next"
                data-testid="badge-next"
                :data-badge="key"
            >
                <BadgeIcon :badge="key" :earned="false" />
                <span class="badge-grid__name"><BadgeName :badge="{ key, topic: null }" /></span>
                {{ ' ' }}<span class="learn-card__meta">{{ t(`learning.rewards.badges.${key}.how`) }}</span>
            </li>
            <li class="badge-grid__item badge-grid__item--next" data-testid="badge-next" data-badge="topic_mastered">
                <BadgeIcon badge="topic_mastered" :earned="false" />
                <span class="badge-grid__name">{{ t('learning.rewards.topicAny') }}</span>
                {{ ' ' }}<span class="learn-card__meta">{{ t('learning.rewards.badges.topic_mastered.how') }}</span>
            </li>
        </ul>
    </section>
</template>
