<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleFormat } from '@/composables/useLocaleFormat';

export type LoginStep = 'phone' | 'otp' | 'profile' | 'done';

const props = defineProps<{ current: LoginStep }>();

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();

const ORDER: LoginStep[] = ['phone', 'otp', 'profile', 'done'];
const DOTS = ['phone', 'otp', 'profile'] as const;

/** The dots track the three real steps; "done" keeps all of them ticked. */
const currentIndex = computed(() => ORDER.indexOf(props.current));
</script>

<template>
    <ol class="steps-dots" :aria-label="t('auth.steps.label')">
        <li
            v-for="(step, index) in DOTS"
            :key="step"
            :class="{ 'is-active': index === currentIndex, 'is-done': index < currentIndex }"
            :aria-current="index === currentIndex ? 'step' : undefined"
        >
            <span>{{ formatNumber(index + 1) }}</span
            >{{ t(`auth.steps.${step}`) }}
        </li>
    </ol>
</template>
