<script setup lang="ts">
/**
 * A right answer (§10.5): "That's right!" and, only when this answer's own
 * transaction wrote a `correct_answer` award, "+{count} stars!" beside a star
 * with a short pop (≤ 1 s, no flashing). Completion stars and badges are
 * never shown here; the run's result shows them. Under reduced motion the
 * star stays still. Never a sad or failing animation.
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { RewardDelta } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { prefersReducedMotion } from '@/composables/useReducedMotion';
import { starsFor } from '@/utils/learning';

import StarIcon from './rewards/StarIcon.vue';

const props = defineProps<{ rewards: RewardDelta }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();

const stars = computed(() => starsFor(props.rewards.awards, 'correct_answer'));
const still = prefersReducedMotion();
</script>

<template>
    <div
        class="celebration"
        :class="{ 'celebration--still': still }"
        role="status"
        tabindex="-1"
        data-testid="celebration"
    >
        <p class="celebration__title">
            <svg class="learn-icon learn-icon--check" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M5 12.5l4.5 4.5L19 7.5" />
            </svg>
            {{ t('learning.feedback.correct') }}
        </p>
        <p v-if="stars > 0" class="celebration__stars">
            <span class="celebration__star">
                <StarIcon class="learn-icon learn-icon--star" />
                <span v-if="!still" class="celebration__pop" aria-hidden="true">
                    <StarIcon v-for="n in 3" :key="n" class="celebration__spark" />
                </span>
            </span>
            {{ t('learning.celebrate.stars', { count: formatInteger(stars) }) }}
        </p>
        <p v-else class="celebration__note">{{ t('learning.feedback.noStarRepeat') }}</p>
    </div>
</template>
