<script setup lang="ts">
/**
 * A concept's mastery state as text with a row of 0–3 filled dots (C42):
 * dots, never stars, because stars mean rewards only. The dots are
 * decorative; the text names the state. `struggling` shares one dot with
 * `learning`, so its open dots are drawn as dotted rings (learning.css) and
 * the two differ in shape as well as in words.
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MasteryState } from '@/api/learning';

const props = defineProps<{ state: MasteryState }>();

const { t } = useI18n();

const DOTS: Record<MasteryState, number> = {
    not_started: 0,
    learning: 1,
    struggling: 1,
    provisional: 2,
    mastered: 3,
};

const filled = computed(() => DOTS[props.state]);
</script>

<template>
    <span class="concept-state" :class="`concept-state--${state}`" :data-state="state">
        <svg class="concept-state__dots" viewBox="0 0 40 12" aria-hidden="true" focusable="false">
            <circle
                v-for="dot in 3"
                :key="dot"
                class="concept-state__dot"
                :class="{ 'is-filled': dot <= filled }"
                :cx="6 + (dot - 1) * 14"
                cy="6"
                r="4.5"
            />
        </svg>
        <span class="concept-state__text">{{ t(`learning.states.${state}`) }}</span>
    </span>
</template>
