<script setup lang="ts">
/**
 * The child's returning mistakes in one subject (Phase 5, §9.3): the ones to
 * practise a little, each with its practice card when one is offered, and the
 * ones that are no longer hard. Only the reviewed child-facing `learner_title`
 * is shown, worded as a skill; a mistake seen once is never listed (the API
 * sends `recurring` and `fading` only).
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MistakeProgress } from '@/api/learning';

import PracticeOfferCard from './PracticeOfferCard.vue';

const props = defineProps<{ mistakes: MistakeProgress[]; instituteId: string }>();

const { t } = useI18n();

const recurring = computed(() => props.mistakes.filter((mistake) => mistake.state === 'recurring'));
const fading = computed(() => props.mistakes.filter((mistake) => mistake.state === 'fading'));
</script>

<template>
    <section
        v-if="mistakes.length"
        class="panel-card learn-card mistake-list"
        data-testid="mistake-list"
        aria-labelledby="mistakes-title"
    >
        <template v-if="recurring.length">
            <h2 id="mistakes-title" class="panel-card__title">{{ t('learning.mistakes.title') }}</h2>
            <ul class="learn-list">
                <li
                    v-for="mistake in recurring"
                    :key="mistake.misconception.learning_misconception_id"
                    class="mistake-list__item"
                    data-testid="mistake-recurring"
                >
                    <p class="learn-card__lead" :lang="mistake.misconception.lang">
                        {{ mistake.misconception.learner_title }}
                    </p>
                    <PracticeOfferCard v-if="mistake.offer" plain :offer="mistake.offer" :institute-id="instituteId" />
                </li>
            </ul>
        </template>

        <template v-if="fading.length">
            <h2 :id="recurring.length ? undefined : 'mistakes-title'" class="panel-card__title">
                {{ t('learning.mistakes.fadingTitle') }}
            </h2>
            <ul class="learn-list">
                <li
                    v-for="mistake in fading"
                    :key="mistake.misconception.learning_misconception_id"
                    class="mistake-list__item mistake-list__item--fading"
                    data-testid="mistake-fading"
                >
                    <svg class="learn-icon learn-icon--check" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M5 12.5l4.5 4.5L19 7.5" />
                    </svg>
                    <span :lang="mistake.misconception.lang">{{ mistake.misconception.learner_title }}</span>
                </li>
            </ul>
        </template>
    </section>
</template>
